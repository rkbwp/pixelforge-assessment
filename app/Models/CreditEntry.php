<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One row in the credit ledger. A user's balance is the sum of their entries. */
class CreditEntry extends Model
{
    public const PURCHASE = 'purchase';

    public const HOLD = 'hold';      // the max price, taken when a generation is submitted

    public const SETTLE = 'settle';  // gives back what wasn't used (all of it if it failed)

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount_nanos' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function generation(): BelongsTo
    {
        return $this->belongsTo(Generation::class);
    }
}
