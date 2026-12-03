<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\ScrapePlatform;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class ScrapeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('writeLinks', $this->route('page')) ?? false;
    }

    public function rules(): array
    {
        return [
            'url' => [
                'required',
                'string',
                'max:2048',
                function (string $attribute, mixed $value, Closure $fail) {
                    if (! is_string($value) || ! ScrapePlatform::fromUrl($value)) {
                        $platforms = collect(ScrapePlatform::cases())
                            ->map(fn (ScrapePlatform $p) => $p->displayName())
                            ->join(', ', ' and ');

                        $fail("The URL must belong to a supported platform. Supported platforms are: {$platforms}.");
                    }
                },
            ],
            'scrape_thumbnails' => ['sometimes', 'boolean'],
        ];
    }
}
