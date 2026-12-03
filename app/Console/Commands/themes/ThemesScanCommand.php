<?php

declare(strict_types=1);

namespace App\Console\Commands\themes;

use App\Models\Page;
use App\Theming\Theme;
use App\Theming\ThemeRegistry;
use App\Theming\ValidThemeScope;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Scan the themes directory and report each discovered theme, flagging faulty
 * ones. Intended to run from the Docker entrypoint (after migrate) and as a
 * manual diagnostic.
 *
 * Exit codes:
 *  - 0 by default, even when faulty themes are present (the app must still start).
 *  - 1 under --strict, if ANY faulty theme is present (used by CI to block deploys).
 *
 * Faulty themes that are in use by at least one page additionally produce an
 * ERROR log line listing the affected page ULIDs.
 */
final class ThemesScanCommand extends Command
{
    protected $signature = 'themes:scan
                            {--strict : Exit non-zero if any faulty theme is present (for CI)}';

    protected $description = 'Scan the themes directory and report valid/faulty themes';

    public function handle(ThemeRegistry $registry): int
    {
        $registry->scan();

        $all = $registry->withFaulty();

        $this->info('Found '.count($all).' Themes:');
        foreach ($all as $theme) {
            $this->line("➤ {$theme->name}");
        }

        $faulty = array_filter($all, fn (Theme $t): bool => ! $t->valid);

        foreach ($faulty as $theme) {
            $this->line(
                "<comment>WARNING: Theme \"{$theme->slug}\" has a faulty directory structure and will be ignored for theme collection.</comment>",
            );
            $this->line('  Validation errors:');

            foreach ($theme->faults as $fault) {
                $this->line('  - '.$fault);
            }
        }

        $this->reportFaultyThemesInUse($registry);

        return $this->option('strict') && $faulty !== [] ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Find pages whose theme slug is faulty and log an ERROR per affected
     * theme listing the page ULIDs. Queries without ValidThemeScope so the
     * hidden faulty-theme pages are actually reachable.
     */
    private function reportFaultyThemesInUse(ThemeRegistry $registry): void
    {
        $faultySlugs = [];
        foreach ($registry->withFaulty() as $theme) {
            if ($theme->valid) {
                continue;
            }

            $faultySlugs[] = $theme->slug;
        }

        if ($faultySlugs === []) {
            return;
        }

        try {
            $grouped = Page::withoutGlobalScope(ValidThemeScope::class)
                ->whereIn('theme', $faultySlugs)
                ->get(['id', 'theme'])
                ->groupBy('theme');
        } catch (\Throwable $e) {
            $this->line('<comment>Skipped in-use check: '.$e->getMessage().'</comment>');

            return;
        }

        foreach ($grouped as $slug => $pages) {
            $ids = $pages->map(fn (Page $p): string => $p->id)->implode(', ');
            $count = $pages->count();
            $message = "Theme \"{$slug}\" is in use by {$count} page(s): {$ids}";

            Log::error($message);
            $this->error($message);
        }
    }
}
