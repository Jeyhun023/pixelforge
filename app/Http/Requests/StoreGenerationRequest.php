<?php

namespace App\Http\Requests;

use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGenerationRequest extends FormRequest
{
    public const int MAX_PROMPT_CHARACTERS = 4000;

    public const int MAX_REFERENCE_IMAGES = 4;

    /**
     * Drop empty reference-image inputs before validating.
     */
    protected function prepareForValidation(): void
    {
        $urls = $this->input('reference_images', []);

        $this->merge([
            'reference_images' => is_array($urls) ? array_values(array_filter($urls, 'filled')) : $urls,
        ]);
    }

    /**
     * Mirrors Pixelforge's own validation, so users see problems before we submit.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'prompt' => ['required', 'string', 'max:'.self::MAX_PROMPT_CHARACTERS],
            'size' => ['required', Rule::enum(ImageSize::class)],
            'quality' => ['required', Rule::enum(ImageQuality::class)],
            'reference_images' => ['array', 'max:'.self::MAX_REFERENCE_IMAGES],
            'reference_images.*' => ['string', 'url:http,https', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reference_images.*.url' => 'Each reference image must be an http(s) URL.',
            'reference_images.max' => 'You can add at most '.self::MAX_REFERENCE_IMAGES.' reference images.',
        ];
    }

    public function prompt(): string
    {
        return $this->string('prompt')->toString();
    }

    public function size(): ImageSize
    {
        return $this->enum('size', ImageSize::class);
    }

    public function quality(): ImageQuality
    {
        return $this->enum('quality', ImageQuality::class);
    }

    /**
     * @return list<string>
     */
    public function referenceImages(): array
    {
        return array_values($this->input('reference_images', []));
    }
}
