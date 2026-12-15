<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * All money columns are integers in nanodollars (1 USD = 1,000,000,000).
 * Pixelforge prices to the nanodollar, so integers keep every amount exact.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Cached balance. The credit_entries ledger is the record; this column
            // is updated in the same transaction as every ledger row.
            $table->bigInteger('balance_nanos')->default(0);
        });

        Schema::create('generations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique(); // our Idempotency-Key and metadata.generation_id
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider_id')->nullable()->unique(); // gen_...

            $table->text('prompt');
            $table->string('size');
            $table->string('quality');
            $table->json('reference_images');

            // pending (ours, not yet accepted) -> queued -> processing -> succeeded | failed
            $table->string('status')->index();

            // Prices shown to the user before submitting (already include the markup).
            $table->bigInteger('estimated_price_nanos');
            $table->bigInteger('max_price_nanos'); // the amount held while it runs

            // Recorded once, when the generation succeeds.
            $table->json('usage')->nullable();
            $table->json('rates')->nullable();
            $table->bigInteger('provider_cost_nanos')->nullable(); // what Pixelforge charges us
            $table->bigInteger('price_nanos')->nullable();         // what we charge the user

            $table->text('image_url')->nullable();
            $table->timestamp('image_url_expires_at')->nullable();
            $table->string('error_code')->nullable();
            $table->text('error_message')->nullable();
            $table->string('notice')->nullable(); // e.g. "Pixelforge is busy, retrying"

            $table->timestamp('provider_completed_at')->nullable()->index(); // Pixelforge bills on this UTC day
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('credit_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('generation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type'); // purchase | hold | settle
            $table->bigInteger('amount_nanos'); // signed: + adds credit, - takes it
            $table->string('description');
            $table->timestamps();

            // A generation gets exactly one hold and one settle, ever.
            $table->unique(['generation_id', 'type']);
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_id')->unique(); // evt_..., dedupes repeat deliveries
            $table->string('type');
            $table->string('provider_generation_id')->nullable()->index();
            $table->json('payload');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('credit_entries');
        Schema::dropIfExists('generations');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('balance_nanos'));
    }
};
