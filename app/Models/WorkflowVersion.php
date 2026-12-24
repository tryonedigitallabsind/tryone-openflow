<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkflowVersion extends Model
{
    protected $guarded = [];
    public $timestamps = false;

    protected function casts(): array { return ['definition' => 'array', 'created_at' => 'datetime']; }
}
