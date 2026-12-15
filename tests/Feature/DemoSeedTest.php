<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('seeds a demo user who can generate right away', function () {
    $this->seed();

    $user = User::where('email', 'demo@example.com')->firstOrFail();

    expect($user->balance_nanos)->toBe(10_000_000_000)
        ->and($user->creditEntries()->count())->toBe(1)
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Hash::check('password', $user->password))->toBeTrue();
});

it('does not add the credit twice when seeding again', function () {
    $this->seed();
    $this->seed();

    expect(User::where('email', 'demo@example.com')->count())->toBe(1)
        ->and(User::where('email', 'demo@example.com')->value('balance_nanos'))->toBe(10_000_000_000);
});
