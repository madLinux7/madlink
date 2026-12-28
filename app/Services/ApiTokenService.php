<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ApiToken;
use App\Models\Page;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class ApiTokenService
{
    /** Call after access to pages was withdrawn, so a later grant does not bring them back onto the tokens. */
    public function removeLostPages(User $user): void
    {
        $this->removeUnreachablePages(ApiToken::query()->whereMorphedTo('tokenable', $user));
    }

    /** Call after the page went to another account. */
    public function removeTransferredPage(Page $page): void
    {
        $this->removeUnreachablePages(
            ApiToken::query()->whereHas('pageAccesses', fn (Builder $grants) => $grants->whereBelongsTo($page)),
        );
    }

    /** @param Builder<ApiToken> $tokens */
    private function removeUnreachablePages(Builder $tokens): void
    {
        foreach ($tokens->where('mirrors_page_access', false)->with('tokenable')->get() as $token) {
            $reachable = (clone $token->tokenable)->withAccessToken($token)->visiblePages()->select('id');
            $token->pageAccesses()->whereNotIn('page_id', $reachable)->delete();
        }
    }
}
