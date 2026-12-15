<?php

namespace App\Billing;

use App\Models\CreditEntry;
use App\Models\Generation;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * The only code that changes a balance. Each change writes a ledger row and
 * updates users.balance_nanos while the user row is locked.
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

    /** Caller must hold a lock on $user inside a transaction. */
    public function hold(User $user, Generation $generation): void
    {
        $this->record($user, CreditEntry::HOLD, -$generation->max_price_nanos, $generation,
            'Held while generating');
    }

    /**
     * Returns whatever part of the hold wasn't charged. The unique
     * (generation_id, type) index makes a second settle fail.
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
