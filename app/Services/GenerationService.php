<?php

namespace App\Services;

use App\Billing\CreditLedger;
use App\Billing\InsufficientCredits;
use App\Billing\Markup;
use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use App\Pixelforge\CostCalculator;
use App\Pixelforge\PixelforgeClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class GenerationService
{
    public function __construct(
        private readonly PixelforgeClient $client,
        private readonly CreditLedger $ledger,
        private readonly Markup $markup,
    ) {}

    /** @return array{estimate: int, max: int} prices with the markup included */
    public function quote(string $prompt, string $size, string $quality, int $referenceImages): array
    {
        $cost = (new CostCalculator($this->client->pricing()))
            ->estimate($prompt, $size, $quality, $referenceImages);

        return [
            'estimate' => $this->markup->apply($cost['estimate']),
            'max' => $this->markup->apply($cost['max']),
        ];
    }

    /**
     * The job is dispatched after commit, so the row exists before Pixelforge
     * can send a webhook about it.
     */
    public function create(User $user, array $input): Generation
    {
        $references = array_values($input['reference_images'] ?? []);
        $quote = $this->quote($input['prompt'], $input['size'], $input['quality'], count($references));

        return DB::transaction(function () use ($user, $input, $references, $quote) {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($user->balance_nanos < $quote['max']) {
                throw new InsufficientCredits;
            }

            $generation = $user->generations()->create([
                'uuid' => (string) Str::uuid(),
                'prompt' => $input['prompt'],
                'size' => $input['size'],
                'quality' => $input['quality'],
                'reference_images' => $references,
                'status' => GenerationStatus::Pending,
                'estimated_price_nanos' => $quote['estimate'],
                'max_price_nanos' => $quote['max'],
            ]);

            $this->ledger->hold($user, $generation);

            SubmitGeneration::dispatch($generation)->afterCommit();

            return $generation;
        });
    }

    public function findForProviderObject(array $object): ?Generation
    {
        $providerId = $object['id'] ?? null;
        $ourId = $object['metadata']['generation_id'] ?? null;

        if (! is_string($providerId) && ! is_string($ourId)) {
            return null;
        }

        return Generation::query()
            ->when(is_string($providerId), fn ($query) => $query->orWhere('provider_id', $providerId))
            ->when(is_string($ourId), fn ($query) => $query->orWhere('uuid', $ourId))
            ->first();
    }

    /**
     * Safe to call repeatedly and in any order: the status only moves forward,
     * and the money is settled in the same transaction as the final status.
     */
    public function applyProviderState(Generation $generation, array $object): Generation
    {
        return DB::transaction(function () use ($generation, $object) {
            $generation = Generation::query()->lockForUpdate()->findOrFail($generation->id);
            $next = GenerationStatus::tryFrom($object['status'] ?? '');

            if ($next === null) {
                Log::warning('Unknown Pixelforge status ignored', ['generation' => $generation->uuid, 'status' => $object['status'] ?? null]);

                return $generation;
            }

            $generation->provider_id ??= $object['id'] ?? null;
            $generation->last_synced_at = now();

            if ($generation->status->canMoveTo($next)) {
                $generation->status = $next;
                $generation->notice = null;

                match ($next) {
                    GenerationStatus::Succeeded => $this->recordSuccess($generation, $object),
                    GenerationStatus::Failed => $this->recordFailure(
                        $generation,
                        $object['error']['code'] ?? 'unknown_error',
                        $object['error']['message'] ?? null,
                        $object['completed_at'] ?? null,
                    ),
                    default => null,
                };
            } elseif ($generation->status === GenerationStatus::Succeeded && $next === GenerationStatus::Succeeded) {
                // A repeat of the success event may carry a fresher signed URL.
                $this->fillImage($generation, $object);
            }

            $generation->save();

            return $generation;
        });
    }

    /** Pixelforge never accepted it, so nothing is charged. */
    public function failBeforeAcceptance(Generation $generation, string $code, ?string $message): void
    {
        DB::transaction(function () use ($generation, $code, $message) {
            $generation = Generation::query()->lockForUpdate()->findOrFail($generation->id);

            if ($generation->status !== GenerationStatus::Pending) {
                return;
            }

            $generation->status = GenerationStatus::Failed;
            $generation->notice = null;
            $this->recordFailure($generation, $code, $message, null);
            $generation->save();
        });
    }

    private function recordSuccess(Generation $generation, array $object): void
    {
        $cost = CostCalculator::cost($object['usage'], $object['rates']);

        $price = $this->markup->apply($cost);

        // The UI promises the price never exceeds the held max. If Pixelforge uses
        // more tokens than its documented ranges, we absorb the difference.
        if ($price > $generation->max_price_nanos) {
            Log::warning('Pixelforge cost exceeded the held maximum', ['generation' => $generation->uuid, 'cost_nanos' => $cost]);
            $price = $generation->max_price_nanos;
        }

        $generation->fill([
            'usage' => $object['usage'],
            'rates' => $object['rates'],
            'provider_cost_nanos' => $cost,
            'price_nanos' => $price,
            'provider_completed_at' => Carbon::parse($object['completed_at']),
        ]);
        $this->fillImage($generation, $object);

        $this->ledger->settle($generation, $price);
    }

    private function recordFailure(Generation $generation, string $code, ?string $message, ?string $completedAt): void
    {
        $generation->fill([
            'error_code' => $code,
            'error_message' => $message,
            'provider_cost_nanos' => 0,
            'price_nanos' => 0,
            'provider_completed_at' => $completedAt ? Carbon::parse($completedAt) : null,
        ]);

        $this->ledger->settle($generation, 0);
    }

    private function fillImage(Generation $generation, array $object): void
    {
        if (! empty($object['image_url'])) {
            $generation->image_url = $object['image_url'];
            $generation->image_url_expires_at = isset($object['image_url_expires_at'])
                ? Carbon::parse($object['image_url_expires_at'])
                : null;
        }
    }
}
