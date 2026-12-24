<?php

use App\Models\Execution;
use App\Models\WebhookLog;
use App\Services\Dispatcher;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('openflow:tick', fn (Dispatcher $d) => $this->info($d->tick().' scheduled workflows started.'))
    ->purpose('Start due workflows and recover stuck runs');

Artisan::command('openflow:prune', function () {
    $before = now()->subDays(max(1, config('openflow.retention_days')));
    $runs = Execution::where('created_at', '<', $before)->whereIn('status', ['success', 'failed', 'cancelled'])->delete();
    WebhookLog::where('created_at', '<', $before)->delete();
    $this->info("Removed {$runs} old executions.");
})->purpose('Delete execution history older than OPENFLOW_RETENTION_DAYS');

Schedule::command('openflow:tick')->everyMinute()->withoutOverlapping(5);
Schedule::command('openflow:prune')->daily();
