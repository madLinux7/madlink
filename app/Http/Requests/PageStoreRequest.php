<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Page;
use App\Rules\AvailablePageSlug;
use App\Theming\ThemeRegistry;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PageStoreRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('create', Page::class) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'owner_user_id' => ['missing'],
            'account_owner_id' => ['missing'],

            'slug' => ['required', 'string', 'max:255', 'unique:pages,slug', 'regex:/^[a-z0-9\-]+$/i', new AvailablePageSlug],
            'title' => ['sometimes', 'string', 'max:255'],
            'theme' => ['sometimes', 'string', Rule::in(app(ThemeRegistry::class)->validSlugs())],
        ];
    }
}
