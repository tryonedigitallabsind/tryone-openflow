<?php

namespace App\Http\Controllers;

use App\Engine\Definition;
use App\Models\WebhookLog;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use App\Services\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class WorkflowController extends Controller
{
    public function __construct(private Definition $definition, private Dispatcher $dispatcher) {}

    private function find(Request $request, int $id): Workflow
    {
        return Workflow::where('workspace_id', $this->ws($request))->findOrFail($id);
    }

    private function present(Workflow $w): array
    {
        $trigger = Definition::trigger($w->definition);

        return $w->only('id', 'name', 'description', 'category', 'tags', 'status', 'definition', 'version', 'next_run_at', 'updated_at') + [
            'trigger' => $trigger['type'] ?? null,
            'webhook_url' => $w->webhook_token ? url('/hooks/'.$w->webhook_token) : null,
        ];
    }

    private function input(Request $request, bool $create): array
    {
        $required = $create ? 'required' : 'sometimes';

        return $request->validate([
            'name' => "{$required}|string|max:120", 'description' => 'sometimes|nullable|string|max:500',
            'category' => 'sometimes|nullable|string|max:60', 'tags' => 'sometimes|array|max:10',
            'tags.*' => 'string|max:30', 'definition' => 'sometimes|array',
        ]);
    }

    private function graph(mixed $input): array
    {
        $graph = $this->definition->clean($input);
        $errors = $this->definition->structureErrors($graph);
        abort_if((bool) $errors, 422, implode(' ', $errors));

        return $graph;
    }

    public function index(Request $request)
    {
        $query = Workflow::where('workspace_id', $this->ws($request));
        if ($q = (string) $request->query('q')) {
            $query->where('name', 'like', '%'.addcslashes($q, '%_\\').'%');
        }
        foreach (['status', 'category'] as $filter) {
            if ($value = $request->query($filter)) {
                $query->where($filter, $value);
            }
        }
        if (! $request->query('status')) {
            $query->where('status', '!=', 'archived');
        }
        if ($tag = $request->query('tag')) {
            $query->whereJsonContains('tags', $tag);
        }

        return $query->latest('updated_at')->limit(200)->get()->map(fn ($w) => $this->present($w));
    }

    public function store(Request $request)
    {
        $data = $this->input($request, true);
        $workflow = $this->create($request, $data, $this->graph($data['definition'] ?? Definition::empty()));
        $this->audit($request, 'workflow.created', $workflow->name);

        return response()->json($this->present($workflow), 201);
    }

    public function create(Request $request, array $data, array $graph): Workflow
    {
        $workflow = Workflow::create([
            'workspace_id' => $this->ws($request), 'name' => $data['name'], 'description' => $data['description'] ?? '',
            'category' => $data['category'] ?? '', 'tags' => array_values($data['tags'] ?? []), 'definition' => $graph,
        ]);
        $this->version($request, $workflow);

        return $workflow->refresh();
    }

    private function version(Request $request, Workflow $w): void
    {
        WorkflowVersion::create(['workflow_id' => $w->id, 'version' => $w->version ?? 1, 'definition' => $w->definition,
            'user_id' => $request->user()->id, 'created_at' => now()]);
        WorkflowVersion::where('workflow_id', $w->id)->where('version', '<=', ($w->version ?? 1) - 50)->delete();
    }

    public function show(Request $request, int $id)
    {
        return $this->present($this->find($request, $id));
    }

    public function update(Request $request, int $id)
    {
        $workflow = $this->find($request, $id);
        $data = $this->input($request, false);
        foreach (['name', 'description', 'category', 'tags'] as $key) {
            if (array_key_exists($key, $data)) {
                $workflow->$key = $key === 'tags' ? array_values($data[$key]) : (string) $data[$key];
            }
        }
        $changed = false;
        if (isset($data['definition'])) {
            $graph = $this->graph($data['definition']);
            if ($changed = json_encode($graph) !== json_encode($this->definition->clean($workflow->definition))) {
                // An active workflow must stay runnable.
                if ($workflow->status === 'active') {
                    $errors = $this->definition->errors($graph, $this->ws($request));
                    abort_if((bool) $errors, 422, 'This workflow is active. '.implode(' ', $errors));
                }
                $workflow->definition = $graph;
                $workflow->version++;
            }
        }
        $workflow->save();
        if ($changed) {
            $this->version($request, $workflow);
            $this->arm($workflow);
        }

        return $this->present($workflow);
    }

    /** Gives an active workflow its webhook address or next run time. */
    private function arm(Workflow $w): void
    {
        $type = Definition::trigger($w->definition)['type'] ?? '';
        if ($w->status === 'active' && $type === 'trigger.webhook') {
            $w->webhook_token ??= Str::random(40);
            $w->webhook_secret ??= Str::random(40);
        }
        $w->next_run_at = $this->dispatcher->nextRun($w);
        $w->save();
    }

    public function status(Request $request, int $id)
    {
        $status = $request->validate(['status' => 'required|in:draft,active,archived'])['status'];
        $workflow = $this->find($request, $id);
        if ($status === 'active') {
            $errors = $this->definition->errors($workflow->definition, $this->ws($request));
            if ($errors) {
                return response()->json(['message' => 'Fix these before activating.', 'errors' => $errors], 422);
            }
        }
        $workflow->status = $status;
        $this->arm($workflow);
        $this->audit($request, 'workflow.'.$status, $workflow->name);
        if ($status === 'active') {
            $this->dispatcher->event($this->ws($request), 'workflow.activated', ['workflow' => $workflow->id], 0, $workflow->id);
        }

        return $this->present($workflow);
    }

    public function check(Request $request)
    {
        $graph = $this->definition->clean($request->input('definition'));
        $errors = $this->definition->errors($graph, $this->ws($request));

        return ['valid' => ! $errors, 'errors' => $errors];
    }

    public function run(Request $request, int $id)
    {
        $workflow = $this->find($request, $id);
        $errors = $this->definition->errors($workflow->definition, $this->ws($request));
        if ($errors) {
            return response()->json(['message' => 'Fix these before running.', 'errors' => $errors], 422);
        }
        $input = $request->validate(['input' => 'sometimes|array'])['input'] ?? [];
        abort_if(strlen((string) json_encode($input)) > 256 * 1024, 413, 'The input is too large.');
        $key = $request->header('Idempotency-Key');
        $run = $this->dispatcher->start($workflow, 'manual', $input, $key ? 'manual:'.substr($key, 0, 80) : null);
        $this->audit($request, 'workflow.run', $workflow->name);

        return response()->json(['execution' => $run->id], 202);
    }

    public function duplicate(Request $request, int $id)
    {
        $w = $this->find($request, $id);
        $copy = $this->create($request, ['name' => mb_substr($w->name.' (copy)', 0, 120), 'description' => $w->description,
            'category' => $w->category, 'tags' => $w->tags], $w->definition);

        return response()->json($this->present($copy), 201);
    }

    public function destroy(Request $request, int $id)
    {
        $w = $this->find($request, $id);
        $this->audit($request, 'workflow.deleted', $w->name);
        $w->delete();

        return ['ok' => true];
    }

    public function export(Request $request, int $id)
    {
        $w = $this->find($request, $id);
        $graph = $w->definition;
        foreach ($graph['nodes'] as &$node) {
            // Credential ids mean nothing elsewhere, and secrets never leave the server.
            unset($node['config']['credential']);
            $node['config'] = \App\Engine\Redactor::clean($node['config']);
            foreach (['headers', 'query'] as $list) {
                foreach ((array) ($node['config'][$list] ?? []) as $i => $pair) {
                    if (preg_match('/auth|token|key|secret|password|cookie/i', (string) ($pair['key'] ?? ''))) {
                        $node['config'][$list][$i]['value'] = '';
                    }
                }
            }
        }

        return response()->json(['format' => 'tryone-openflow', 'name' => $w->name, 'description' => $w->description,
            'category' => $w->category, 'tags' => $w->tags, 'definition' => $graph])
            ->header('Content-Disposition', 'attachment; filename="'.(Str::slug($w->name) ?: 'workflow').'.json"');
    }

    public function import(Request $request)
    {
        abort_unless($request->input('format') === 'tryone-openflow', 422, 'This is not an OpenFlow export file.');
        $data = $this->input($request, true);
        $graph = $this->graph($data['definition'] ?? []);
        foreach ($graph['nodes'] as &$node) {
            unset($node['config']['credential']);
        }
        $workflow = $this->create($request, $data, $graph);
        $this->audit($request, 'workflow.imported', $workflow->name);

        return response()->json($this->present($workflow), 201);
    }

    public function versions(Request $request, int $id)
    {
        return WorkflowVersion::where('workflow_id', $this->find($request, $id)->id)->orderByDesc('version')->get();
    }

    public function restore(Request $request, int $id, int $version)
    {
        $w = $this->find($request, $id);
        $old = WorkflowVersion::where('workflow_id', $w->id)->where('version', $version)->firstOrFail();
        $request->merge(['definition' => $old->definition]);

        return $this->update($request, $id);
    }

    public function webhook(Request $request, int $id)
    {
        $w = $this->find($request, $id);
        abort_unless((Definition::trigger($w->definition)['type'] ?? '') === 'trigger.webhook', 422, 'This workflow has no webhook trigger.');
        $w->forceFill(['webhook_token' => Str::random(40), 'webhook_secret' => $secret = Str::random(40)])->save();
        $this->audit($request, 'webhook.rotated', $w->name);

        // The secret is shown only in this answer.
        return ['url' => url('/hooks/'.$w->webhook_token), 'secret' => $secret];
    }

    public function logs(Request $request, int $id)
    {
        return WebhookLog::where('workflow_id', $this->find($request, $id)->id)->latest('id')->limit(100)->get();
    }
}
