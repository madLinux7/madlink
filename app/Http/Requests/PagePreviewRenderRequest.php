<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasDesignConfigRules;
use App\Http\Requests\Concerns\ValidatesLinkSchedule;
use App\Models\Legal;
use App\Models\Link;
use App\Models\TemporaryAsset;
use App\Rules\SafeCssDeclarations;
use App\Rules\SafeStylesheet;
use App\Rules\SocialLinkUrl;
use App\Rules\SupportLinkValue;
use App\Services\FaviconService;
use App\Theming\ThemeRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PagePreviewRenderRequest extends FormRequest
{
    use HasDesignConfigRules;
    use ValidatesLinkSchedule;

    public function authorize(): bool
    {
        $user = $this->user();
        $page = $this->route('page');

        if ($user === null || $page === null || ! $user->can('preview', $page)) {
            return false;
        }

        $pageInput = $this->input('page', []);
        $pageFields = \is_array($pageInput) ? array_keys($pageInput) : [];
        $abilities = [
            'writeProfile' => ['title', 'bio', 'social_links', 'seo_title', 'seo_description', 'is_published'],
            'writeDesign' => ['theme', 'theme_config', 'custom_css'],
            'writeSupport' => ['support_links'],
            'writeLinks' => ['forward_utms'],
        ];

        foreach ($abilities as $ability => $fields) {
            if (array_intersect($pageFields, $fields) !== [] && ! $user->can($ability, $page)) {
                return false;
            }
        }

        $input = $this->all();
        $canWriteMedia = $user->can('writeMedia', $page);
        if (! $canWriteMedia && $this->changesMediaSlot($input)) {
            return false;
        }
        if (\array_key_exists('link_delta', $input) && ! $user->can('writeLinks', $page)) {
            $delta = $input['link_delta'];
            if (
                ! $canWriteMedia
                || ! \is_array($delta)
                || array_diff(array_keys($delta), ['base_revision', 'patches']) !== []
                || ! \is_array($delta['patches'] ?? null)
            ) {
                return false;
            }
            foreach ($delta['patches'] as $patch) {
                if (
                    ! \is_array($patch)
                    || ! isset($patch['id'])
                    || ! \array_key_exists('thumbnail_asset_key', $patch)
                    || array_diff(array_keys($patch), ['id', 'thumbnail_asset_key']) !== []
                ) {
                    return false;
                }
            }
        }

        return ! \array_key_exists('legal_ids', $input) || $user->can('assignLegal', $page);
    }

    /**
     * Every media key, including null, assigns, replaces or detaches a slot in the previewed draft.
     *
     * @param  array<array-key, mixed>  $input
     */
    private function changesMediaSlot(array $input): bool
    {
        $page = \is_array($input['page'] ?? null) ? $input['page'] : [];
        $delta = \is_array($input['link_delta'] ?? null) ? $input['link_delta'] : [];
        $links = [
            ...array_values(\is_array($delta['patches'] ?? null) ? $delta['patches'] : []),
            ...array_values(\is_array($delta['creates'] ?? null) ? $delta['creates'] : []),
        ];

        return
            \array_key_exists('image_asset_key', $page)
            || \array_key_exists('background_asset_key', $page)
            || array_any(
                $links,
                fn (mixed $link): bool => \is_array($link) && \array_key_exists('thumbnail_asset_key', $link),
            );
    }

    public function rules(): array
    {
        $page = $this->route('page');
        $themeSlugs = array_keys(app(ThemeRegistry::class)->withFaulty());

        return [
            'revision' => ['required', 'integer', 'min:0'],
            'page' => [
                'sometimes',
                'array:title,bio,social_links,seo_title,seo_description,is_published,image_asset_key,theme,theme_config,custom_css,background_asset_key,support_links,forward_utms',
            ],
            'page.title' => ['sometimes', 'string', 'max:255'],
            'page.bio' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'page.social_links' => ['sometimes', 'array'],
            'page.social_links.*' => ['array:platform,url'],
            'page.social_links.*.platform' => ['required', 'string', Rule::in(SocialLinkUrl::PLATFORMS)],
            'page.social_links.*.url' => ['required', 'string', 'max:2048', new SocialLinkUrl],
            'page.seo_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'page.seo_description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'page.is_published' => ['sometimes', 'boolean'],
            'page.image_asset_key' => ['sometimes', 'nullable', 'ulid'],
            'page.theme' => ['sometimes', 'string', Rule::in($themeSlugs)],
            ...$this->designConfigRules('page.theme_config'),
            'page.custom_css' => ['sometimes', 'nullable', 'string', 'max:10000', new SafeStylesheet],
            'page.background_asset_key' => ['sometimes', 'nullable', 'ulid'],
            'page.support_links' => ['sometimes', 'array'],
            'page.support_links.*' => ['array:platform,url'],
            'page.support_links.*.platform' => ['required', 'string', Rule::in(SupportLinkValue::PLATFORMS)],
            'page.support_links.*.url' => ['required', 'string', 'max:2048', new SupportLinkValue],
            'page.forward_utms' => ['sometimes', 'boolean'],
            'link_delta' => ['sometimes', 'array:base_revision,patches,creates,deletes,order'],
            'link_delta.base_revision' => [
                Rule::requiredIf(fn (): bool => $this->has('link_delta')),
                'integer',
                'min:0',
            ],
            'link_delta.patches' => ['sometimes', 'array'],
            'link_delta.patches.*' => [
                'array:id,title,url,thumbnail_asset_key,thumbnail_position,thumbnail_type,favicon_key,favicon_position,title_position,hide_title,is_top,custom_css,design_presets,is_visible,schedule_start,schedule_end',
            ],
            'link_delta.patches.*.id' => [
                'required',
                'ulid',
                'distinct',
                Rule::exists('links', 'id')->where('page_id', $page?->id),
            ],
            'link_delta.patches.*.title' => ['sometimes', 'string', 'max:255'],
            'link_delta.patches.*.url' => ['sometimes', 'string', 'max:2048', 'regex:'.Link::URL_PATTERN],
            'link_delta.patches.*.favicon_position' => [
                'sometimes',
                'string',
                Rule::in(['top-left', 'top-right', 'none']),
            ],
            'link_delta.patches.*.favicon_key' => [
                'sometimes',
                'nullable',
                'string',
                'size:64',
                'regex:/^[a-f0-9]{64}$/',
            ],
            'link_delta.patches.*.title_position' => ['sometimes', 'string', Rule::in(['center', 'top', 'bottom'])],
            'link_delta.patches.*.hide_title' => ['sometimes', 'boolean'],
            'link_delta.patches.*.thumbnail_position' => [
                'sometimes',
                'nullable',
                'string',
                Rule::in(['left', 'right', 'none']),
            ],
            'link_delta.patches.*.thumbnail_asset_key' => ['sometimes', 'nullable', 'ulid'],
            'link_delta.patches.*.thumbnail_type' => [
                'sometimes',
                'nullable',
                'string',
                Rule::in(['rect', 'round', 'rounded']),
            ],
            'link_delta.patches.*.is_top' => ['sometimes', 'boolean'],
            'link_delta.patches.*.custom_css' => [
                'sometimes',
                'nullable',
                'string',
                'max:10000',
                new SafeCssDeclarations,
            ],
            'link_delta.patches.*.design_presets' => ['sometimes', 'nullable', 'array'],
            'link_delta.patches.*.is_visible' => ['sometimes', 'boolean'],
            'link_delta.patches.*.schedule_start' => ['sometimes', 'nullable', 'date'],
            'link_delta.patches.*.schedule_end' => ['sometimes', 'nullable', 'date'],
            'link_delta.creates' => ['sometimes', 'array'],
            'link_delta.creates.*' => [
                'array:client_key,title,url,thumbnail_asset_key,thumbnail_position,thumbnail_type,favicon_key,favicon_position,title_position,hide_title,is_top,custom_css,design_presets,is_visible,schedule_start,schedule_end',
            ],
            'link_delta.creates.*.client_key' => [
                'required',
                'string',
                'max:100',
                'distinct',
                Rule::notIn(['__preview_link__']),
            ],
            'link_delta.creates.*.title' => ['required', 'string', 'max:255'],
            'link_delta.creates.*.url' => ['required', 'string', 'max:2048', 'regex:'.Link::URL_PATTERN],
            'link_delta.creates.*.favicon_position' => [
                'sometimes',
                'string',
                Rule::in(['top-left', 'top-right', 'none']),
            ],
            'link_delta.creates.*.favicon_key' => [
                'sometimes',
                'nullable',
                'string',
                'size:64',
                'regex:/^[a-f0-9]{64}$/',
            ],
            'link_delta.creates.*.title_position' => ['sometimes', 'string', Rule::in(['center', 'top', 'bottom'])],
            'link_delta.creates.*.hide_title' => ['sometimes', 'boolean'],
            'link_delta.creates.*.thumbnail_position' => [
                'sometimes',
                'nullable',
                'string',
                Rule::in(['left', 'right', 'none']),
            ],
            'link_delta.creates.*.thumbnail_asset_key' => ['sometimes', 'nullable', 'ulid'],
            'link_delta.creates.*.thumbnail_type' => [
                'sometimes',
                'nullable',
                'string',
                Rule::in(['rect', 'round', 'rounded']),
            ],
            'link_delta.creates.*.is_top' => ['sometimes', 'boolean'],
            'link_delta.creates.*.custom_css' => [
                'sometimes',
                'nullable',
                'string',
                'max:10000',
                new SafeCssDeclarations,
            ],
            'link_delta.creates.*.design_presets' => ['sometimes', 'nullable', 'array'],
            'link_delta.creates.*.is_visible' => ['sometimes', 'boolean'],
            'link_delta.creates.*.schedule_start' => ['sometimes', 'nullable', 'date'],
            'link_delta.creates.*.schedule_end' => ['sometimes', 'nullable', 'date'],
            'link_delta.deletes' => ['sometimes', 'array'],
            'link_delta.deletes.*' => ['ulid', 'distinct', Rule::exists('links', 'id')->where('page_id', $page?->id)],
            'link_delta.order' => ['sometimes', 'array'],
            'link_delta.order.*' => ['string', 'max:100', 'distinct'],
            'legal_ids' => ['sometimes', 'array'],
            'legal_ids.*' => ['ulid', 'distinct', Rule::exists('legals', 'id')],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $this->validateDesignConfigDependencies($validator, 'page.theme_config');

                $allowed = ['revision', 'page', 'link_delta', 'legal_ids'];
                foreach (array_diff(array_keys($this->all()), $allowed) as $key) {
                    $validator->errors()->add($key, "The {$key} field is not allowed.");
                }

                $this->validateTemporaryAsset($validator, 'page.image_asset_key', 'profile-image');
                $this->validateTemporaryAsset($validator, 'page.background_asset_key', 'background');
                $this->validateLinkDelta($validator);

                $legalIds = $this->input('legal_ids', []);
                if (! \is_array($legalIds) || $validator->errors()->has('legal_ids')) {
                    return;
                }

                $hasDuplicateType = Legal::query()
                    ->whereIn('id', $legalIds)
                    ->get(['id', 'type'])
                    ->groupBy(fn (Legal $legal): string => $legal->type->value)
                    ->contains(fn ($group): bool => $group->count() > 1);

                if ($hasDuplicateType) {
                    $validator->errors()->add('legal_ids', 'Only one legal configuration per type may be assigned.');
                }
            },
        ];
    }

    private function validateLinkDelta(Validator $validator): void
    {
        $delta = $this->input('link_delta');
        $page = $this->route('page');
        if (! \is_array($delta) || $page === null) {
            return;
        }
        $persisted = $page->links()->orderBy('sort_order')->get()->keyBy('id');
        $effectiveKeys = $persisted
            ->keys()
            ->map(fn (mixed $key): string => (string) $key)
            ->all();
        $deleted = array_values(array_filter((array) ($delta['deletes'] ?? []), 'is_string'));
        $effectiveKeys = array_values(array_diff($effectiveKeys, $deleted));

        foreach ((array) ($delta['patches'] ?? []) as $index => $patch) {
            if (! \is_array($patch)) {
                continue;
            }
            $id = $patch['id'] ?? null;
            if (\is_string($id) && \in_array($id, $deleted, true)) {
                $validator->errors()->add("link_delta.patches.{$index}.id", 'A deleted link cannot also be patched.');
            }
            $persistedLink = \is_string($id) ? $persisted->get($id) : null;
            $this->validateDeltaLink($validator, "link_delta.patches.{$index}", $patch, $persistedLink);
        }

        foreach ((array) ($delta['creates'] ?? []) as $index => $item) {
            if (! \is_array($item)) {
                continue;
            }
            $clientKey = $item['client_key'] ?? null;
            if (\is_string($clientKey)) {
                if (\in_array($clientKey, $effectiveKeys, true)) {
                    $validator->errors()->add(
                        "link_delta.creates.{$index}.client_key",
                        'The client key must be unique within the effective link set.',
                    );
                }
                $effectiveKeys[] = $clientKey;
            }
            $this->validateDeltaLink($validator, "link_delta.creates.{$index}", $item);
        }

        if (! \array_key_exists('order', $delta) || ! \is_array($delta['order'])) {
            return;
        }

        $expected = $effectiveKeys;
        $order = array_values(array_filter($delta['order'], 'is_string'));
        sort($expected);
        sort($order);
        if ($expected !== $order) {
            $validator->errors()->add('link_delta.order', 'The order must contain every effective link exactly once.');
        }
    }

    /** @param array<string, mixed> $item */
    private function validateDeltaLink(Validator $validator, string $path, array $item, ?Link $persisted = null): void
    {
        $this->validateTemporaryAsset($validator, "{$path}.thumbnail_asset_key", 'link-thumbnail');

        $faviconKey = $item['favicon_key'] ?? null;
        $effectiveUrl = $item['url'] ?? $persisted?->url;
        if (\is_string($faviconKey) && ! $this->faviconIsAvailable($faviconKey, $effectiveUrl)) {
            $validator->errors()->add("{$path}.favicon_key", 'The staged favicon is unavailable.');
        }

        $this->validateLinkSchedule($validator, $item, $persisted, "{$path}.");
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
            ->first();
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
