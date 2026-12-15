<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Money columns are integer nanodollars (1 USD = 1,000,000,000).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Kept equal to the sum of credit_entries.
            $table->bigInteger('balance_nanos')->default(0);
        });

        Schema::create('generations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique(); // also the Idempotency-Key
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider_id')->nullable()->unique();

            $table->text('prompt');
            $table->string('size');
            $table->string('quality');
            $table->json('reference_images');

            $table->string('status')->index();

            // Quoted before submitting, markup included. The max is what we hold.
            $table->bigInteger('estimated_price_nanos');
            $table->bigInteger('max_price_nanos');

            $table->json('usage')->nullable();
            $table->json('rates')->nullable();
            $table->bigInteger('provider_cost_nanos')->nullable();
            $table->bigInteger('price_nanos')->nullable(); // charged to the user

            $table->text('image_url')->nullable();
            $table->timestamp('image_url_expires_at')->nullable();
            $table->string('error_code')->nullable();
            $table->text('error_message')->nullable();
            $table->string('notice')->nullable(); // shown while a submission is being retried

            $table->timestamp('provider_completed_at')->nullable()->index(); // decides the billing day
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('credit_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('generation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type'); // purchase | hold | settle
            $table->bigInteger('amount_nanos'); // signed
            $table->string('description');
            $table->timestamps();

            // One hold and one settle per generation, enforced by the database.
            $table->unique(['generation_id', 'type']);
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_id')->unique(); // dedupes redeliveries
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
