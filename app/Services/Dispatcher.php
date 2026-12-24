<?php

namespace App\Services;

use App\Engine\Definition;
use App\Engine\Engine;
use App\Jobs\RunExecution;
use App\Models\Execution;
use App\Models\Record;
use App\Models\Workflow;
use Cron\CronExpression;
use Illuminate\Database\UniqueConstraintViolationException;

/** Turns triggers into execution records. */
class Dispatcher
{
    private const MAX_DEPTH = 3;   // how far events may chain workflows

    public function start(Workflow $workflow, string $trigger, array $input = [], ?string $key = null, int $depth = 0, bool $sync = false): Execution
    {
        if ($key !== null && $existing = Execution::where('workflow_id', $workflow->id)->where('idempotency_key', $key)->first()) {
            $existing->duplicate = true;

            return $existing;
        }
        try {
            $run = Execution::create([
                'workspace_id' => $workflow->workspace_id, 'workflow_id' => $workflow->id,
                'workflow_version' => $workflow->version, 'definition' => $workflow->definition,
                'trigger' => $trigger, 'input' => $input, 'depth' => $depth, 'idempotency_key' => $key,
            ]);
        } catch (UniqueConstraintViolationException) {
            $existing = Execution::where('workflow_id', $workflow->id)->where('idempotency_key', $key)->firstOrFail();
            $existing->duplicate = true;

            return $existing;
        }
        if ($sync) {
            app(Engine::class)->run($run->id);
        } else {
            RunExecution::dispatch($run->id);
        }

        return $run;
    }

    public function event(int $workspaceId, string $name, array $payload, int $depth, ?int $source = null): int
    {
        return $this->matching($workspaceId, 'trigger.event', 'event', $name, ['event' => $name] + $payload, $depth, $source);
    }

    public function record(Record $record, int $depth = -1, ?int $source = null): int
    {
        return $this->matching($record->workspace_id, 'trigger.database', 'collection', $record->collection,
            ['collection' => $record->collection, 'id' => $record->id, 'data' => $record->data], $depth, $source);
    }

    private function matching(int $workspaceId, string $type, string $field, string $value, array $input, int $depth, ?int $source): int
    {
        if ($depth >= self::MAX_DEPTH) {
            return 0;
        }
        $started = 0;
        foreach (Workflow::where('workspace_id', $workspaceId)->where('status', 'active')->when($source, fn ($q) => $q->whereKeyNot($source))->get() as $workflow) {
            $node = Definition::trigger($workflow->definition);
            if ($node && $node['type'] === $type && ($node['config'][$field] ?? null) === $value) {
                $this->start($workflow, substr($type, 8), $input, depth: $depth + 1);
                $started++;
            }
        }

        return $started;
    }

    /** When a schedule or interval workflow should next run, in UTC. */
    public function nextRun(Workflow $workflow): ?\DateTimeInterface
    {
        $node = Definition::trigger($workflow->definition);
        if ($workflow->status !== 'active' || ! $node) {
            return null;
        }
        if ($node['type'] === 'trigger.interval') {
            return now()->addMinutes(max(1, (int) $node['config']['minutes']));
        }
        if ($node['type'] === 'trigger.schedule') {
            $zone = $node['config']['timezone'];
            $next = (new CronExpression($node['config']['cron']))->getNextRunDate(now()->setTimezone($zone), 0, false, $zone);

            return \Illuminate\Support\Carbon::instance($next)->utc();
        }

        return null;
    }

    /** Called every minute by the scheduler. */
    public function tick(): int
    {
        $count = 0;
        foreach (Workflow::where('status', 'active')->whereNotNull('next_run_at')->where('next_run_at', '<=', now())->get() as $workflow) {
            $due = $workflow->getRawOriginal('next_run_at');
            $next = $this->nextRun($workflow);
            // Moving next_run_at is the claim: two schedulers cannot both start this run.
            if (Workflow::whereKey($workflow->id)->where('next_run_at', $due)->update(['next_run_at' => $next])) {
                $this->start($workflow, 'schedule', ['scheduled_for' => (string) $due], 'schedule:'.$due);
                $count++;
            }
        }
        // Delayed jobs that were lost, and runs that died with their worker.
        foreach (Execution::where('status', 'waiting')->where('resume_at', '<=', now()->subMinute())->pluck('id') as $id) {
            RunExecution::dispatch($id);
        }
        foreach (Execution::where('status', 'pending')->where('created_at', '<=', now()->subMinutes(5))->pluck('id') as $id) {
            RunExecution::dispatch($id);
        }
        Execution::where('status', 'running')->where('updated_at', '<=', now()->subMinutes(15))
            ->update(['status' => 'failed', 'error' => 'The worker stopped while this run was in progress.', 'finished_at' => now()]);

        return $count;
    }

    public function cancel(Execution $run): bool
    {
        return (bool) Execution::whereKey($run->id)->whereNotIn('status', Engine::FINISHED)
            ->update(['status' => 'cancelled', 'resume_at' => null, 'finished_at' => now()]);
    }
}
