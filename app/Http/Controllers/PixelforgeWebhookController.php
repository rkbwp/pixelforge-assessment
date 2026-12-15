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
        // The signature covers the raw bytes, so check it before decoding.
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
            // Recording the event and applying it share a transaction: if applying fails,
            // the event isn't recorded and Pixelforge's retry gets a second chance.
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
            // Already processed.
        }

        return response()->noContent();
    }
}
