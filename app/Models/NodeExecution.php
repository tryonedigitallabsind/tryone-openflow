<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NodeExecution extends Model
{
    protected $guarded = [];
    public $timestamps = false;

    protected function casts(): array { return ['input' => 'array', 'output' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime']; }
}
