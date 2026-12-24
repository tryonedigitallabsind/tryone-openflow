<?php

namespace App\Jobs;

use App\Engine\Engine;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RunExecution implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;       // claiming the run makes a second delivery harmless

    public int $timeout = 300;

    public function __construct(public int $executionId) {}

    public function handle(Engine $engine): void
    {
        $engine->run($this->executionId);
    }
}
