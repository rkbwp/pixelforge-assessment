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
use Illuminate\Support\Str;

class GenerationService
{
    public function __construct(
        private readonly PixelforgeClient $client,
        private readonly CreditLedger $ledger,
        private readonly Markup $markup,
    ) {}

    /**
     * What the user will pay, markup included, before they submit.
     *
     * @return array{estimate: int, max: int}
     */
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
     * Saves the generation, holds its max price and queues the call to Pixelforge.
     * The row exists (committed) before Pixelforge hears about it, so any webhook
     * always finds it.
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

    /** The local row for a generation object from Pixelforge (a webhook or an API response). */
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
     * Moves our record to the state Pixelforge reports. Safe to call any number of
     * times, in any order: a status only moves forward, final statuses never change,
     * and the money is settled in the same transaction as the move to a final status.
     */
    public function applyProviderState(Generation $generation, array $object): Generation
    {
        return DB::transaction(function () use ($generation, $object) {
            $generation = Generation::query()->lockForUpdate()->findOrFail($generation->id);
            $next = GenerationStatus::from($object['status']);

            $generation->provider_id ??= $object['id'];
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
                // Same final status again: only the signed image URL may be newer.
                $this->fillImage($generation, $object);
            }

            $generation->save();

            return $generation;
        });
    }

    /** Pixelforge never accepted it (rejected, or still busy after our retries). Free. */
    public function failBeforeAcceptance(Generation $generation, string $code, ?string $message): void
    {
        DB::transaction(function () use ($generation, $code, $message) {
            $generation = Generation::query()->lockForUpdate()->findOrFail($generation->id);

            if ($generation->status !== GenerationStatus::Pending) {
                return; // a webhook or a retry got it accepted meanwhile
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
