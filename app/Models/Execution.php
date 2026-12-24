<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Execution extends Model
{
    protected $guarded = [];

    protected $hidden = ['state'];

    protected function casts(): array
    {
        return ['definition' => 'array', 'input' => 'array', 'state' => 'encrypted:array',
            'resume_at' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function nodes() { return $this->hasMany(NodeExecution::class); }

    public function workflow() { return $this->belongsTo(Workflow::class); }
}
