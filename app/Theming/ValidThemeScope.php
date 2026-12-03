<?php

declare(strict_types=1);

namespace App\Theming;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Global scope that filters out pages whose theme slug is not currently
 * registered as valid by {@see ThemeRegistry}.
 *
 * Applied boot-wide on the Page model so faulty-theme pages can never leak to
 * public-facing queries by default. Two intentional bypasses:
 *
 *  - The dashboard's page-list endpoint calls withoutGlobalScope() so authorized
 *    accounts can see and repair faulty-theme pages.
 *  - Page::resolveRouteBindingQuery() drops the scope so authenticated API
 *    route binding (always policy-checked) can still resolve faulty-theme pages.
 *
 * The public page-render controller bypasses the scope explicitly and decides
 * between 503 (faulty theme) and normal render.
 */
final class ValidThemeScope implements Scope
{
    #[\Override]
    public function apply(Builder $builder, Model $model): void
    {
        $validSlugs = app(ThemeRegistry::class)->validSlugs();

        if ($validSlugs === []) {
            // No valid themes registered — match nothing rather than emitting
            // an invalid `WHERE theme IN ()` clause.
            $builder->whereRaw('0 = 1');

            return;
        }

        $builder->whereIn($model->getTable().'.theme', $validSlugs);
    }
}
