<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Rules\UnlessSvg;
use Illuminate\Foundation\Http\FormRequest;

class BackgroundUploadRequest extends FormRequest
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
                'file',
                UnlessSvg::rules($this->file('image'), [
                    'mimetypes:image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm',
                ]),
            ],
        ];
    }
}
