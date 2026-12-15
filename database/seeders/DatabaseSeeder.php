<?php

namespace Database\Seeders;

use App\Billing\CreditLedger;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * A demo account with some credit, so you can generate right away.
     * No factories: production installs without dev dependencies (Faker).
     * Safe to run again: the credit is only added when the user is new.
     */
    public function run(CreditLedger $ledger): void
    {
        $user = User::firstOrNew(['email' => 'demo@example.com']);

        if ($user->exists) {
            return;
        }

        $user->forceFill([
            'name' => 'Demo User',
            'password' => 'password',
            'email_verified_at' => now(),
        ])->save();

        $ledger->purchase($user, Money::dollarsToNanos('10'));
    }
}
