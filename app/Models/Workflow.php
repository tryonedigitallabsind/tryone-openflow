<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Workflow extends Model
{
    protected $guarded = [];

    protected $hidden = ['webhook_secret'];

    protected function casts(): array
    {
        return ['tags' => 'array', 'definition' => 'array', 'webhook_secret' => 'encrypted', 'next_run_at' => 'datetime'];
    }

    public function executions() { return $this->hasMany(Execution::class); }
}
