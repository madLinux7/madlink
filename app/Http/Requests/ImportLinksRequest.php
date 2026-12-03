<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Link;
use Illuminate\Foundation\Http\FormRequest;

class ImportLinksRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (
            ($this->user()?->can('writeLinks', $this->route('page')) ?? false)
            && (
                ! $this->boolean('import_thumbnails')
                || ($this->user()?->can('writeMedia', $this->route('page')) ?? false)
            )
        );
    }

    public function rules(): array
    {
        return [
            'links' => ['required', 'array', 'min:1'],
            'links.*.title' => ['required', 'string', 'max:255'],
            'links.*.url' => ['required', 'string', 'max:2048', 'regex:'.Link::URL_PATTERN],
            'links.*.thumbnail_url' => ['nullable', 'url:http,https', 'max:2048'],
            'import_thumbnails' => ['sometimes', 'boolean'],
        ];
    }
}
