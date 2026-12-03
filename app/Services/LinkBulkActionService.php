<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\LinkBulkAction;
use App\Models\Link;
use App\Models\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

class LinkBulkActionService
{
    /**
     * @param  array<int, string>  $linkIds
     * @return Collection<int, Link>
     */
    public function apply(Page $page, LinkBulkAction $action, array $linkIds): Collection
    {
        DB::transaction(function () use ($page, $action, $linkIds): void {
            $links = $page
                ->links()
                ->whereIn('id', $linkIds)
                ->lockForUpdate()
                ->get();

            if ($links->count() !== count($linkIds)) {
                throw new ModelNotFoundException()->setModel(Link::class, $linkIds);
            }

            match ($action) {
                LinkBulkAction::Enable => $this->setVisibility($links, true),
                LinkBulkAction::Disable => $this->setVisibility($links, false),
                LinkBulkAction::Delete => $this->deleteLinks($links),
            };
        });

        return $page->links()->orderBy('sort_order')->get();
    }

    /**
     * @param  Collection<int, Link>  $links
     */
    private function setVisibility(Collection $links, bool $isVisible): void
    {
        $links->each->update(['is_visible' => $isVisible]);
    }

    /**
     * @param  Collection<int, Link>  $links
     */
    private function deleteLinks(Collection $links): void
    {
        $links->each->delete();
    }
}
