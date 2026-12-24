<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Credential extends Model
{
    protected $guarded = [];

    protected $hidden = ['data'];

    protected function casts(): array { return ['data' => 'encrypted:array']; }
}
