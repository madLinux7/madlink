<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasDesignConfigRules;
use App\Rules\AvailablePageSlug;
use App\Rules\SafeStylesheet;
use App\Rules\SocialLinkUrl;
use App\Rules\SupportLinkValue;
use App\Theming\ThemeRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PageUpdateRequest extends FormRequest
{
    use HasDesignConfigRules;

    public function authorize(): bool
    {
        $user = $this->user();
        $page = $this->route('page');

        if ($user === null || $page === null || ! $user->can('view', $page)) {
            return false;
        }

        if ($this->has('slug') && ! $user->can('changeSlug', $page)) {
            return false;
        }

        if (
            $this->hasAny(['title', 'bio', 'social_links', 'seo_title', 'seo_description', 'is_published'])
            && ! $user->can('writeProfile', $page)
        ) {
            return false;
        }

        if ($this->has('support_links') && ! $user->can('writeSupport', $page)) {
            return false;
        }

        if ($this->has('forward_utms') && ! $user->can('writeLinks', $page)) {
            return false;
        }

        return ! $this->hasAny(['theme', 'theme_config', 'custom_css']) || $user->can('writeDesign', $page);
    }

    public function rules(): array
    {
        $page = $this->route('page');

        return [
            'owner_user_id' => ['missing'],
            'account_owner_id' => ['missing'],

            'slug' => [
                'sometimes',
                'string',
                'max:255',
                'alpha_dash:ascii',
                new AvailablePageSlug($page?->slug),
                Rule::unique('pages', 'slug')->ignore($page?->id),
            ],
            'title' => ['sometimes', 'string', 'max:255'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'theme' => ['sometimes', 'string', Rule::in(app(ThemeRegistry::class)->validSlugs())],
            ...$this->designConfigRules('theme_config'),
            'custom_css' => ['sometimes', 'nullable', 'string', 'max:10000', new SafeStylesheet],
            'social_links' => ['sometimes', 'nullable', 'array'],
            'social_links.*' => ['array:platform,url'],
            'social_links.*.platform' => ['required_with:social_links', 'string', Rule::in(SocialLinkUrl::PLATFORMS)],
            'social_links.*.url' => ['required_with:social_links', 'string', 'max:2048', new SocialLinkUrl],
            'support_links' => ['sometimes', 'nullable', 'array'],
            'support_links.*' => ['array:platform,url'],
            'support_links.*.platform' => [
                'required_with:support_links',
                'string',
                Rule::in(SupportLinkValue::PLATFORMS),
            ],
            'support_links.*.url' => ['required_with:support_links', 'string', 'max:2048', new SupportLinkValue],
            'seo_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'seo_description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'is_published' => ['sometimes', 'boolean'],
            'forward_utms' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $this->validateDesignConfigDependencies($validator, 'theme_config');
            },
        ];
    }
}
