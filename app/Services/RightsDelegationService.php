<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PageAccessLevel;
use App\Enums\TokenAbility;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\User;
use App\Theming\ValidThemeScope;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Keeps an API token from giving anyone a right it does not hold itself. A right the person already holds beyond the
 * token stays as it is, whatever the request says. Dashboard sessions are not limited.
 */
class RightsDelegationService
{
    public function __construct(
        private readonly ApiTokenService $tokens,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $requested
     * @param  Collection<string, PageAccess>|null  $stored  keyed by page ID; pages missing from the request are withdrawn
     * @return list<array<string, mixed>> the access to save
     */
    public function pageAccess(User $actor, array $requested, ?Collection $stored = null): array
    {
        if ($actor->apiToken() === null) {
            return $requested;
        }

        $stored ??= collect();
        $requestedByPage = array_column($requested, null, 'page_id');
        $positions = array_flip(array_column($requested, 'page_id'));
        $pageIds = array_values(array_unique([...array_keys($positions), ...$stored->keys()]));
        $held = $actor->pageGrants(Page::withoutGlobalScope(ValidThemeScope::class)->findMany($pageIds));
        $errors = [];
        $result = [];
        foreach ($pageIds as $pageId) {
            $token = $held->get($pageId);
            $person = $stored->get($pageId);
            $wanted = $requestedByPage[$pageId] ?? [];
            $access = ['page_id' => $pageId];
            foreach (PageAccess::AREAS as $area) {
                $limit = $token->{$area} ?? PageAccessLevel::None;
                $current = $person->{$area} ?? PageAccessLevel::None;
                // Media is optional in the request and then keeps its value.
                $default = $area === 'media' && $wanted !== [] ? $current->value : PageAccessLevel::None->value;
                $level = PageAccessLevel::from($wanted[$area] ?? $default);
                if ($current->exceeds($limit)) {
                    $level = $current;
                } elseif ($level->exceeds($limit)) {
                    $errors["page_access.{$positions[$pageId]}.{$area}"] = "The API token does not hold {$area} {$level->value} on page {$pageId}.";
                }
                $access[$area] = $level->value;
            }
            $mayChangeAddress = $token->can_change_slug ?? false;
            $access['can_change_slug'] = $mayChangeAddress ? $wanted['can_change_slug'] ?? false : $person->can_change_slug ?? false;
            if (($wanted['can_change_slug'] ?? false) && ! $access['can_change_slug']) {
                $errors["page_access.{$positions[$pageId]}.can_change_slug"] = "The API token may not change the address of page {$pageId}.";
            }
            $result[] = $access;
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $result;
    }

    /**
     * @param  array<string, bool>  $requested  keyed by TokenAbility value
     * @return array<string, bool> the rights to save
     */
    public function globalRights(User $actor, array $requested, ?User $account = null): array
    {
        if ($actor->apiToken() === null) {
            return $requested;
        }

        $errors = [];
        foreach ($requested as $right => $wanted) {
            $ability = TokenAbility::from($right);
            if ($this->tokens->canGrant($actor, $ability)) {
                continue;
            }
            $requested[$right] = $account !== null && $this->tokens->canGrant($account, $ability);
            if ($wanted && ! $requested[$right]) {
                $errors[$right] = "The API token does not hold the right {$right}.";
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        // A kept right keeps the rights it needs.
        if ($requested['legal_delete'] ?? false) {
            $requested['legal_create'] = true;
        }
        if (($requested['legal_create'] ?? false) || ($requested['instance_wide_legals_edit'] ?? false)) {
            $requested['legal_edit'] = true;
        }

        return $requested;
    }

    /** Enabling a user hands them everything that is stored for them. */
    public function assertMayEnable(User $actor, User $account): void
    {
        if ($actor->apiToken() === null) {
            return;
        }

        try {
            $this->pageAccess($actor, $account->pageAccesses()->get()->toArray());
            $this->globalRights($actor, collect($account->globalPermissions?->toArray())->except('user_id')->filter()->all());
        } catch (ValidationException $exception) {
            abort(403, 'The user holds more rights than the API token. '.implode(' ', $exception->validator->errors()->all()));
        }
    }
}
