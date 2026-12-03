<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ImageUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('writeMedia', $this->route('page')) ?? false;
    }

    public function rules(): array
    {
        return [
            'source_key' => ['sometimes', 'required_without:image', 'ulid', 'prohibits:image'],
            'image' => [
                'required_without:source_key',
                'prohibits:source_key',
                'image',
                'mimes:jpg,jpeg,png,webp',
            ],
        ];
    }
}
