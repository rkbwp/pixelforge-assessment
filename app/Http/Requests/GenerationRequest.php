<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The same rules as Pixelforge's, so a bad request is caught here instead of failing later. */
class GenerationRequest extends FormRequest
{
    public const SIZES = ['1024x1024', '1536x1024', '1024x1536'];

    public const QUALITIES = ['low', 'medium', 'high'];

    public function rules(): array
    {
        return [
            'prompt' => ['required', 'string', 'max:4000'],
            'size' => ['required', 'in:'.implode(',', self::SIZES)],
            'quality' => ['required', 'in:'.implode(',', self::QUALITIES)],
            'reference_images' => ['nullable', 'array', 'max:4'],
            'reference_images.*' => ['required', 'url:http,https', 'max:2000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        // Empty URL boxes in the form are not reference images.
        $this->merge([
            'reference_images' => array_values(array_filter(
                (array) $this->input('reference_images', []),
                fn ($url) => is_string($url) && trim($url) !== ''
            )),
        ]);
    }

    public function messages(): array
    {
        return ['reference_images.*.url' => 'Each reference image must be an http(s) URL.'];
    }
}
