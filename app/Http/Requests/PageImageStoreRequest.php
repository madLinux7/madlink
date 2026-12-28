<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Media;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Override;

/** Takes one source. What a file may be is checked by its content when it is staged. */
class PageImageStoreRequest extends PageImageDestroyRequest
{
    #[Override]
    public function authorize(): bool
    {
        return parent::authorize()
            && (! $this->has('media_id') || $this->user()->can('readMedia', $this->route('page')));
    }

    #[Override]
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'file' => ['required_without_all:url,media_id', 'prohibits:url,media_id', 'file'],
            'url' => ['sometimes', 'prohibits:media_id', 'url:http,https', 'max:2048'],
            'media_id' => [
                'sometimes',
                'ulid',
                Rule::exists('media', 'id')->where('account_owner_id', $this->route('page')->owner_user_id),
            ],
        ];
    }

    public function source(): UploadedFile|Media|string
    {
        return match (true) {
            $this->filled('media_id') => Media::query()->findOrFail($this->validated('media_id')),
            $this->filled('url') => $this->validated('url'),
            default => $this->file('file'),
        };
    }
}
