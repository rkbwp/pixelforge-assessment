# Pixelforge image generator (PromptEdit assessment)

A Laravel 13 + Vue 3 + Inertia app where signed-in users generate images through
[Pixelforge](https://pixelforge.promptedit.dev/docs), pay Pixelforge's cost plus 25%,
and see every generation's live status, estimated cost and actual cost.

## What it does

- **Generate**: prompt, size, quality and up to 4 reference image URLs. The price is shown
  before submitting: the likely cost and the most it can cost. The server works out both,
  so the number shown is the number billed.
- **Pricing**: Pixelforge's token cost (from the generation's own `usage` and `rates`) plus 25%.
  All money is stored as integer **nanodollars** (1 USD = 1,000,000,000), so every amount
  Pixelforge reports is exact. The 25% markup can leave a fraction of a nanodollar; it is
  rounded up. Failed generations cost nothing.
- **Balances**: users buy credits (fake checkout). Submitting holds the generation's maximum
  price; when it finishes, the real price is charged and the rest is returned. You can't
  submit what you can't afford, and two tabs can't spend the same credit.
- **History**: live status (sending, queued, processing, succeeded, failed) polled every
  3 seconds while anything is unfinished, the estimated and actual price, the image, and a
  plain explanation when something failed, with "Try again".
- **Webhooks**: signature checked (HMAC-SHA256, constant-time compare, 5-minute replay window),
  deduplicated by event id, and applied through a forward-only state machine, so duplicates
  and out-of-order events can't change the result or charge twice.
- **Robustness**: requests to Pixelforge run in a queued job with an `Idempotency-Key`,
  retrying rate limits, the concurrency limit and overloads with backoff (respecting
  `Retry-After`) for up to 10 minutes. A scheduled command polls any generation whose
  webhook is late.
- **Admin report** (`/admin/report`): charged, provider cost and profit per UTC day, per user,
  and per day and user, with each day checked against `GET /v1/usage`.

## Run it locally

```bash
composer install
npm install && npm run build
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate --seed   # demo@example.com / password, $10 credit
php artisan serve
php artisan queue:work      # sends generations to Pixelforge
php artisan schedule:work   # polls generations whose webhooks are late
```

Set in `.env`:

| Variable | What |
| --- | --- |
| `PIXELFORGE_API_KEY` | The API key for this environment |
| `PIXELFORGE_WEBHOOK_SECRET` | That key's signing secret (`whsec_...`) |
| `ADMIN_EMAILS` | Comma-separated emails that can open the admin report |

Set the key's webhook URL in the Pixelforge dashboard to `https://<your host>/webhooks/pixelforge`
(use a tunnel such as Expose or ngrok locally).

## Deploy (Laravel Forge)

1. Create a site from this repo. Deploy script: `composer install --no-dev`, `npm ci && npm run build`,
   `php artisan migrate --force`, `php artisan config:cache`.
2. Set the `.env` variables above, with a separate Pixelforge API key for production.
3. Add a queue worker (`database` connection) and turn on the scheduler.
4. In the Pixelforge dashboard, set the production key's webhook URL to
   `https://<your domain>/webhooks/pixelforge` and press "Send test event" to check it.

## Decisions and trade-offs

- **Hold the maximum, charge the actual.** The estimate can't be exact because reasoning tokens
  vary, so a generation holds its worst-case price and settles to the real one. The charge
  is also capped at that maximum, so the user never pays more than the price they saw.
- **Nanodollars, rounded once.** Provider cost is summed exactly and rounded once to 9 decimals;
  the markup is rounded up to the nanodollar. Display rounds to cents, storage never does.
- **Retries by time, not count.** Waiting for one of the 3 concurrent slots can take many short
  tries, so submissions retry for up to 10 minutes with backoff (never faster than `Retry-After`),
  then fail and return the held credit.
- **Webhooks handled inline.** Applying an event is a few writes in one transaction, well inside
  Pixelforge's 10-second limit, so it isn't queued. The event id is recorded in the same
  transaction, so a failed apply isn't marked as done.
- **Images aren't stored.** Pixelforge links expire after 24 hours; the history says so instead of
  showing a broken image. Copying images to our own storage would be the next step.

## Tests

```bash
php artisan test
```

The feature tests fake Pixelforge with `Http::fake()` and send signed webhooks: duplicates,
out-of-order events, events that arrive before the POST returns, bad and old signatures,
overloads, the concurrency limit, rejected prompts, polling, and the admin report's match
against `/v1/usage`. The unit tests check every price against the worked example in the
Pixelforge docs.

## Where things are

| File | Job |
| --- | --- |
| `app/Services/GenerationService.php` | Creating a generation, the state machine, settling money |
| `app/Billing/CreditLedger.php` | The only code that changes balances |
| `app/Billing/Markup.php` | Cost plus 25%, rounded up to the nanodollar |
| `app/Pixelforge/CostCalculator.php` | Estimates and exact costs from tokens and rates |
| `app/Pixelforge/PixelforgeClient.php` | HTTP calls and error mapping |
| `app/Pixelforge/WebhookSignature.php` | Signature check |
| `app/Http/Controllers/PixelforgeWebhookController.php` | Webhook endpoint |
| `app/Jobs/SubmitGeneration.php` | Sending to Pixelforge with retries |
| `app/Jobs/SyncGeneration.php`, `app/Console/Commands/SyncStaleGenerations.php` | Polling fallback |
| `app/Http/Controllers/Admin/ReportController.php` | Admin report |
| `resources/js/Pages/Generations/Index.vue` | Generate page and history |
