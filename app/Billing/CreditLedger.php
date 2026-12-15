<?php

namespace App\Billing;

use App\Models\CreditEntry;
use App\Models\Generation;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * The only place that changes a user's balance. Every change is a ledger row plus
 * the same amount on users.balance_nanos, in one transaction with the user row locked,
 * so two requests can't both spend the same credit.
 */
class CreditLedger
{
    public function purchase(User $user, int $amountNanos): void
    {
        DB::transaction(function () use ($user, $amountNanos) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);

            $this->record($locked, CreditEntry::PURCHASE, $amountNanos, null,
                'Bought '.Money::format($amountNanos, 2).' of credits');
        });
    }

    /** Takes the generation's max price. Call inside a transaction with $user locked. */
    public function hold(User $user, Generation $generation): void
    {
        $this->record($user, CreditEntry::HOLD, -$generation->max_price_nanos, $generation,
            'Held while generating');
    }

    /**
     * Gives back the part of the hold that wasn't used. Called once, when the
     * generation reaches its final status: $chargedNanos is 0 for a failure.
     * The unique (generation_id, type) index makes a second settle impossible.
     */
    public function settle(Generation $generation, int $chargedNanos): void
    {
        $user = User::query()->lockForUpdate()->findOrFail($generation->user_id);

        $this->record($user, CreditEntry::SETTLE, $generation->max_price_nanos - $chargedNanos, $generation,
            $chargedNanos > 0 ? 'Charged '.Money::format($chargedNanos).', rest of hold returned' : 'Failed, hold returned');
    }

    private function record(User $user, string $type, int $amountNanos, ?Generation $generation, string $description): void
    {
        CreditEntry::create([
            'user_id' => $user->id,
            'generation_id' => $generation?->id,
            'type' => $type,
            'amount_nanos' => $amountNanos,
            'description' => $description,
        ]);

        $user->increment('balance_nanos', $amountNanos);
    }
}
