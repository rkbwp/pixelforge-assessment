<?php

use App\Billing\CreditLedger;
use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Jobs\SyncGeneration;
use App\Models\CreditEntry;
use App\Models\Generation;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Pixelforge\PixelforgeClient;
use App\Services\GenerationService;
use App\Support\Money;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\Pixelforge;

const BASE = 'https://pixelforge.promptedit.dev/v1';

// Charge for the docs' example usage: $0.30551 x 1.25 = $0.3818875
const EXAMPLE_PRICE = 381_887_500;

beforeEach(function () {
    config([
        'services.pixelforge.base_url' => BASE,
        'services.pixelforge.api_key' => 'pk_test',
        'services.pixelforge.webhook_secret' => Pixelforge::SECRET,
    ]);

    Http::preventStrayRequests();
    Http::fake([BASE.'/pricing' => Http::response(Pixelforge::pricing())]);

    $this->user = User::factory()->create(['balance_nanos' => 10 * Money::NANOS_PER_DOLLAR]);
});

/** A generation already sent to Pixelforge, with its max price held. */
function acceptedGeneration(User $user, array $attributes = []): Generation
{
    $generation = $user->generations()->create($attributes + [
        'uuid' => (string) Str::uuid(),
        'provider_id' => 'gen_TEST1',
        'prompt' => 'A lighthouse',
        'size' => '1536x1024',
        'quality' => 'high',
        'reference_images' => [],
        'status' => GenerationStatus::Queued,
        'estimated_price_nanos' => 400_000_000,
        'max_price_nanos' => 500_000_000,
    ]);

    app(CreditLedger::class)->hold($user, $generation);

    return $generation;
}

function postWebhook(array $event, ?string $signature = null)
{
    $body = json_encode($event);

    return test()->call('POST', '/webhooks/pixelforge', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PIXELFORGE_SIGNATURE' => $signature ?? Pixelforge::signature($body),
    ], $body);
}

it('quotes the price with the markup before submitting', function () {
    $this->actingAs($this->user)
        ->postJson('/generations/estimate', [
            'prompt' => str_repeat('a', 400), 'size' => '1536x1024', 'quality' => 'high', 'reference_images' => 2,
        ])
        ->assertOk()
        ->assertJsonPath('max.exact', '0.467343750')        // $0.373875 x 1.25
        ->assertJsonPath('estimate.exact', '0.412562500')   // $0.33005 x 1.25
        ->assertJsonPath('affordable', true);
});

it('holds the max price and queues the request', function () {
    Queue::fake();

    $this->actingAs($this->user)->post('/generations', [
        'prompt' => str_repeat('a', 400), 'size' => '1536x1024', 'quality' => 'high',
        'reference_images' => ['https://example.com/a.png', 'https://example.com/b.png', ''],
    ])->assertSessionHasNoErrors();

    $generation = Generation::sole();
    expect($generation->status)->toBe(GenerationStatus::Pending)
        ->and($generation->reference_images)->toHaveCount(2)
        ->and($generation->max_price_nanos)->toBe(467_343_750)
        ->and($this->user->fresh()->balance_nanos)->toBe(10 * Money::NANOS_PER_DOLLAR - 467_343_750);

    Queue::assertPushed(SubmitGeneration::class);
});

it('refuses to generate without enough credit', function () {
    Queue::fake();
    $this->user->forceFill(['balance_nanos' => 1000])->save();

    $this->actingAs($this->user)
        ->post('/generations', ['prompt' => 'A cat', 'size' => '1024x1024', 'quality' => 'high'])
        ->assertSessionHasErrors('balance');

    expect(Generation::count())->toBe(0);
    Queue::assertNothingPushed();
});

it('validates like Pixelforge does', function () {
    $this->actingAs($this->user)->post('/generations', [
        'prompt' => str_repeat('a', 4001), 'size' => '999x999', 'quality' => 'ultra',
        'reference_images' => ['ftp://example.com/a.png'],
    ])->assertSessionHasErrors(['prompt', 'size', 'quality', 'reference_images.0']);
});

it('limits each user to 20 generate requests a minute', function () {
    foreach (range(1, 20) as $i) {
        $this->actingAs($this->user)->post('/generations', [])->assertSessionHasErrors('prompt');
    }

    $this->actingAs($this->user)->post('/generations', [])->assertTooManyRequests();
    $this->actingAs(User::factory()->create())->post('/generations', [])->assertSessionHasErrors('prompt');
});

it('submits with an idempotency key and our id in metadata', function () {
    Http::fake([BASE.'/generations' => Http::response(Pixelforge::generation('queued'), 202)]);
    $generation = acceptedGeneration($this->user, ['provider_id' => null, 'status' => GenerationStatus::Pending]);

    (new SubmitGeneration($generation))->handle(app(PixelforgeClient::class), app(GenerationService::class));

    Http::assertSent(fn (HttpRequest $request) => $request->url() === BASE.'/generations'
        && $request->header('Idempotency-Key')[0] === $generation->uuid
        && $request['metadata'] === ['generation_id' => $generation->uuid]
        && ! array_key_exists('reference_images', $request->data()));

    expect($generation->fresh())
        ->status->toBe(GenerationStatus::Queued)
        ->provider_id->toBe('gen_TEST1');
});

it('charges the exact cost plus 25% when a generation succeeds', function () {
    $generation = acceptedGeneration($this->user);

    postWebhook(Pixelforge::event('evt_1', Pixelforge::generation('succeeded')))->assertNoContent();

    expect($generation->fresh())
        ->status->toBe(GenerationStatus::Succeeded)
        ->provider_cost_nanos->toBe(305_510_000)
        ->price_nanos->toBe(EXAMPLE_PRICE)
        ->image_url->not->toBeNull();

    expect($this->user->fresh()->balance_nanos)->toBe(10 * Money::NANOS_PER_DOLLAR - EXAMPLE_PRICE)
        ->and((int) CreditEntry::where('generation_id', $generation->id)->sum('amount_nanos'))->toBe(-EXAMPLE_PRICE);
});

it('records an event delivered twice only once', function () {
    $generation = acceptedGeneration($this->user);
    $event = Pixelforge::event('evt_1', Pixelforge::generation('succeeded'));

    postWebhook($event)->assertNoContent();
    postWebhook($event)->assertNoContent();

    expect(WebhookEvent::count())->toBe(1)
        ->and(CreditEntry::where('generation_id', $generation->id)->count())->toBe(2) // one hold, one settle
        ->and($this->user->fresh()->balance_nanos)->toBe(10 * Money::NANOS_PER_DOLLAR - EXAMPLE_PRICE);
});

it('charges once even if two different success events arrive', function () {
    acceptedGeneration($this->user);

    postWebhook(Pixelforge::event('evt_1', Pixelforge::generation('succeeded')));
    postWebhook(Pixelforge::event('evt_2', Pixelforge::generation('succeeded')));

    expect($this->user->fresh()->balance_nanos)->toBe(10 * Money::NANOS_PER_DOLLAR - EXAMPLE_PRICE);
});

it('never moves a generation back when events arrive out of order', function () {
    $generation = acceptedGeneration($this->user);

    postWebhook(Pixelforge::event('evt_2', Pixelforge::generation('succeeded')));
    postWebhook(Pixelforge::event('evt_1', Pixelforge::generation('processing')));
    postWebhook(Pixelforge::event('evt_0', Pixelforge::generation('queued')));

    expect($generation->fresh()->status)->toBe(GenerationStatus::Succeeded)
        ->and(WebhookEvent::count())->toBe(3);
});

it('makes failed generations free', function () {
    $generation = acceptedGeneration($this->user);

    postWebhook(Pixelforge::event('evt_1', Pixelforge::generation('processing')));
    postWebhook(Pixelforge::event('evt_2', Pixelforge::generation('failed')));

    expect($generation->fresh())
        ->status->toBe(GenerationStatus::Failed)
        ->price_nanos->toBe(0)
        ->error_code->toBe('internal_error');

    expect($this->user->fresh()->balance_nanos)->toBe(10 * Money::NANOS_PER_DOLLAR);
});

it('handles a webhook that arrives before our POST returns', function () {
    Http::fake([BASE.'/generations' => Http::response(Pixelforge::generation('queued'), 202)]);
    $generation = acceptedGeneration($this->user, ['provider_id' => null, 'status' => GenerationStatus::Pending]);

    // Pixelforge only knows our id from metadata at this point.
    postWebhook(Pixelforge::event('evt_1', Pixelforge::generation('processing', ['metadata' => ['generation_id' => $generation->uuid]])));
    expect($generation->fresh())->status->toBe(GenerationStatus::Processing)->provider_id->toBe('gen_TEST1');

    // The slower POST response (still "queued") must not move it back, and the job must not send twice.
    (new SubmitGeneration($generation))->handle(app(PixelforgeClient::class), app(GenerationService::class));

    expect($generation->fresh()->status)->toBe(GenerationStatus::Processing);
    Http::assertNotSent(fn (HttpRequest $request) => $request->url() === BASE.'/generations');
});

it('rejects webhooks with a bad or old signature', function () {
    $generation = acceptedGeneration($this->user);
    $event = Pixelforge::event('evt_1', Pixelforge::generation('succeeded'));
    $body = json_encode($event);

    postWebhook($event, Pixelforge::signature($body, secret: 'whsec_wrong'))->assertStatus(400);
    postWebhook($event, Pixelforge::signature($body, time() - 600))->assertStatus(400);
    postWebhook($event, 'garbage')->assertStatus(400);

    expect($generation->fresh()->status)->toBe(GenerationStatus::Queued)
        ->and(WebhookEvent::count())->toBe(0);
});

it('acknowledges ping events', function () {
    postWebhook(['id' => 'evt_ping', 'object' => 'event', 'type' => 'ping', 'data' => []])->assertNoContent();
});

it('retries when Pixelforge is overloaded, respecting Retry-After', function () {
    Http::fake([BASE.'/generations' => Http::response(Pixelforge::error('api_error', 'overloaded'), 503, ['Retry-After' => '7'])]);
    $generation = acceptedGeneration($this->user, ['provider_id' => null, 'status' => GenerationStatus::Pending]);

    $job = (new SubmitGeneration($generation))->withFakeQueueInteractions();
    $job->handle(app(PixelforgeClient::class), app(GenerationService::class));

    $job->assertReleased(delay: 7);
    expect($generation->fresh())
        ->status->toBe(GenerationStatus::Pending)
        ->notice->toContain('busy');
});

it('waits for a free slot when the concurrency limit is hit', function () {
    Http::fake([BASE.'/generations' => Http::response(Pixelforge::error('rate_limit_error', 'concurrency_limit_exceeded'), 429, ['Retry-After' => '5'])]);
    $generation = acceptedGeneration($this->user, ['provider_id' => null, 'status' => GenerationStatus::Pending]);

    $job = (new SubmitGeneration($generation))->withFakeQueueInteractions();
    $job->handle(app(PixelforgeClient::class), app(GenerationService::class));

    $job->assertReleased(delay: 5);
    expect($generation->fresh()->notice)->toContain('free slot');
});

it('fails for free when Pixelforge rejects the prompt', function () {
    Http::fake([BASE.'/generations' => Http::response(Pixelforge::error('invalid_request_error', 'content_policy_violation'), 400)]);
    $generation = acceptedGeneration($this->user, ['provider_id' => null, 'status' => GenerationStatus::Pending]);

    $job = (new SubmitGeneration($generation))->withFakeQueueInteractions();
    $job->handle(app(PixelforgeClient::class), app(GenerationService::class));

    $job->assertNotReleased();
    expect($generation->fresh())
        ->status->toBe(GenerationStatus::Failed)
        ->error_code->toBe('content_policy_violation');
    expect($this->user->fresh()->balance_nanos)->toBe(10 * Money::NANOS_PER_DOLLAR);
});

it('gives up for free once Pixelforge has been busy for too long', function () {
    Http::fake([BASE.'/generations' => Http::response(Pixelforge::error('api_error', 'overloaded'), 503, ['Retry-After' => '2'])]);
    $generation = acceptedGeneration($this->user, ['provider_id' => null, 'status' => GenerationStatus::Pending]);
    $generation->forceFill(['created_at' => now()->subMinutes(SubmitGeneration::GIVE_UP_AFTER_MINUTES)])->save();

    $job = (new SubmitGeneration($generation))->withFakeQueueInteractions();
    $job->handle(app(PixelforgeClient::class), app(GenerationService::class));

    $job->assertNotReleased();
    expect($generation->fresh()->status)->toBe(GenerationStatus::Failed)
        ->and($this->user->fresh()->balance_nanos)->toBe(10 * Money::NANOS_PER_DOLLAR);
});

it('polls generations whose webhooks went missing', function () {
    Queue::fake();
    $stale = acceptedGeneration($this->user);
    $stale->forceFill(['updated_at' => now()->subMinutes(5)])->saveQuietly();
    acceptedGeneration($this->user, ['uuid' => (string) Str::uuid(), 'provider_id' => 'gen_FRESH']);

    $this->artisan('generations:sync-stale')->assertSuccessful();

    Queue::assertPushed(SyncGeneration::class, 1);
    Queue::assertPushed(SyncGeneration::class, fn ($job) => $job->generation->is($stale));
});

it('applies a polled result like a webhook', function () {
    Http::fake([BASE.'/generations/gen_TEST1' => Http::response(Pixelforge::generation('succeeded'))]);
    $generation = acceptedGeneration($this->user);

    (new SyncGeneration($generation))->handle(app(PixelforgeClient::class), app(GenerationService::class));

    expect($generation->fresh()->price_nanos)->toBe(EXAMPLE_PRICE);
});

it('never charges more than the held maximum', function () {
    $generation = acceptedGeneration($this->user, ['max_price_nanos' => 300_000_000]);
    $object = Pixelforge::generation('succeeded');
    $object['usage']['reasoning_tokens'] = 20_000; // above the documented range

    app(GenerationService::class)->applyProviderState($generation, $object);

    expect($generation->fresh()->price_nanos)->toBe(300_000_000)
        ->and($this->user->fresh()->balance_nanos)->toBe(10 * Money::NANOS_PER_DOLLAR - 300_000_000);
});

it('ignores a status it does not know instead of failing the webhook', function () {
    $generation = acceptedGeneration($this->user);

    postWebhook(Pixelforge::event('evt_9', Pixelforge::generation('archived')))->assertNoContent();

    expect($generation->fresh()->status)->toBe(GenerationStatus::Queued);
});

it('records nothing when applying an event fails, so the retry can succeed', function () {
    $generation = acceptedGeneration($this->user);
    $object = Pixelforge::generation('succeeded');
    unset($object['rates']);
    $event = Pixelforge::event('evt_8', $object);

    $this->withoutExceptionHandling();
    expect(fn () => postWebhook($event))->toThrow(ErrorException::class);

    expect(WebhookEvent::count())->toBe(0)
        ->and($generation->fresh()->status)->toBe(GenerationStatus::Queued)
        ->and(CreditEntry::where('type', CreditEntry::SETTLE)->count())->toBe(0);
});

it('releases credits held by a submission that never ran', function () {
    Queue::fake();
    $lost = acceptedGeneration($this->user, ['status' => GenerationStatus::Pending, 'provider_id' => null]);
    $lost->forceFill(['created_at' => now()->subMinutes(SubmitGeneration::GIVE_UP_AFTER_MINUTES + 6)])->saveQuietly();
    $recent = acceptedGeneration($this->user, [
        'uuid' => (string) Str::uuid(), 'status' => GenerationStatus::Pending, 'provider_id' => null,
    ]);

    $this->artisan('generations:sync-stale')->assertSuccessful();

    expect($lost->fresh()->status)->toBe(GenerationStatus::Failed)
        ->and($lost->fresh()->error_code)->toBe('submission_lost')
        ->and($recent->fresh()->status)->toBe(GenerationStatus::Pending)
        ->and($this->user->fresh()->balance_nanos)->toBe(10 * Money::NANOS_PER_DOLLAR - $recent->max_price_nanos);
});

it('queues one poll per generation even if the scheduler runs again', function () {
    $stale = acceptedGeneration($this->user);
    $stale->forceFill(['updated_at' => now()->subMinutes(5)])->saveQuietly();
    Queue::fake();

    $this->artisan('generations:sync-stale');
    $this->artisan('generations:sync-stale');

    Queue::assertPushed(SyncGeneration::class, 1);
});

it('adds bought credits to the balance', function () {
    $this->actingAs($this->user)->post('/credits', ['dollars' => 5])->assertSessionHasNoErrors();
    $this->actingAs($this->user)->post('/credits', ['dollars' => 7])->assertSessionHasErrors('dollars');

    expect($this->user->fresh()->balance_nanos)->toBe(15 * Money::NANOS_PER_DOLLAR);
});

it('shows the history with live status', function () {
    acceptedGeneration($this->user);

    $this->actingAs($this->user)->get('/generations')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Generations/Index')
            ->has('generations.data', 1)
            ->where('generations.data.0.status', 'queued')
            ->where('balance.exact', '9.500000000'));
});
