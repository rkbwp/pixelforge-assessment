<?php

namespace App\Models;

use App\Enums\GenerationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Generation extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => GenerationStatus::class,
            'reference_images' => 'array',
            'usage' => 'array',
            'rates' => 'array',
            'estimated_price_nanos' => 'integer',
            'max_price_nanos' => 'integer',
            'provider_cost_nanos' => 'integer',
            'price_nanos' => 'integer',
            'image_url_expires_at' => 'datetime',
            'provider_completed_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The body we send to POST /v1/generations. */
    public function providerParams(): array
    {
        return array_filter([
            'prompt' => $this->prompt,
            'size' => $this->size,
            'quality' => $this->quality,
            'reference_images' => $this->reference_images ?: null,
            // Lets a webhook find this row even if it arrives before our POST returns.
            'metadata' => ['generation_id' => $this->uuid],
        ], fn ($value) => $value !== null);
    }
}
