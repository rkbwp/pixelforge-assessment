<?php

namespace Database\Seeders;

use App\Billing\CreditLedger;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** A demo account with some credit, so you can generate right away. */
    public function run(CreditLedger $ledger): void
    {
        $user = User::factory()->create([
            'name' => 'Demo User',
            'email' => 'demo@example.com',
        ]);

        $ledger->purchase($user, Money::dollarsToNanos('10'));
    }
}
