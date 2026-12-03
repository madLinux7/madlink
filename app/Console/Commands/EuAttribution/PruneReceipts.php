<?php

declare(strict_types=1);

namespace App\Console\Commands\EuAttribution;

use App\Models\Page;
use App\Models\PageViewEuAttributionReceipt;
use App\Services\AnalyticsWriteLock;
use Illuminate\Console\Command;

class PruneReceipts extends Command
{
    protected $signature = 'eu-attribution:prune {--threshold=5 : Receipt age in minutes}';

    protected $description = 'Delete EU attribution receipts older than the specified number of minutes';

    public function handle(AnalyticsWriteLock $lock): int
    {
        $threshold = filter_var($this->option('threshold'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($threshold === false) {
            $this->error('Threshold must be a non-negative integer in minutes.');

            return self::FAILURE;
        }

        $cutoff = now()->subMinutes($threshold);
        $deleted = 0;
        foreach (Page::withoutGlobalScopes()->select('id')->lazyById() as $page) {
            $deleted += $lock->run($page->id, fn (): int => PageViewEuAttributionReceipt::where('page_id', $page->id)
                ->where('created_at', '<', $cutoff)->delete());
        }
        $this->info("Deleted {$deleted} EU attribution receipts (threshold: {$threshold} minutes).");

        return self::SUCCESS;
    }
}
