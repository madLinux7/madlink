<?php

declare(strict_types=1);

namespace App\Console\Commands\themes;

use App\Theming\Distribution\CoreThemeBootstrap;
use Illuminate\Console\Command;
use Throwable;

final class ThemesEnsureCoreCommand extends Command
{
    protected $signature = 'themes:ensure-core';

    protected $description = 'Install missing required themes from their latest catalog commits';

    public function handle(CoreThemeBootstrap $bootstrap): int
    {
        try {
            $bootstrap->ensure();
            $this->info('All required core themes are present and valid.');

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
