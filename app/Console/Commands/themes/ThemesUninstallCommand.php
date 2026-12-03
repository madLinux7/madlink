<?php

declare(strict_types=1);

namespace App\Console\Commands\themes;

use App\Services\ThemeMarketplaceService;
use Illuminate\Console\Command;
use Throwable;

final class ThemesUninstallCommand extends Command
{
    protected $signature = 'themes:uninstall {slug}';

    protected $description = 'Remove an unused additional theme';

    public function handle(ThemeMarketplaceService $marketplace): int
    {
        try {
            $marketplace->uninstall($this->argument('slug'));
            $this->info('Theme uninstalled.');

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
