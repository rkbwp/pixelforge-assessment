<?php

namespace App\Providers;

use App\Billing\Markup;
use App\Models\User;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\WebhookSignature;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PixelforgeClient::class, fn () => new PixelforgeClient(
            config('services.pixelforge.base_url'),
            config('services.pixelforge.api_key'),
        ));

        $this->app->singleton(WebhookSignature::class, fn () => new WebhookSignature(
            config('services.pixelforge.webhook_secret'),
            config('services.pixelforge.webhook_tolerance'),
        ));

        $this->app->singleton(Markup::class, fn () => new Markup(
            config('services.pixelforge.markup_percent'),
        ));
    }

    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        Gate::define('view-admin-report', fn (User $user) => $user->isAdmin());
    }
}
