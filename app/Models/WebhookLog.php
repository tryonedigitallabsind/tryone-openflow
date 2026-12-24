<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebhookLog extends Model
{
    protected $guarded = [];
    public $timestamps = false;

    protected function casts(): array { return ['created_at' => 'datetime']; }
}
