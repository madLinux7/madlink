<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\PageAccessLevel;
use App\Enums\TokenAbility;
use App\Models\Page;
use App\Models\PageAccess;
use App\Services\ApiTokenService;
use App\Theming\ValidThemeScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ApiTokenStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'expires_at' => ['present', 'nullable', 'date', 'regex:/(?:Z|[+-]\d{2}:\d{2})\z/', 'after:now'],
            'mirrors_global_permissions' => ['required', 'boolean:strict'],
            'abilities' => ['present', 'list'],
            'abilities.*' => ['distinct', Rule::enum(TokenAbility::class)],
            'mirrors_page_access' => ['required', 'boolean:strict'],
            'page_access' => ['present', 'list'],
            'page_access.*' => ['array:page_id,can_change_slug,can_upload_images,'.implode(',', PageAccess::AREAS)],
            'page_access.*.page_id' => ['required', 'ulid', 'distinct'],
            ...array_fill_keys(
                array_map(static fn (string $area): string => 'page_access.*.'.$area, PageAccess::AREAS),
                ['required', Rule::enum(PageAccessLevel::class)],
            ),
            'page_access.*.analytics' => ['required', Rule::in([PageAccessLevel::None->value, PageAccessLevel::Read->value])],
            'page_access.*.can_change_slug' => ['required', 'boolean:strict'],
            'page_access.*.can_upload_images' => ['required', 'boolean:strict'],
        ];
    }

    public function after(ApiTokenService $tokens): array
    {
        return [function (Validator $validator) use ($tokens): void {
            if ($validator->errors()->isEmpty()) {
                $this->refuseRightsTheOwnerLacks($validator, $tokens);
            }
        }];
    }

    private function refuseRightsTheOwnerLacks(Validator $validator, ApiTokenService $tokens): void
    {
        $user = $this->user();
        foreach ($this->input('abilities') as $index => $ability) {
            if (! $tokens->canGrant($user, TokenAbility::from($ability))) {
                $validator->errors()->add("abilities.{$index}", 'You do not have this right yourself.');
            }
        }

        $pages = Page::withoutGlobalScope(ValidThemeScope::class)
            ->whereKey($this->input('page_access.*.page_id'))
            ->get()
            ->keyBy('id');
        $grants = $user->pageGrants($pages);
        $managesInstance = \in_array(TokenAbility::ManageInstance->value, $this->input('abilities'), true);
        foreach ($this->input('page_access') as $index => $access) {
            $page = $pages->get($access['page_id']);
            $grant = $grants->get($access['page_id']);
            if ($page === null || $grant === null || ! $managesInstance && ! $user->belongsToPageAccount($page)) {
                $validator->errors()->add("page_access.{$index}.page_id", 'This page is not available for the token.');

                continue;
            }

            $exceeded = array_filter(
                PageAccess::AREAS,
                static fn (string $area): bool => PageAccessLevel::from($access[$area])->limitedTo($grant->{$area})->value !== $access[$area],
            );
            if ($access['can_change_slug'] && ! $grant->can_change_slug) {
                $exceeded[] = 'can_change_slug';
            }
            if ($access['can_upload_images'] && ! $grant->media->allowsWrite()) {
                $exceeded[] = 'can_upload_images';
            }
            foreach ($exceeded as $field) {
                $validator->errors()->add("page_access.{$index}.{$field}", 'You do not have this right on the page yourself.');
            }
        }
    }
}
