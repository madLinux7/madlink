<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasDesignConfigRules;
use App\Http\Requests\Concerns\ValidatesLinkSchedule;
use App\Models\Legal;
use App\Models\Link;
use App\Models\PageContentSaveOperation;
use App\Models\TemporaryAsset;
use App\Rules\SafeCssDeclarations;
use App\Rules\SafeStylesheet;
use App\Rules\SocialLinkUrl;
use App\Rules\SupportLinkValue;
use App\Services\FaviconService;
use App\Theming\DesignConfigDefaults;
use App\Theming\ThemeRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Override;

class PageContentSaveRequest extends FormRequest
{
    use HasDesignConfigRules;
    use ValidatesLinkSchedule;

    public function authorize(): bool
    {
        $user = $this->user();
        $page = $this->route('page');

        if ($user === null || $page === null || ! $user->can('view', $page)) {
            return false;
        }

        $abilities = [
            'profile' => 'writeProfile',
            'design' => 'writeDesign',
            'support' => 'writeSupport',
            'links' => 'writeLinks',
            'legal' => 'assignLegal',
        ];
        $input = $this->all();
        $canWriteMedia = $user->can('writeMedia', $page);

        foreach ($abilities as $domain => $ability) {
            if (! (\array_key_exists($domain, $input) && ! $user->can($ability, $page))) {
                continue;
            }

            if (! $this->mediaOnlyDomain($domain, $input[$domain]) || ! $canWriteMedia) {
                return false;
            }
        }

        return $canWriteMedia || ! $this->changesMediaSlot($input);
    }

    /**
     * Every media key, including null, assigns, replaces or detaches a slot. Detaching the share image stays
     * possible for profile writers without media write, because the SEO switches detach it as part of profile text.
     *
     * @param  array<array-key, mixed>  $input
     */
    private function changesMediaSlot(array $input): bool
    {
        $profile = \is_array($input['profile'] ?? null) ? $input['profile'] : [];
        $design = \is_array($input['design'] ?? null) ? $input['design'] : [];
        $items = \is_array($input['links']['items'] ?? null) ? $input['links']['items'] : [];

        return
            \array_key_exists('image_asset_key', $profile)
            || ($profile['og_image_asset_key'] ?? null) !== null
            || \array_key_exists('background_asset_key', $design)
            || array_any(
                $items,
                fn (mixed $item): bool => \is_array($item) && \array_key_exists('thumbnail_asset_key', $item),
            );
    }

    private function mediaOnlyDomain(string $domain, mixed $input): bool
    {
        if (! \is_array($input) || $input === []) {
            return false;
        }
        if ($domain === 'profile' || $domain === 'design') {
            $field = $domain === 'profile' ? 'image_asset_key' : 'background_asset_key';

            return array_keys($input) === [$field];
        }
        if (
            $domain !== 'links'
            || array_keys($input) !== ['items']
            || ! \is_array($input['items'])
            || $input['items'] === []
        ) {
            return false;
        }
        foreach ($input['items'] as $item) {
            if (
                ! \is_array($item)
                || ! isset($item['id'])
                || ! \array_key_exists('thumbnail_asset_key', $item)
                || array_diff(array_keys($item), ['id', 'thumbnail_asset_key']) !== []
            ) {
                return false;
            }
        }

        return true;
    }

    public function rules(): array
    {
        $page = $this->route('page');
        $themeSlugs = app(ThemeRegistry::class)->validSlugs();

        return [
            'owner_user_id' => ['missing'],
            'account_owner_id' => ['missing'],

            'revisions' => ['required', 'array:profile,design,support,links,legal'],
            'revisions.profile' => ['required_with:profile', 'integer', 'min:0'],
            'revisions.design' => ['required_with:design', 'integer', 'min:0'],
            'revisions.support' => ['required_with:support', 'integer', 'min:0'],
            'revisions.links' => ['required_with:links', 'integer', 'min:0'],
            'revisions.legal' => ['required_with:legal', 'integer', 'min:0'],
            'force' => ['sometimes', 'boolean'],

            'profile' => [
                'sometimes',
                'array:title,bio,social_links,seo_title,seo_description,is_published,image_asset_key,og_image_asset_key',
            ],
            'profile.title' => ['sometimes', 'string', 'max:255'],
            'profile.bio' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'profile.social_links' => ['sometimes', 'array'],
            'profile.social_links.*' => ['array:platform,url'],
            'profile.social_links.*.platform' => ['required', 'string', Rule::in(SocialLinkUrl::PLATFORMS)],
            'profile.social_links.*.url' => ['required', 'string', 'max:2048', new SocialLinkUrl],
            'profile.seo_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'profile.seo_description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'profile.is_published' => ['sometimes', 'boolean'],
            'profile.image_asset_key' => ['sometimes', 'nullable', 'ulid'],
            'profile.og_image_asset_key' => ['sometimes', 'nullable', 'ulid'],

            'design' => ['sometimes', 'array:theme,reset_to_theme_defaults,theme_config,custom_css,background_asset_key'],
            'design.theme' => ['sometimes', 'string', Rule::in($themeSlugs)],
            'design.reset_to_theme_defaults' => ['sometimes', 'boolean'],
            ...$this->designConfigRules('design.theme_config'),
            'design.custom_css' => ['sometimes', 'nullable', 'string', 'max:10000', new SafeStylesheet],
            'design.background_asset_key' => ['sometimes', 'nullable', 'ulid'],

            'support' => ['sometimes', 'array:support_links'],
            'support.support_links' => ['sometimes', 'array'],
            'support.support_links.*' => ['array:platform,url'],
            'support.support_links.*.platform' => ['required', 'string', Rule::in(SupportLinkValue::PLATFORMS)],
            'support.support_links.*.url' => ['required', 'string', 'max:2048', new SupportLinkValue],

            'links' => ['sometimes', 'array:forward_utms,fetch_favicons,items'],
            'links.forward_utms' => ['sometimes', 'boolean'],
            'links.fetch_favicons' => ['sometimes', 'boolean'],
            'links.items' => ['sometimes', 'array'],
            'links.items.*' => [
                'array:id,client_key,title,url,thumbnail_asset_key,thumbnail_position,thumbnail_type,favicon_key,favicon_position,title_position,hide_title,is_top,custom_css,design_presets,is_visible,schedule_start,schedule_end',
            ],
            'links.items.*.id' => [
                'nullable',
                'ulid',
                'distinct',
                Rule::exists('links', 'id')->where('page_id', $page?->id),
            ],
            'links.items.*.client_key' => [
                'required_without:links.items.*.id',
                'nullable',
                'string',
                'max:100',
                'distinct',
                Rule::notIn(['__preview_link__']),
            ],
            'links.items.*.title' => [
                $this->user()?->can('writeLinks', $page) ? 'required' : 'sometimes',
                'string',
                'max:255',
            ],
            'links.items.*.url' => [
                $this->user()?->can('writeLinks', $page) ? 'required' : 'sometimes',
                'string',
                'max:2048',
                'regex:'.Link::URL_PATTERN,
            ],
            'links.items.*.thumbnail_asset_key' => ['sometimes', 'nullable', 'ulid'],
            'links.items.*.favicon_key' => ['sometimes', 'nullable', 'string', 'size:64', 'regex:/^[a-f0-9]{64}$/'],
            'links.items.*.favicon_position' => ['sometimes', 'string', Rule::in(Link::FAVICON_POSITIONS)],
            'links.items.*.title_position' => ['sometimes', 'string', Rule::in(Link::TITLE_POSITIONS)],
            'links.items.*.hide_title' => ['sometimes', 'boolean'],
            'links.items.*.thumbnail_position' => [
                'sometimes',
                'nullable',
                'string',
                Rule::in(Link::THUMBNAIL_POSITIONS),
            ],
            'links.items.*.thumbnail_type' => [
                'sometimes',
                'nullable',
                'string',
                Rule::in(Link::THUMBNAIL_TYPES),
            ],
            'links.items.*.is_top' => ['sometimes', 'boolean'],
            'links.items.*.custom_css' => ['sometimes', 'nullable', 'string', 'max:2000', new SafeCssDeclarations],
            'links.items.*.design_presets' => ['sometimes', 'nullable', 'array'],
            'links.items.*.is_visible' => ['sometimes', 'boolean'],
            'links.items.*.schedule_start' => ['sometimes', 'nullable', 'date'],
            'links.items.*.schedule_end' => ['sometimes', 'nullable', 'date'],

            'legal' => ['sometimes', 'array:ids'],
            'legal.ids' => ['sometimes', 'array'],
            'legal.ids.*' => ['ulid', 'distinct', Rule::exists('legals', 'id')],
        ];
    }

    /** @return array<string, string> */
    #[Override]
    public function messages(): array
    {
        return [
            'design.theme.in' => __('messages.theme_unavailable', [], $this->getPreferredLanguage(['en', 'de'])),
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $this->validateDesignConfigDependencies($validator, 'design.theme_config', $this->designConfigAfterReset());

                $allowed = ['revisions', 'force', 'profile', 'design', 'support', 'links', 'legal'];
                foreach (array_diff(array_keys($this->all()), $allowed) as $key) {
                    $validator->errors()->add($key, "The {$key} field is not allowed.");
                }

                foreach (['support' => 'support_links', 'links' => 'items', 'legal' => 'ids'] as $domain => $field) {
                    $domainInput = $this->input($domain);
                    if (\is_array($domainInput) && ! \array_key_exists($field, $domainInput)) {
                        $validator->errors()->add("{$domain}.{$field}", "The {$domain}.{$field} field is required.");
                    }
                }

                $this->validateTemporaryAsset($validator, 'profile.image_asset_key', 'profile-image');
                $this->validateTemporaryAsset($validator, 'profile.og_image_asset_key', 'og-image');
                $this->validateTemporaryAsset($validator, 'design.background_asset_key', 'background');
                $persistedLinks = $this->has('links')
                    ? $this->route('page')->links()->get(['id', 'schedule_start', 'schedule_end'])->keyBy('id')
                    : collect();
                foreach ((array) $this->input('links.items', []) as $index => $item) {
                    if (! \is_array($item)) {
                        continue;
                    }
                    $persisted = \is_string($item['id'] ?? null) ? $persistedLinks->get($item['id']) : null;
                    $this->validateLinkSchedule($validator, $item, $persisted, "links.items.{$index}.");
                    $this->validateTemporaryAsset(
                        $validator,
                        "links.items.{$index}.thumbnail_asset_key",
                        'link-thumbnail',
                    );
                    $faviconKey = $item['favicon_key'] ?? null;
                    if (\is_string($faviconKey) && ! $this->faviconIsAvailable($faviconKey, $item['url'] ?? null)) {
                        $validator->errors()->add(
                            "links.items.{$index}.favicon_key",
                            'The staged favicon is unavailable.',
                        );
                    }
                }

                $legalIds = $this->input('legal.ids', []);
                if (! \is_array($legalIds) || $validator->errors()->has('legal.ids')) {
                    return;
                }

                $hasDuplicateType = Legal::query()
                    ->whereIn('id', $legalIds)
                    ->get(['id', 'type'])
                    ->groupBy(fn (Legal $legal): string => $legal->type->value)
                    ->contains(fn ($group): bool => $group->count() > 1);

                if ($hasDuplicateType) {
                    $validator->errors()->add('legal.ids', 'Only one legal configuration per type may be assigned.');
                }
            },
        ];
    }

    /** @return array<string, mixed>|null the config the draft is applied to, or null for the saved one */
    private function designConfigAfterReset(): ?array
    {
        $page = $this->route('page');
        $slug = $this->input('design.theme') ?? $page->theme;
        $theme = $this->boolean('design.reset_to_theme_defaults') && \is_string($slug)
            ? app(ThemeRegistry::class)->get($slug)
            : null;

        return $theme === null
            ? null
            : DesignConfigDefaults::merge($page->theme_config ?? [], DesignConfigDefaults::standard($theme));
    }

    private function validateTemporaryAsset(Validator $validator, string $field, string $kind): void
    {
        $key = $this->input($field);
        if (! \is_string($key) || $validator->errors()->has($field)) {
            return;
        }

        $asset = TemporaryAsset::query()
            ->where('page_id', $this->route('page')?->id)
            ->where('user_id', $this->user()?->id)
            ->where('kind', $kind)
            ->where('key', $key)
            ->where('account_owner_id', $this->route('page')?->owner_user_id)
            ->where('expires_at', '>', now())
            ->first();
        $operation = PageContentSaveOperation::query()->find($this->header('Idempotency-Key'));
        if (
            $operation !== null
            && $operation->page_id === $this->route('page')?->id
            && $operation->user_id === $this->user()?->id
        ) {
            return;
        }
        if ($asset === null || ! Storage::disk($asset->disk)->exists($asset->path)) {
            $validator->errors()->add($field, 'The staged media asset is unavailable.');
        }
    }

    private function faviconIsAvailable(string $key, mixed $url): bool
    {
        if (! \is_string($url)) {
            return false;
        }

        $host = FaviconService::hostFor($url);
        if ($host === null || ! hash_equals(hash('sha256', $host), $key)) {
            return false;
        }

        return
            Storage::disk('public')->exists("uploads/favicons/{$host}.ico")
            || TemporaryAsset::query()->where('kind', 'favicon')->where('key', $key)->exists();
    }
}
