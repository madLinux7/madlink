<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\TokenAbility;
use App\Models\Page;
use App\Models\User;

class PagePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAccountOwner() || $user->visiblePages()->exists();
    }

    public function view(User $user, Page $page): bool
    {
        return $user->pageGrants([$page])->isNotEmpty();
    }

    public function create(User $user): bool
    {
        return $user->isAccountOwner() && $user->tokenAllows(TokenAbility::CreatePages);
    }

    public function delete(User $user, Page $page): bool
    {
        return $user->isAccountOwner()
            && $user->tokenAllows(TokenAbility::DeletePages)
            && $this->view($user, $page);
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

    /** Putting an image on the page. A token can hold this without access to the media library. */
    public function placeImages(User $user, Page $page): bool
    {
        return $user->canPlaceImages($page);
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
        return $user->pageGrants([$page])->get($page->id)?->can_change_slug ?? false;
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
