<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Rules\UnlessSvg;
use Illuminate\Foundation\Http\FormRequest;

class ThumbnailUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('writeMedia', $this->route('page')) ?? false;
    }

    public function rules(): array
    {
        return [
            'source_key' => ['sometimes', 'required_without:thumbnail', 'ulid', 'prohibits:thumbnail'],
            'thumbnail' => [
                'required_without:source_key',
                'prohibits:source_key',
                'file',
                UnlessSvg::rules($this->file('thumbnail'), ['image', 'mimes:jpg,jpeg,png,webp']),
            ],
        ];
    }
}
