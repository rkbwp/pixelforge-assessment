<?php

namespace App\Http\Controllers;

use App\Billing\InsufficientCredits;
use App\Http\Requests\GenerationRequest;
use App\Http\Resources\GenerationResource;
use App\Pixelforge\PixelforgeException;
use App\Services\GenerationService;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class GenerationController
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Generations/Index', [
            'generations' => GenerationResource::collection(
                $user->generations()->latest('id')->limit(50)->get()
            ),
            'balance' => ['label' => Money::format($user->balance_nanos), 'exact' => Money::nanosToDollars($user->balance_nanos)],
            'sizes' => GenerationRequest::SIZES,
            'qualities' => GenerationRequest::QUALITIES,
            'creditPacks' => CreditController::PACKS,
        ]);
    }

    /** The price shown before submitting. Computed on the server so the UI and billing never disagree. */
    public function estimate(Request $request, GenerationService $generations): JsonResponse
    {
        $data = $request->validate([
            'prompt' => ['nullable', 'string', 'max:4000'],
            'size' => ['required', 'in:'.implode(',', GenerationRequest::SIZES)],
            'quality' => ['required', 'in:'.implode(',', GenerationRequest::QUALITIES)],
            'reference_images' => ['nullable', 'integer', 'min:0', 'max:4'],
        ]);

        try {
            $quote = $generations->quote(
                (string) ($data['prompt'] ?? ''), $data['size'], $data['quality'], (int) ($data['reference_images'] ?? 0)
            );
        } catch (PixelforgeException) {
            return response()->json(['message' => 'Prices are unavailable right now.'], 503);
        }

        return response()->json([
            'estimate' => ['label' => Money::format($quote['estimate']), 'exact' => Money::nanosToDollars($quote['estimate'])],
            'max' => ['label' => Money::format($quote['max']), 'exact' => Money::nanosToDollars($quote['max'])],
            'affordable' => $request->user()->balance_nanos >= $quote['max'],
        ]);
    }

    public function store(GenerationRequest $request, GenerationService $generations): RedirectResponse
    {
        try {
            $generations->create($request->user(), $request->validated());
        } catch (InsufficientCredits) {
            throw ValidationException::withMessages([
                'balance' => 'You don\'t have enough credits for this image. Buy credits to continue.',
            ]);
        } catch (PixelforgeException) {
            throw ValidationException::withMessages([
                'prompt' => 'Pixelforge prices couldn\'t be loaded, so nothing was sent. Please try again.',
            ]);
        }

        return back()->with('status', 'Image requested. It will appear below when it\'s ready.');
    }
}
