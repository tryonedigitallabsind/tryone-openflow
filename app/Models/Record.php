<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Record extends Model
{
    protected $guarded = [];
    public $timestamps = false;

    protected function casts(): array { return ['data' => 'array', 'created_at' => 'datetime']; }
}
