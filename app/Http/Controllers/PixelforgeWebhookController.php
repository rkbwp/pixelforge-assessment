<?php

namespace App\Http\Controllers;

use App\Models\WebhookEvent;
use App\Pixelforge\WebhookSignature;
use App\Services\GenerationService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class PixelforgeWebhookController
{
    public function __invoke(Request $request, WebhookSignature $signature, GenerationService $generations): Response
    {
        // Verify against the raw body, before any JSON decoding.
        $payload = $request->getContent();

        if (! $signature->isValid($payload, $request->header('Pixelforge-Signature'))) {
            return response('Invalid signature.', 400);
        }

        $event = json_decode($payload, true);

        if (! is_array($event) || ! isset($event['id'], $event['type'])) {
            return response('Malformed event.', 400);
        }

        if ($event['type'] === 'ping') {
            return response()->noContent();
        }

        $object = $event['data']['object'] ?? [];

        try {
            // Recording the event id and applying it happen in one transaction: either both
            // are saved or neither is (and Pixelforge retries), so an event can't be lost or doubled.
            DB::transaction(function () use ($event, $object, $generations) {
                $record = WebhookEvent::create([
                    'event_id' => $event['id'],
                    'type' => $event['type'],
                    'provider_generation_id' => $object['id'] ?? null,
                    'payload' => $event,
                ]);

                $generation = $generations->findForProviderObject($object);

                if ($generation !== null && isset($object['status'])) {
                    $generations->applyProviderState($generation, $object);
                    $record->update(['processed_at' => now()]);
                }
            });
        } catch (UniqueConstraintViolationException) {
            // Same event delivered again: it was already applied, so just acknowledge it.
        }

        return response()->noContent();
    }
}
