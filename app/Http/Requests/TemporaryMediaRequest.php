<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Rules\UnlessSvg;
use Illuminate\Foundation\Http\FormRequest;

class TemporaryMediaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('writeMedia', $this->route('page')) ?? false;
    }

    public function rules(): array
    {
        $kind = $this->route('kind');
        $types = $kind === 'background'
            ? 'mimetypes:image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm'
            : 'mimes:jpg,jpeg,png,webp';

        return [
            'source_key' => ['sometimes', 'required_without:file', 'ulid', 'prohibits:file'],
            'original_name' => ['sometimes', 'string', 'max:255'],
            'file' => [
                'required_without:source_key',
                'prohibits:source_key',
                'file',
                // The profile image takes only a square raster crop.
                $kind === 'profile-image' ? $types : UnlessSvg::rules($this->file('file'), [$types]),
            ],
        ];
    }
}
