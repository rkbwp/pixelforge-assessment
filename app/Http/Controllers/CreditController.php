<?php

namespace App\Http\Controllers;

use App\Billing\CreditLedger;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** A pretend checkout: no payment, the credits are simply added. */
class CreditController
{
    /** Dollar amounts the "Buy credits" buttons offer. */
    public const PACKS = [5, 10, 25];

    public function store(Request $request, CreditLedger $ledger): RedirectResponse
    {
        $data = $request->validate(['dollars' => ['required', 'integer', 'in:'.implode(',', self::PACKS)]]);

        $nanos = $data['dollars'] * Money::NANOS_PER_DOLLAR;
        $ledger->purchase($request->user(), $nanos);

        return back()->with('status', 'Added '.Money::format($nanos, 2).' of credits.');
    }
}
