<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TemporaryMediaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('writeMedia', $this->route('page')) ?? false;
    }

    public function rules(): array
    {
        $kind = $this->route('kind');

        return [
            'source_key' => ['sometimes', 'required_without:file', 'ulid', 'prohibits:file'],
            'original_name' => ['sometimes', 'string', 'max:255'],
            'file' => [
                'required_without:source_key',
                'prohibits:source_key',
                'file',
                Rule::when(
                    $kind === 'background',
                    ['mimetypes:image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm'],
                    ['mimes:jpg,jpeg,png,webp'],
                ),
            ],
        ];
    }
}
