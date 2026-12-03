<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesLinkSchedule;
use App\Models\Link;
use App\Rules\SafeCssDeclarations;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class LinkUpdateRequest extends FormRequest
{
    use ValidatesLinkSchedule;

    public function authorize(): bool
    {
        return $this->user()?->can('writeLinks', $this->route('page')) ?? false;
    }

    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'string', 'max:255'],
            'url' => ['sometimes', 'string', 'max:2048', 'regex:'.Link::URL_PATTERN],
            'favicon_position' => ['sometimes', 'string', Rule::in(['top-left', 'top-right', 'none'])],
            'title_position' => ['sometimes', 'string', Rule::in(['center', 'top', 'bottom'])],
            'hide_title' => ['sometimes', 'boolean'],
            'thumbnail_position' => ['sometimes', 'nullable', 'string', Rule::in(['left', 'right', 'none'])],
            'thumbnail_type' => ['sometimes', 'nullable', 'string', Rule::in(['rect', 'round', 'rounded'])],
            'is_top' => ['sometimes', 'boolean'],
            'custom_css' => ['sometimes', 'nullable', 'string', 'max:10000', new SafeCssDeclarations],
            'design_presets' => ['sometimes', 'nullable', 'array'],
            'is_visible' => ['sometimes', 'boolean'],
            'schedule_start' => ['sometimes', 'nullable', 'date'],
            'schedule_end' => ['sometimes', 'nullable', 'date'],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $link = $this->route('link');
            if ($link?->page_id === $this->route('page')?->id) {
                $this->validateLinkSchedule($validator, $this->all(), $link);
            }
        }];
    }
}
