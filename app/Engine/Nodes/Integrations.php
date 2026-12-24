<?php

namespace App\Engine\Nodes;

use App\Engine\NodeException;
use App\Engine\NodeProvider;
use App\Engine\NodeRegistry;
use App\Engine\NodeResult;
use App\Engine\RunContext;
use App\Models\Record;
use App\Services\Dispatcher;

class Integrations implements NodeProvider
{
    public function register(NodeRegistry $r): void
    {
        $add = fn (string $type, string $label, array $fields, callable $run) => $r->add(
            $type, ['label' => $label, 'category' => 'Integrations', 'fields' => $fields], $run);

        $add('event.emit', 'Emit event', [Field::of('event', 'Event name', 'text', true), Field::of('payload', 'Data', 'textarea', default: '{{ input }}')],
            function (RunContext $c) {
                $name = $c->string('event');
                if (! preg_match('/^[a-z0-9_.\-]{2,60}$/i', $name) || str_starts_with($name, 'execution.') || str_starts_with($name, 'workflow.')) {
                    throw new NodeException('Use your own event name: letters, numbers, dot, dash or underscore.', false);
                }
                $started = app(Dispatcher::class)->event($c->workspaceId, $name, ['payload' => $c->get('payload')], $c->depth, $c->workflowId);

                return new NodeResult(['event' => $name, 'started' => $started]);
            });

        $add('store.save', 'Save to data store', [
            Field::of('collection', 'Collection', 'text', true), Field::of('data', 'Data', 'textarea', true, '{{ input }}'),
        ], function (RunContext $c) {
            $data = $c->get('data');
            $data = is_string($data) ? (json_decode($data, true) ?? ['value' => $data]) : $data;
            $collection = substr($c->string('collection'), 0, 60);
            if (Record::where('workspace_id', $c->workspaceId)->count() >= 10000) {
                throw new NodeException('The data store is full (10000 records).', false);
            }
            $record = Record::create(['workspace_id' => $c->workspaceId, 'collection' => $collection, 'data' => (array) $data, 'created_at' => now()]);
            app(Dispatcher::class)->record($record, $c->depth, $c->workflowId);

            return new NodeResult(['id' => $record->id, 'data' => $record->data]);
        });

        $add('store.query', 'Read from data store', [
            Field::of('collection', 'Collection', 'text', true), Field::of('limit', 'Newest N records', 'number', true, 100),
        ], function (RunContext $c) {
            $items = Record::where('workspace_id', $c->workspaceId)->where('collection', $c->string('collection'))
                ->latest('id')->limit(max(1, min((int) $c->get('limit', 100), 1000)))->get()->pluck('data')->all();

            return new NodeResult(['items' => $items, 'count' => count($items)]);
        });

        $path = function (RunContext $c): string {
            $name = $c->string('file');
            if (! preg_match('/^[A-Za-z0-9_\-][A-Za-z0-9_.\-]{0,79}$/', $name)) {
                throw new NodeException('File names use letters, numbers, dot, dash and underscore only.', false);
            }
            $dir = storage_path('app/openflow/'.$c->workspaceId);
            is_dir($dir) || mkdir($dir, 0700, true);

            return $dir.'/'.$name;
        };
        $add('file.write', 'Write local file', [
            Field::of('file', 'File name', 'text', true, 'report.csv'), Field::of('content', 'Content', 'textarea', true),
            Field::of('append', 'Add to the end', 'checkbox', default: false),
        ], function (RunContext $c) use ($path) {
            $file = $path($c);
            $content = $c->string('content');
            $used = array_sum(array_map('filesize', glob(dirname($file).'/*') ?: []));
            if ($used + strlen($content) > 50 * 1024 * 1024) {
                throw new NodeException('The workspace file limit (50 MB) is reached.', false);
            }
            file_put_contents($file, $content, ($c->config['append'] ?? false) ? FILE_APPEND | LOCK_EX : LOCK_EX);

            return new NodeResult(['file' => basename($file), 'bytes' => strlen($content)]);
        });
        $add('file.read', 'Read local file', [Field::of('file', 'File name', 'text', true)], function (RunContext $c) use ($path) {
            $file = $path($c);
            if (! is_file($file) || filesize($file) > 1024 * 1024) {
                throw new NodeException('The file does not exist or is larger than 1 MB.', false);
            }

            return new NodeResult(['file' => basename($file), 'body' => file_get_contents($file)]);
        });
    }
}
