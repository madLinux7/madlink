<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Link;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PageSetupImportRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $page = $this->route('page');

        if ($this->boolean('import_picture') && ! ($this->user()?->can('writeMedia', $page) ?? false)) {
            return false;
        }

        if ($this->boolean('import_links') && ! ($this->user()?->can('writeLinks', $page) ?? false)) {
            return false;
        }

        return $this->user()?->can('writeProfile', $page) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'import_picture' => ['sometimes', 'boolean'],
            'import_name' => ['sometimes', 'boolean'],
            'import_description' => ['sometimes', 'boolean'],
            'import_seo_title' => ['sometimes', 'boolean'],
            'import_seo_description' => ['sometimes', 'boolean'],
            'import_social_links' => ['sometimes', 'boolean'],
            'import_links' => ['sometimes', 'boolean'],

            'profile' => [
                Rule::requiredIf(
                    fn () => (
                        $this->boolean('import_picture')
                        || $this->boolean('import_name')
                        || $this->boolean('import_description')
                        || $this->boolean('import_seo_title')
                        || $this->boolean('import_seo_description')
                        || $this->boolean('import_social_links')
                    ),
                ),
                'array',
            ],
            'profile.name' => ['nullable', 'string', 'max:255'],
            'profile.description' => ['nullable', 'string', 'max:1000'],
            'profile.seo_title' => ['nullable', 'string', 'max:255'],
            'profile.seo_description' => ['nullable', 'string', 'max:1000'],
            'profile.picture_url' => ['nullable', 'url:http,https', 'max:2048'],
            'profile.social_links' => ['nullable', 'array'],
            'profile.social_links.*.platform' => ['required', 'string'],
            'profile.social_links.*.url' => ['required', 'string', 'max:2048'],

            'links' => [
                Rule::requiredIf(fn () => $this->boolean('import_links')),
                'array',
            ],
            'links.*.title' => ['required', 'string', 'max:255'],
            'links.*.url' => ['required', 'string', 'max:2048', 'regex:'.Link::URL_PATTERN],
        ];
    }
}
