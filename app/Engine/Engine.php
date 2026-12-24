<?php

namespace App\Engine;

use App\Jobs\RunExecution;
use App\Models\Execution;
use App\Models\NodeExecution;
use App\Services\Dispatcher;
use Illuminate\Support\Facades\Log;

class Engine
{
    public const FINISHED = ['success', 'failed', 'cancelled'];

    public function __construct(private NodeRegistry $registry) {}

    /**
     * Runs an execution until it finishes or has to wait. Safe to call twice for the same run:
     * only the caller that moves it to "running" does any work.
     */
    public function run(int $executionId): void
    {
        $claimed = Execution::whereKey($executionId)->whereIn('status', ['pending', 'waiting'])
            ->where(fn ($q) => $q->whereNull('resume_at')->orWhere('resume_at', '<=', now()))
            ->update(['status' => 'running', 'resume_at' => null, 'updated_at' => now()]);
        if (! $claimed) {
            return;
        }
        $run = Execution::find($executionId);
        $run->started_at ??= now();
        $run->save();
        try {
            $this->steps($run);
        } catch (\Throwable $e) {
            Log::error('execution crashed', ['execution' => $executionId, 'error' => $e->getMessage()]);
            $this->finish($run, 'failed', 'Unexpected engine error.', $run->state ?? []);
        }
    }

    private function steps(Execution $run): void
    {
        $definition = $run->definition;
        $state = $run->state ?: ['outputs' => [], 'vars' => [], 'done' => [], 'skipped' => [], 'attempts' => [], 'steps' => 0, 'response' => null];
        $nodes = array_column($definition['nodes'], null, 'id');
        $started = microtime(true);

        foreach (Definition::order($definition) ?? [] as $id) {
            $id = (string) $id;
            if (isset($state['done'][$id]) || in_array($id, $state['skipped'], true)) {
                continue;
            }
            $node = $nodes[$id];
            $isTrigger = str_starts_with($node['type'], 'trigger.');
            $parents = [];
            foreach ($definition['edges'] as $e) {
                if ($e['to'] === $id && in_array($e['port'], $state['done'][$e['from']] ?? [], true)) {
                    $parents[$e['from']] = $state['outputs'][$e['from']] ?? [];
                }
            }
            if (! $isTrigger && ! $parents) {
                $state['skipped'][] = $id;   // a branch that was not taken

                continue;
            }
            $input = count($parents) === 1 ? reset($parents) : array_merge([], ...array_map(fn ($p) => (array) $p, array_values($parents)));

            while (true) {
                if (Execution::whereKey($run->id)->value('status') !== 'running') {
                    return;   // cancelled from outside
                }
                if (++$state['steps'] > config('openflow.max_steps')) {
                    $this->finish($run, 'failed', 'Step limit reached.', $state);

                    return;
                }
                if (microtime(true) - $started > config('openflow.max_seconds')) {
                    $this->finish($run, 'failed', 'Execution time limit reached.', $state);

                    return;
                }
                $attempt = ($state['attempts'][$id] ?? 0) + 1;
                $state['attempts'][$id] = $attempt;
                $context = new RunContext($run->workspace_id, $run->workflow_id, $run->depth, $node['config'], [
                    'trigger' => $run->input ?? [], 'nodes' => $state['outputs'], 'vars' => $state['vars'], 'input' => $input,
                ]);
                $context->vars = $state['vars'];
                [$result, $error] = $this->execute($node, $context);
                $this->record($run, $node, $attempt, $isTrigger ? ($run->input ?? []) : $input, $result, $error, $context->secrets);

                if ($error === null) {
                    $state['vars'] = $context->vars;
                    $state['response'] = $context->response ?? $state['response'];
                    $state['outputs'][$id] = $result->output;
                    $state['done'][$id] = $result->ports;
                    if ($result->stop) {
                        $this->finish($run, 'success', null, $state);

                        return;
                    }
                    if ($result->waitSeconds > 0) {
                        $this->wait($run, $state, $result->waitSeconds);

                        return;
                    }
                    break;
                }
                if ($error->retryable && $attempt <= $node['retries']) {
                    if ($node['retryDelay'] > 0) {
                        $this->wait($run, $state, $node['retryDelay']);

                        return;
                    }

                    continue;
                }
                if ($node['onError'] === 'stop') {
                    $this->finish($run, 'failed', ($node['name'] ?: $node['type']).': '.$error->getMessage(), $state);

                    return;
                }
                $state['outputs'][$id] = ['error' => $error->getMessage()];
                $state['done'][$id] = $node['onError'] === 'branch' ? ['error'] : ['main'];
                break;
            }
        }
        $this->finish($run, 'success', null, $state);
    }

    /** @return array{0: ?NodeResult, 1: ?NodeException} */
    private function execute(array $node, RunContext $context): array
    {
        try {
            $type = $this->registry->get($node['type']) ?? throw new NodeException('This node type is no longer available.', false);
            $result = ($type['handler'])($context);
            if (strlen((string) json_encode($result->output, JSON_INVALID_UTF8_SUBSTITUTE)) > config('openflow.max_data_kb') * 1024) {
                throw new NodeException('The output is larger than the data limit.', false);
            }

            return [$result, null];
        } catch (NodeException $e) {
            return [null, $e];
        } catch (\Throwable $e) {
            Log::warning('node failed', ['type' => $node['type'], 'error' => $e->getMessage()]);

            return [null, new NodeException('The node could not be completed. Check its settings.')];
        }
    }

    private function record(Execution $run, array $node, int $attempt, mixed $input, ?NodeResult $result, ?NodeException $error, array $secrets): void
    {
        NodeExecution::create([
            'execution_id' => $run->id, 'node_id' => $node['id'],
            'node_name' => $node['name'] ?: ($this->registry->get($node['type'])['label'] ?? $node['type']),
            'type' => $node['type'], 'status' => $error ? 'failed' : 'success', 'attempt' => $attempt,
            'input' => Redactor::snapshot($input, $secrets),
            'output' => $result ? Redactor::snapshot($result->output, $secrets) : null,
            'error' => $error ? Redactor::clean($error->getMessage(), $secrets) : null,
            'started_at' => now(), 'finished_at' => now(), 'duration_ms' => 0,
        ]);
    }

    private function wait(Execution $run, array $state, int $seconds): void
    {
        $at = now()->addSeconds($seconds);
        $saved = Execution::whereKey($run->id)->where('status', 'running')->exists();
        if (! $saved) {
            return;
        }
        $run->fill(['status' => 'waiting', 'resume_at' => $at, 'state' => $state])->save();
        RunExecution::dispatch($run->id)->delay($at);
    }

    private function finish(Execution $run, string $status, ?string $error, array $state): void
    {
        if (Execution::whereKey($run->id)->value('status') !== 'running') {
            return;
        }
        $run->fill([
            'status' => $status, 'error' => $error, 'resume_at' => null, 'finished_at' => now(),
            'duration_ms' => (int) $run->started_at->diffInMilliseconds(now(), true),
            // Kept after a failure so the run can be continued from the failed node.
            'state' => $status === 'failed' ? $state : ($state['response'] ? ['response' => $state['response']] : null),
        ])->save();
        app(Dispatcher::class)->event($run->workspace_id, $status === 'success' ? 'execution.succeeded' : 'execution.failed', [
            'execution' => $run->id, 'workflow' => $run->workflow_id, 'error' => $error,
        ], $run->depth, $run->workflow_id);
    }
}
