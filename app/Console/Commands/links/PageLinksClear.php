<?php

declare(strict_types=1);

namespace App\Console\Commands\links;

use App\Models\LinkClickDaily;
use App\Models\Page;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PageLinksClear extends Command
{
    protected $signature = 'links:clear {slug}
                            {--force : Skip confirmation prompt}';

    protected $description = 'Clear all links, favicons, and analytics while retaining library media';

    /**
     * @throws \Throwable
     */
    public function handle(): int
    {
        $slug = $this->argument('slug');

        $page = Page::query()->where('slug', $slug)->first();

        if (! $page) {
            $this->error("No page found with slug: {$slug}");

            return self::FAILURE;
        }

        $linkCount = $page->links()->count();

        if ($linkCount === 0) {
            $this->info("Page \"{$slug}\" has no links. Nothing to clear.");

            return self::SUCCESS;
        }

        $this->line("Page: <comment>{$page->title}</comment> (slug: {$slug})");
        $this->line("Links to delete: <comment>{$linkCount}</comment>");
        $this->line('This will also remove:');
        $this->line('  - Favicon files for each link (library media is retained)');
        $this->line('  - Raw link_clicks records');
        $this->line('  - Aggregated link_click_daily records');

        if (! $this->option('force') && ! $this->confirm('Proceed?')) {
            $this->line('Aborted.');

            return self::SUCCESS;
        }

        $links = $page->links()->get();

        // Delete storage files before removing DB rows
        $deletedFavicons = 0;

        foreach ($links as $link) {
            if (! ($link->favicon_path && Storage::disk('public')->exists($link->favicon_path))) {
                continue;
            }

            Storage::disk('public')->delete($link->favicon_path);
            $deletedFavicons++;
        }

        $linkIds = $links->pluck('id');

        DB::transaction(function () use ($page, $linkIds): void {
            // Raw click events (cascade would catch these on link delete, but explicit is safer)
            DB::table('link_clicks')->whereIn('link_id', $linkIds)->delete();

            // Aggregated daily stats — no cascade, must be deleted manually
            LinkClickDaily::query()->whereIn('link_id', $linkIds)->delete();

            // Delete the links themselves
            $page->links()->delete();
        });

        $this->info("Cleared {$linkCount} link(s) for page \"{$slug}\".");

        if ($deletedFavicons > 0) {
            $this->line("  Deleted {$deletedFavicons} favicon file(s).");
        }

        return self::SUCCESS;
    }
}
