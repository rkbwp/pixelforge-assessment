<?php

use App\Models\User;

it('seeds a demo user who can generate right away', function () {
    $this->seed();

    $user = User::where('email', 'demo@example.com')->firstOrFail();

    expect($user->balance_nanos)->toBe(10_000_000_000)
        ->and($user->creditEntries()->count())->toBe(1);
});
