<?php

declare(strict_types=1);

namespace App\Console\Commands\analytics;

use App\Models\LinkClick;
use App\Models\LinkClickDaily;
use App\Models\Page;
use App\Models\PageView;
use App\Models\PageViewDaily;
use App\Services\AnalyticsWriteLock;
use Carbon\Carbon;
use Illuminate\Console\Command;

class PruneAnalytics extends Command
{
    protected $signature = 'analytics:prune';

    protected $description = 'Prune analytics daily aggregates (and any stray raw events) older than the configured retention period';

    public function handle(AnalyticsWriteLock $lock): int
    {
        $retentionDays = config('madlink.analytics_retention_days');

        if ($retentionDays === null) {
            $this->info('Analytics pruning disabled (analytics_retention_days is null).');

            return self::SUCCESS;
        }

        $retentionDays = (int) $retentionDays;
        $cutoff = Carbon::now()->subDays($retentionDays)->toDateString();

        $this->info("Pruning analytics older than {$cutoff} (retention: {$retentionDays} days).");

        $deleted = 0;
        foreach (Page::withoutGlobalScopes()->select('id')->lazyById() as $page) {
            $deleted += $lock->run($page->id, function () use ($page, $cutoff): int {
                return PageViewDaily::where('page_id', $page->id)->whereDate('date', '<', $cutoff)->delete()
                    + LinkClickDaily::where('page_id', $page->id)->whereDate('date', '<', $cutoff)->delete()
                    + PageView::where('page_id', $page->id)->whereDate('visited_at', '<', $cutoff)->delete()
                    + LinkClick::where('page_id', $page->id)->whereDate('clicked_at', '<', $cutoff)->delete();
            });
        }
        $this->info("Deleted {$deleted} analytics records.");

        return self::SUCCESS;
    }
}
