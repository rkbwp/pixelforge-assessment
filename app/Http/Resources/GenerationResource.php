<?php

namespace App\Http\Resources;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Generation */
class GenerationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $imageExpired = $this->image_url_expires_at?->isPast() ?? false;

        return [
            'id' => $this->uuid,
            'prompt' => $this->prompt,
            'size' => $this->size,
            'quality' => $this->quality,
            'reference_images' => $this->reference_images,
            'status' => $this->status->value,
            'is_final' => $this->status->isFinal(),
            'notice' => $this->notice,
            'estimated_price' => $this->money($this->estimated_price_nanos),
            'max_price' => $this->money($this->max_price_nanos),
            'price' => $this->price_nanos === null ? null : $this->money($this->price_nanos),
            'image_url' => $imageExpired ? null : $this->image_url,
            'image_expired' => $this->image_url !== null && $imageExpired,
            'error' => $this->status === GenerationStatus::Failed ? $this->friendlyError() : null,
            'created_at' => $this->created_at->toIso8601String(),
            'completed_at' => $this->provider_completed_at?->toIso8601String(),
        ];
    }

    private function money(int $nanos): array
    {
        return ['label' => Money::format($nanos), 'exact' => Money::nanosToDollars($nanos)];
    }

    private function friendlyError(): string
    {
        return match ($this->error_code) {
            'generation_failed' => 'Pixelforge couldn\'t make an image from this prompt. You weren\'t charged.',
            'internal_error' => 'Pixelforge had a problem on its side. You weren\'t charged, and trying again usually works.',
            'content_policy_violation' => 'Pixelforge rejected this prompt under its content policy. You weren\'t charged.',
            'daily_limit_exceeded' => 'Today\'s image limit with Pixelforge is used up. You weren\'t charged. It resets at midnight UTC.',
            'submission_lost' => 'The request didn\'t reach Pixelforge. You weren\'t charged, so please try again.',
            'rate_limit_exceeded', 'concurrency_limit_exceeded', 'overloaded', 'connection_failed' => 'Pixelforge stayed too busy to take this request. You weren\'t charged, so please try again.',
            'validation_failed' => 'Pixelforge rejected the request: '.$this->error_message.' You weren\'t charged.',
            default => 'Something went wrong and the image wasn\'t made. You weren\'t charged.',
        };
    }
}
