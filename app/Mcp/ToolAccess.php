<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Enums\TokenAbility;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\User;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Support\Collection;

/**
 * Decides which tools a token sees. This only keeps the list useful: the REST request behind a tool checks the
 * rights for the page it names. Every call asks for all tools, so the page access is read once per request.
 */
#[Scoped]
final class ToolAccess
{
    /** @var Collection<string, PageAccess>|null */
    private ?Collection $grants = null;

    private ?bool $placesImages = null;

    public function allows(User $user, ToolRight $right): bool
    {
        return match ($right) {
            ToolRight::None => true,
            ToolRight::CreatePages => $user->can('create', Page::class),
            ToolRight::DeletePages => $user->isAccountOwner() && $user->tokenAllows(TokenAbility::DeletePages),
            ToolRight::ReadLegalTexts => \in_array(true, $user->effectiveGlobalLegalCapabilities(), true),
            ToolRight::SaveLegalTexts => $user->effectiveGlobalLegalCapabilities()['create']
                || $user->effectiveGlobalLegalCapabilities()['edit'],
            ToolRight::DeleteLegalTexts => $user->effectiveGlobalLegalCapabilities()['delete'],
            ToolRight::AssignLegalTexts => $user->effectiveGlobalLegalCapabilities()['edit']
                && $this->onAnyPage($user, ToolRight::ViewPage),
            ToolRight::AssignInstanceLegalTexts => $user->effectiveGlobalInstanceWideLegalsCapabilities()['edit'],
            ToolRight::EditInfrastructure => $user->effectiveGlobalInfrastructureCapabilities()['edit'],
            ToolRight::InstallThemes => $user->canInstallThemes(),
            ToolRight::UninstallThemes => $user->canUninstallThemes(),
            ToolRight::Invite => $user->can('manageEmployees', User::class) || $user->administersInstance(),
            ToolRight::ManageEmployees => $user->can('manageEmployees', User::class),
            ToolRight::ManageInstance => $user->administersInstance(),
            default => $this->onAnyPage($user, $right),
        };
    }

    /** Whoever may create pages gets the page tools before the first page exists. */
    private function onAnyPage(User $user, ToolRight $right): bool
    {
        $needsLibrary = \in_array($right, [ToolRight::ReadMedia, ToolRight::WriteMedia], true);
        if ($user->can('create', Page::class) && ! ($needsLibrary && $user->isLimitedToTokenPages())) {
            return true;
        }
        if ($right === ToolRight::PlaceImages) {
            return $this->placesImages ??= $user->visiblePages()->get()->contains($user->canPlaceImages(...));
        }

        $this->grants ??= $user->pageGrants($user->visiblePages()->get());

        return $this->grants->contains(static fn (PageAccess $grant): bool => match ($right) {
            ToolRight::ViewPage => true,
            ToolRight::WriteProfile => $grant->profile->allowsWrite(),
            ToolRight::WriteDesign => $grant->design->allowsWrite(),
            ToolRight::WriteLinks => $grant->links->allowsWrite(),
            ToolRight::WriteSupport => $grant->support->allowsWrite(),
            ToolRight::ReadStatistics => $grant->analytics->allowsRead(),
            ToolRight::ChangeAddress => $grant->can_change_slug,
            ToolRight::ReadMedia => $grant->media->allowsRead(),
            ToolRight::WriteMedia => $grant->media->allowsWrite(),
        });
    }
}
