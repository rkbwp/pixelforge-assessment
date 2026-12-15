<?php

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

it('is only for admins', function () {
    config(['services.admin_emails' => ['admin@example.com']]);

    $this->actingAs(User::factory()->create())->get('/admin/report')->assertForbidden();
    expect(User::factory()->make(['email' => 'Admin@Example.com'])->isAdmin())->toBeTrue();
});

it('shows charges, provider cost and profit, and compares with Pixelforge usage', function () {
    config(['services.admin_emails' => ['admin@example.com'], 'services.pixelforge.base_url' => 'https://pf.test/v1']);
    $this->travelTo('2026-12-15 12:00:00');

    $admin = User::factory()->create(['email' => 'admin@example.com']);
    $customer = User::factory()->create();

    foreach ([[305_510_000, 381_887_500], [100_000_000, 125_000_000]] as [$cost, $price]) {
        Generation::create([
            'uuid' => (string) Str::uuid(), 'user_id' => $customer->id, 'prompt' => 'x', 'size' => '1024x1024',
            'quality' => 'low', 'reference_images' => [], 'status' => GenerationStatus::Succeeded,
            'estimated_price_nanos' => $price, 'max_price_nanos' => $price,
            'provider_cost_nanos' => $cost, 'price_nanos' => $price,
            'provider_completed_at' => '2026-12-15 09:00:00',
        ]);
    }

    Http::fake(['pf.test/v1/usage*' => Http::response([
        'object' => 'usage',
        'data' => [['date' => '2026-12-15', 'generations' => 2, 'cost_usd' => '0.405510000']],
        'total' => ['generations' => 2, 'cost_usd' => '0.405510000'],
    ])]);

    $this->actingAs($admin)->get('/admin/report?days=7')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Report')
            ->where('total.charged.exact', '0.506887500')
            ->where('total.cost.exact', '0.405510000')
            ->where('total.profit.exact', '0.101377500')
            ->where('perDay.0.date', '2026-12-15')
            ->where('perDay.0.matches', true)
            ->where('perDay.0.profit.label', '$0.101377500')
            ->has('perDay', 1)
            ->where('perUser.0.generations', 2));
});

it('keeps a day Pixelforge billed even when we recorded nothing', function () {
    config(['services.admin_emails' => ['admin@example.com'], 'services.pixelforge.base_url' => 'https://pf.test/v1']);
    $this->travelTo('2026-12-15 12:00:00');

    Http::fake(['pf.test/v1/usage*' => Http::response([
        'object' => 'usage',
        'data' => [
            ['date' => '2026-12-14', 'generations' => 1, 'cost_usd' => '0.010000000'],
            ['date' => '2026-12-15', 'generations' => 0, 'cost_usd' => '0.000000000'],
        ],
        'total' => ['generations' => 1, 'cost_usd' => '0.010000000'],
    ])]);

    $this->actingAs(User::factory()->create(['email' => 'admin@example.com']))
        ->get('/admin/report?days=7')
        ->assertInertia(fn ($page) => $page
            ->has('perDay', 1)
            ->where('perDay.0.date', '2026-12-14')
            ->where('perDay.0.matches', false));
});
