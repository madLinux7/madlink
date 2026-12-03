<?php

declare(strict_types=1);

namespace App\Console\Commands\temporary_assets;

use App\Services\TemporaryAssetService;
use Illuminate\Console\Command;

class SweepTemporaryAssets extends Command
{
    protected $signature = 'temporary-assets:sweep {--limit=500}';

    protected $description = 'Delete expired temporary assets in a bounded batch';

    public function handle(TemporaryAssetService $assets): int
    {
        $count = $assets->sweepExpired(max(1, (int) $this->option('limit')));
        $this->info("Deleted {$count} expired temporary assets.");

        return self::SUCCESS;
    }
}
