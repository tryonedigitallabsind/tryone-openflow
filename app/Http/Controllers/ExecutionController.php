<?php

namespace App\Http\Controllers;

use App\Jobs\RunExecution;
use App\Models\Execution;
use App\Services\Dispatcher;
use Illuminate\Http\Request;

class ExecutionController extends Controller
{
    private function find(Request $request, int $id): Execution
    {
        return Execution::where('workspace_id', $this->ws($request))->findOrFail($id);
    }

    public function index(Request $request)
    {
        return Execution::where('workspace_id', $this->ws($request))
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->query('workflow'), fn ($q, $v) => $q->where('workflow_id', $v))
            ->with('workflow:id,name')->latest('id')
            ->paginate(25, ['id', 'workflow_id', 'status', 'trigger', 'error', 'duration_ms', 'created_at', 'finished_at', 'resume_at']);
    }

    public function show(Request $request, int $id)
    {
        $run = $this->find($request, $id);

        return $run->only('id', 'workflow_id', 'workflow_version', 'status', 'trigger', 'error', 'duration_ms',
            'created_at', 'started_at', 'finished_at', 'resume_at') + [
                'workflow' => $run->workflow?->only('id', 'name'),
                'input' => \App\Engine\Redactor::clean($run->input),
                'retries' => $run->nodes()->where('attempt', '>', 1)->count(),
                'nodes' => $run->nodes()->orderBy('id')->get(),
            ];
    }

    public function cancel(Request $request, int $id, Dispatcher $dispatcher)
    {
        abort_unless($dispatcher->cancel($this->find($request, $id)), 409, 'This run has already finished.');
        $this->audit($request, 'execution.cancelled', "#{$id}");

        return ['ok' => true];
    }

    /** A new run with the same input, on the current version. */
    public function rerun(Request $request, int $id, Dispatcher $dispatcher)
    {
        $run = $this->find($request, $id);
        $definition = app(\App\Engine\Definition::class);
        $errors = $definition->errors($run->workflow->definition, $this->ws($request));
        abort_if((bool) $errors, 422, implode(' ', $errors));

        return response()->json(['execution' => $dispatcher->start($run->workflow, 'rerun', $run->input ?? [])->id], 202);
    }

    /** Continues a failed run from the node that failed; finished nodes are not run again. */
    public function resume(Request $request, int $id)
    {
        $run = $this->find($request, $id);
        $state = $run->state;
        abort_unless($run->status === 'failed' && $state && isset($state['done']), 409, 'This run cannot be continued.');
        $state['attempts'] = [];
        $state['steps'] = 0;
        $run->fill(['status' => 'pending', 'error' => null, 'finished_at' => null, 'state' => $state])->save();
        RunExecution::dispatch($run->id);

        return response()->json(['execution' => $run->id], 202);
    }
}
