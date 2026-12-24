<?php

namespace App\Engine;

use Cron\CronExpression;

/** The stored JSON format: {"version":1, "nodes":[...], "edges":[...]} */
class Definition
{
    public function __construct(private NodeRegistry $registry) {}

    public static function empty(): array
    {
        return ['version' => 1, 'nodes' => [], 'edges' => []];
    }

    /** Keeps only known keys, so imports cannot smuggle anything else in. */
    public function clean(mixed $input): array
    {
        $nodes = [];
        foreach (array_slice((array) ($input['nodes'] ?? []), 0, config('openflow.max_nodes') + 1) as $n) {
            $n = (array) $n;
            $config = (array) ($n['config'] ?? []);
            // Settings left out get the same defaults the editor shows.
            foreach ($this->registry->get((string) ($n['type'] ?? ''))['fields'] ?? [] as $field) {
                $config += [$field['name'] => $field['default']];
            }
            $nodes[] = [
                'id' => (string) ($n['id'] ?? ''), 'type' => (string) ($n['type'] ?? ''),
                'name' => mb_substr((string) ($n['name'] ?? ''), 0, 80),
                'config' => $config,
                'onError' => in_array($n['onError'] ?? '', ['continue', 'branch'], true) ? $n['onError'] : 'stop',
                'retries' => max(0, min((int) ($n['retries'] ?? 0), 5)),
                'retryDelay' => max(0, min((int) ($n['retryDelay'] ?? 0), 3600)),
                'position' => ['x' => (float) ($n['position']['x'] ?? 0), 'y' => (float) ($n['position']['y'] ?? 0)],
            ];
        }
        $edges = [];
        foreach (array_slice((array) ($input['edges'] ?? []), 0, 500) as $e) {
            $e = (array) $e;
            $edges[] = ['from' => (string) ($e['from'] ?? ''), 'port' => (string) ($e['port'] ?? 'main'), 'to' => (string) ($e['to'] ?? '')];
        }

        return ['version' => 1, 'nodes' => $nodes, 'edges' => $edges];
    }

    /** Errors that make a graph impossible to store. */
    public function structureErrors(array $d): array
    {
        $errors = [];
        if (count($d['nodes']) > config('openflow.max_nodes')) {
            return ['Too many nodes (limit '.config('openflow.max_nodes').').'];
        }
        if (strlen((string) json_encode($d)) > 500_000) {
            return ['The workflow is too large.'];
        }
        $types = [];
        foreach ($d['nodes'] as $n) {
            if (! preg_match('/^[A-Za-z0-9_]{1,40}$/', $n['id']) || isset($types[$n['id']])) {
                $errors[] = 'Every node needs its own id (letters, numbers, underscore).';
            } elseif (! $this->registry->get($n['type'])) {
                $errors[] = "Unknown node type: {$n['type']}.";
            }
            $types[$n['id']] = $n['type'];
        }
        foreach ($d['edges'] as $e) {
            if (! isset($types[$e['from']], $types[$e['to']])) {
                $errors[] = 'A connection points to a node that does not exist.';

                continue;
            }
            $ports = array_merge($this->registry->get($types[$e['from']])['ports'] ?? [], ['error']);
            if (! in_array($e['port'], $ports, true)) {
                $errors[] = 'A connection starts from an output that does not exist.';
            }
            if (str_starts_with($types[$e['to']], 'trigger.')) {
                $errors[] = 'Nothing can connect into a trigger.';
            }
        }
        if (! $errors && self::order($d) === null) {
            $errors[] = 'The connections form a loop. Workflows must flow in one direction.';
        }

        return array_values(array_unique($errors));
    }

    /** Everything that must be right before a workflow can run. */
    public function errors(array $d, ?int $workspaceId = null): array
    {
        $errors = $this->structureErrors($d);
        if ($errors) {
            return $errors;
        }
        $triggers = array_filter($d['nodes'], fn ($n) => str_starts_with($n['type'], 'trigger.'));
        if (count($triggers) !== 1) {
            $errors[] = 'A workflow needs exactly one trigger.';
        }
        $reached = array_column($triggers, 'id');
        foreach (self::order($d) as $id) {
            foreach ($d['edges'] as $e) {
                if ($e['from'] === $id && in_array($id, $reached, true)) {
                    $reached[] = $e['to'];
                }
            }
        }
        foreach ($d['nodes'] as $n) {
            $meta = $this->registry->get($n['type']);
            $label = $n['name'] ?: $meta['label'];
            if (! in_array($n['id'], $reached, true)) {
                $errors[] = "\"{$label}\" is not connected to the trigger.";
            }
            foreach ($meta['fields'] as $f) {
                $value = $n['config'][$f['name']] ?? null;
                if ($f['required'] && ($value === null || $value === '' || $value === [])) {
                    $errors[] = "\"{$label}\": fill in {$f['label']}.";
                } elseif ($f['type'] === 'credential' && $value && $workspaceId
                    && ! \App\Models\Credential::where('workspace_id', $workspaceId)->whereKey($value)->exists()) {
                    $errors[] = "\"{$label}\": choose a credential from this workspace.";
                }
            }
            if ($n['type'] === 'trigger.schedule') {
                if (! CronExpression::isValidExpression((string) ($n['config']['cron'] ?? ''))) {
                    $errors[] = 'The cron expression is not valid.';
                }
                if (! in_array($n['config']['timezone'] ?? '', timezone_identifiers_list(), true)) {
                    $errors[] = 'The time zone is not valid, for example Asia/Kolkata.';
                }
            }
            if ($n['type'] === 'trigger.interval' && ((int) ($n['config']['minutes'] ?? 0) < 1 || (int) $n['config']['minutes'] > 10080)) {
                $errors[] = 'The interval must be 1 to 10080 minutes.';
            }
        }

        return array_values(array_unique($errors));
    }

    public static function trigger(array $d): ?array
    {
        foreach ($d['nodes'] ?? [] as $n) {
            if (str_starts_with($n['type'], 'trigger.')) {
                return $n;
            }
        }

        return null;
    }

    /** Topological order of node ids, or null when there is a loop. */
    public static function order(array $d): ?array
    {
        $waiting = array_fill_keys(array_column($d['nodes'], 'id'), 0);
        foreach ($d['edges'] as $e) {
            $waiting[$e['to']]++;
        }
        $ready = array_keys(array_filter($waiting, fn ($n) => $n === 0));
        $order = [];
        while ($ready) {
            $id = (string) array_shift($ready);
            $order[] = $id;
            foreach ($d['edges'] as $e) {
                if ($e['from'] === $id && --$waiting[$e['to']] === 0) {
                    $ready[] = $e['to'];
                }
            }
        }

        return count($order) === count($d['nodes']) ? $order : null;
    }
}
