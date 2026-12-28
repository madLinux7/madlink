<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\PageImageSlot;
use App\Models\Page;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Names a place of the page and the versions the client knows. */
class PageImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('placeImages', $this->route('page')) ?? false;
    }

    public function rules(): array
    {
        $slot = $this->route('slot');

        return [
            'revisions' => ['required', 'array:'.implode(',', Page::CONTENT_AREAS)],
            'revisions.*' => ['integer', 'min:0'],
            'revisions.'.$slot->area() => ['required', 'integer', 'min:0'],
            'link_id' => $slot === PageImageSlot::LinkThumbnail
                ? ['required', 'ulid', Rule::exists('links', 'id')->where('page_id', $this->route('page')->id)]
                : ['missing'],
        ];
    }

    /** @return array<string, int> */
    public function revisions(): array
    {
        return array_map(\intval(...), $this->validated('revisions'));
    }
}
