<?php

namespace App\Engine\Nodes;

use App\Engine\Conditions;
use App\Engine\NodeException;
use App\Engine\NodeProvider;
use App\Engine\NodeRegistry;
use App\Engine\NodeResult;
use App\Engine\RunContext;
use App\Engine\Template;

class Logic implements NodeProvider
{
    public function register(NodeRegistry $r): void
    {
        $add = fn (string $type, string $label, string $category, array $fields, callable $run, array $ports = ['main'], string $help = '') => $r->add(
            $type, compact('label', 'category', 'fields', 'ports', 'help'), $run);
        $combine = Field::of('combine', 'Match', 'select', true, 'and', ['and', 'or']);

        $add('logic.if', 'IF / ELSE', 'Conditions', [Field::of('rules', 'Conditions', 'conditions', true, []), $combine],
            function (RunContext $c) {
                $ok = Conditions::passes((array) ($c->config['rules'] ?? []), (string) ($c->config['combine'] ?? 'and'), $c->data);

                return new NodeResult(array_merge((array) $c->data['input'], ['matched' => $ok]), [$ok ? 'true' : 'false']);
            }, ['true', 'false']);

        $add('logic.switch', 'Switch (several branches)', 'Conditions', [
            Field::of('value', 'Value to test', 'text', true),
            Field::of('case1', 'Case 1'), Field::of('case2', 'Case 2'), Field::of('case3', 'Case 3'), Field::of('case4', 'Case 4'),
        ], function (RunContext $c) {
            $value = $c->string('value');
            foreach (['case1', 'case2', 'case3', 'case4'] as $port) {
                if ($c->string($port) !== '' && $c->string($port) === $value) {
                    return new NodeResult($c->data['input'], [$port]);
                }
            }

            return new NodeResult($c->data['input'], ['default']);
        }, ['case1', 'case2', 'case3', 'case4', 'default']);

        $add('logic.filter', 'Filter a list', 'Conditions', [
            Field::of('items', 'List', 'text', true, '{{ input.items }}'),
            Field::of('rules', 'Keep items where ({{ item.field }})', 'conditions', true, []), $combine,
        ], function (RunContext $c) {
            $kept = array_values(array_filter($c->items('items'), fn ($item) => Conditions::passes(
                (array) ($c->config['rules'] ?? []), (string) ($c->config['combine'] ?? 'and'), ['item' => $item] + $c->data)));

            return new NodeResult(['items' => $kept, 'count' => count($kept)]);
        });

        $add('logic.stop', 'Stop workflow', 'Conditions', [
            Field::of('result', 'End as', 'select', true, 'success', ['success', 'failed']),
            Field::of('message', 'Message'),
        ], function (RunContext $c) {
            if (($c->config['result'] ?? 'success') === 'failed') {
                throw new NodeException($c->string('message') ?: 'Stopped by the workflow.', false);
            }

            return new NodeResult(['message' => $c->string('message')], [], stop: true);
        }, []);

        $add('util.delay', 'Delay / wait', 'Utilities', [Field::of('seconds', 'Seconds', 'number', true, 60)],
            function (RunContext $c) {
                $seconds = (int) $c->get('seconds', 0);
                if ($seconds < 0 || $seconds > config('openflow.max_delay_seconds')) {
                    throw new NodeException('The delay is outside the allowed range.', false);
                }

                return new NodeResult($c->data['input'], waitSeconds: $seconds);
            });

        $add('data.set_variable', 'Set variable', 'Utilities', [
            Field::of('name', 'Name', 'text', true), Field::of('value', 'Value', 'textarea', true),
        ], function (RunContext $c) {
            $name = preg_replace('/[^A-Za-z0-9_]/', '_', (string) ($c->config['name'] ?? ''));
            if ($name === '') {
                throw new NodeException('Give the variable a name.', false);
            }
            $c->vars[$name] = $c->get('value');

            return new NodeResult($c->data['input']);
        });

        $add('data.json_parse', 'Parse JSON', 'Data transformations', [Field::of('text', 'JSON text', 'textarea', true, '{{ input.body }}')],
            function (RunContext $c) {
                $value = $c->get('text');
                if (is_string($value)) {
                    $value = json_decode($value, true);
                    if (json_last_error() !== JSON_ERROR_NONE) {
                        throw new NodeException('The text is not valid JSON.', false);
                    }
                }

                return new NodeResult(['data' => $value]);
            });

        $add('data.json_transform', 'Transform JSON', 'Data transformations', [
            Field::of('template', 'Output shape (JSON with {{ placeholders }})', 'textarea', true, '{"name": "{{ input.name }}"}'),
        ], function (RunContext $c) {
            $template = json_decode((string) ($c->config['template'] ?? ''), true);
            if (! is_array($template)) {
                throw new NodeException('The output shape is not valid JSON.', false);
            }

            return new NodeResult(Template::resolve($template, $c->data));
        });

        $add('data.map', 'Map a list', 'Data transformations', [
            Field::of('items', 'List', 'text', true, '{{ input.items }}'),
            Field::of('mapping', 'New fields ({{ item.field }})', 'keyvalue', true, []),
        ], function (RunContext $c) {
            $out = array_map(function ($item) use ($c) {
                $row = [];
                foreach ((array) ($c->config['mapping'] ?? []) as $pair) {
                    if (($pair['key'] ?? '') !== '') {
                        $row[$pair['key']] = Template::resolve($pair['value'] ?? '', ['item' => $item] + $c->data);
                    }
                }

                return $row;
            }, $c->items('items'));

            return new NodeResult(['items' => $out, 'count' => count($out)]);
        });

        $add('data.csv_parse', 'Parse CSV', 'Data transformations', [Field::of('text', 'CSV text', 'textarea', true, '{{ input.body }}')],
            function (RunContext $c) {
                $handle = fopen('php://temp', 'r+');
                fwrite($handle, preg_replace('/^\xEF\xBB\xBF/', '', $c->string('text')));
                rewind($handle);
                $header = fgetcsv($handle, null, ',', '"', '');
                $rows = [];
                while ($header && ($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
                    if ($row === [null]) {
                        continue;
                    }
                    if (count($rows) >= 5000) {
                        throw new NodeException('The CSV has more than 5000 rows.', false);
                    }
                    $rows[] = array_combine($header, array_pad(array_slice($row, 0, count($header)), count($header), ''));
                }

                return new NodeResult(['items' => $rows, 'count' => count($rows)]);
            });

        $add('data.csv_generate', 'Create CSV', 'Data transformations', [Field::of('items', 'List of objects', 'text', true, '{{ input.items }}')],
            function (RunContext $c) {
                $items = array_map(fn ($i) => (array) $i, $c->items('items'));
                $header = array_values(array_unique(array_merge([], ...array_map('array_keys', $items))));
                $handle = fopen('php://temp', 'r+');
                // A leading quote stops spreadsheets from running a cell as a formula.
                $safe = fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) && ! is_numeric($v) ? "'".$v : Template::text($v);
                if ($header) {
                    fputcsv($handle, array_map($safe, $header), ',', '"', '');
                    foreach ($items as $item) {
                        fputcsv($handle, array_map(fn ($k) => $safe($item[$k] ?? ''), $header), ',', '"', '');
                    }
                }
                rewind($handle);

                return new NodeResult(['csv' => stream_get_contents($handle), 'count' => count($items)]);
            });

        $add('data.text', 'Format text', 'Data transformations', [
            Field::of('text', 'Text', 'textarea', true, 'Hello {{ input.name }}'),
            Field::of('change', 'Change', 'select', true, 'none', ['none', 'uppercase', 'lowercase', 'title', 'trim']),
        ], function (RunContext $c) {
            $text = $c->string('text');

            return new NodeResult(['text' => match ($c->config['change'] ?? 'none') {
                'uppercase' => mb_strtoupper($text), 'lowercase' => mb_strtolower($text),
                'title' => mb_convert_case($text, MB_CASE_TITLE), 'trim' => trim($text), default => $text,
            }]);
        });

        $add('data.date', 'Format date', 'Data transformations', [
            Field::of('date', 'Date (empty = now)'),
            Field::of('format', 'Format', 'text', true, 'd M Y, H:i'),
            Field::of('timezone', 'Time zone', 'text', true, 'Asia/Kolkata'),
            Field::of('add', 'Shift (for example +3 days)'),
        ], function (RunContext $c) {
            try {
                $date = new \DateTimeImmutable($c->string('date') ?: 'now');
                $date = $date->setTimezone(new \DateTimeZone($c->string('timezone', 'UTC')));
                if ($c->string('add') !== '') {
                    $date = $date->modify($c->string('add'));
                }
            } catch (\Throwable) {
                throw new NodeException('The date, time zone or shift was not understood.', false);
            }

            return new NodeResult(['date' => $date->format($c->string('format', 'c')), 'iso' => $date->format('c'), 'timestamp' => $date->getTimestamp()]);
        });
    }
}
