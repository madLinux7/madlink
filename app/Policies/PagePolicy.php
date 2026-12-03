<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Page;
use App\Models\User;

class PagePolicy
{
    public function before(User $user): ?bool
    {
        return $user->isSuperadmin() ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return $user->isAccountOwner() || $user->visiblePages()->exists();
    }

    public function view(User $user, Page $page): bool
    {
        return
            $user->ownsPage($page)
            || $user->belongsToPageAccount($page) && $user->pageAccesses()->whereBelongsTo($page)->exists();
    }

    public function create(User $user): bool
    {
        return $user->isAccountOwner();
    }

    public function delete(User $user, Page $page): bool
    {
        return $user->ownsPage($page);
    }

    public function readProfile(User $user, Page $page): bool
    {
        return $user->hasPageCapability($page, 'profile');
    }

    public function writeProfile(User $user, Page $page): bool
    {
        return $user->hasPageCapability($page, 'profile', true);
    }

    public function readDesign(User $user, Page $page): bool
    {
        return $user->hasPageCapability($page, 'design');
    }

    public function writeDesign(User $user, Page $page): bool
    {
        return $user->hasPageCapability($page, 'design', true);
    }

    public function readLinks(User $user, Page $page): bool
    {
        return $user->hasPageCapability($page, 'links');
    }

    public function writeLinks(User $user, Page $page): bool
    {
        return $user->hasPageCapability($page, 'links', true);
    }

    public function readSupport(User $user, Page $page): bool
    {
        return $user->hasPageCapability($page, 'support');
    }

    public function writeSupport(User $user, Page $page): bool
    {
        return $user->hasPageCapability($page, 'support', true);
    }

    public function readMedia(User $user, Page $page): bool
    {
        return $user->hasPageCapability($page, 'media');
    }

    public function writeMedia(User $user, Page $page): bool
    {
        return $user->hasPageCapability($page, 'media', true);
    }

    public function readAnalytics(User $user, Page $page): bool
    {
        return $user->hasPageCapability($page, 'analytics');
    }

    /**
     * The preview shows the whole draft, so it needs read access to at least one part of the page's content or media.
     */
    public function preview(User $user, Page $page): bool
    {
        return collect(['profile', 'design', 'links', 'support', 'media'])->contains(
            fn (string $scope): bool => $user->hasPageCapability($page, $scope),
        );
    }

    public function changeSlug(User $user, Page $page): bool
    {
        return
            $user->ownsPage($page)
            || $user->belongsToPageAccount($page)
            && $user
                ->pageAccesses()
                ->whereBelongsTo($page)
                ->where('can_change_slug', true)
                ->exists();
    }

    public function editAssignedLegal(User $user, Page $page): bool
    {
        return $this->view($user, $page) && $user->effectiveGlobalLegalCapabilities()['edit'];
    }

    public function assignLegal(User $user, Page $page): bool
    {
        return $this->view($user, $page) && $user->effectiveGlobalLegalCapabilities()['edit'];
    }
}
