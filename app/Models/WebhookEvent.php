<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Every Pixelforge event we accepted. The unique event_id is what stops double processing. */
class WebhookEvent extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'processed_at' => 'datetime'];
    }
}
