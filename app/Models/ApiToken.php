<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PageAccessLevel;
use App\Enums\TokenAbility;
use Database\Factories\ApiTokenFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Sanctum\PersonalAccessToken;
use Override;

#[Table('personal_access_tokens')]
#[Fillable(['mirrors_global_permissions', 'mirrors_page_access'])]
class ApiToken extends PersonalAccessToken
{
    /** @use HasFactory<ApiTokenFactory> */
    use HasFactory;

    protected $attributes = [
        'mirrors_global_permissions' => true,
        'mirrors_page_access' => true,
    ];

    #[Override]
    protected function casts(): array
    {
        return [
            'mirrors_global_permissions' => 'boolean',
            'mirrors_page_access' => 'boolean',
        ];
    }

    public function pageAccesses(): HasMany
    {
        return $this->hasMany(ApiTokenPageAccess::class);
    }

    /** Compares exact values, so Sanctum's default ability `*` grants no right that needs a tick. */
    public function allows(TokenAbility $ability): bool
    {
        return $this->mirrors_global_permissions && ! $ability->needsTick()
            || \in_array($ability->value, $this->abilities ?? [], true);
    }

    /** Whether this token passes on a right that its earlier state did not. */
    public function exceeds(self $earlier): bool
    {
        if (array_any(TokenAbility::cases(), fn (TokenAbility $ability): bool => $this->allows($ability) && ! $earlier->allows($ability))) {
            return true;
        }
        if ($this->mirrors_page_access || $earlier->mirrors_page_access) {
            return ! $earlier->mirrors_page_access;
        }

        return $this->pageAccesses->contains(function (ApiTokenPageAccess $access) use ($earlier): bool {
            $before = $earlier->pageAccessOn($access->page_id) ?? new ApiTokenPageAccess;

            return $access->can_change_slug && ! $before->can_change_slug
                || $access->can_upload_images && ! $before->can_upload_images
                || array_any(PageAccess::AREAS, static fn (string $area): bool => $access->{$area}->exceeds($before->{$area}));
        });
    }

    /** The part of the owner's access that this token passes on, or null when the page is not on the token. */
    public function limitPageAccess(PageAccess $access): ?PageAccess
    {
        if ($this->mirrors_page_access) {
            return $access;
        }

        $grant = $this->pageAccessOn($access->page_id);
        if ($grant === null) {
            return null;
        }

        $limited = new PageAccess([
            'page_id' => $access->page_id,
            'can_change_slug' => $access->can_change_slug && $grant->can_change_slug,
        ]);
        foreach (PageAccess::AREAS as $area) {
            $limited->{$area} = $access->{$area}->limitedTo($grant->{$area});
        }

        return $limited;
    }

    public function uploadsImagesTo(Page $page): bool
    {
        return $this->pageAccessOn($page->id)?->can_upload_images ?? false;
    }

    /** An adjusted token may edit the pages it creates, but it does not open the media library through them. */
    public function addCreatedPage(Page $page): void
    {
        if ($this->mirrors_page_access) {
            return;
        }

        $this->pageAccesses()->create([
            'page_id' => $page->id,
            'profile' => PageAccessLevel::Write,
            'design' => PageAccessLevel::Write,
            'links' => PageAccessLevel::Write,
            'support' => PageAccessLevel::Write,
            'analytics' => PageAccessLevel::Read,
            'can_change_slug' => true,
            'can_upload_images' => true,
        ]);
        $this->unsetRelation('pageAccesses');
    }

    private function pageAccessOn(string $pageId): ?ApiTokenPageAccess
    {
        return $this->loadMissing('pageAccesses')->pageAccesses->firstWhere('page_id', $pageId);
    }
}
