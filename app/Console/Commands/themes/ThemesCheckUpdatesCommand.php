<?php

declare(strict_types=1);

namespace App\Console\Commands\themes;

use App\Services\ThemeUpdateService;
use App\Theming\Distribution\CoreThemeBootstrap;
use App\Theming\Distribution\ThemeStorage;
use Illuminate\Console\Command;
use Throwable;

final class ThemesCheckUpdatesCommand extends Command
{
    protected $signature = 'themes:check-updates {--startup}';

    protected $description = 'Search for verified theme updates and apply them when configured';

    public function handle(ThemeUpdateService $updates, CoreThemeBootstrap $bootstrap, ThemeStorage $storage): int
    {
        try {
            $result = $updates->search($this->option('startup') ? 'startup' : 'cli', (bool) $this->option('startup'));
        } catch (Throwable $exception) {
            $this->error('Theme update search failed; installed packages are preserved.');
            if ($this->option('startup')) {
                $storage->locked(fn () => $bootstrap->ensure());

                return self::SUCCESS;
            }

            return self::FAILURE;
        }

        if (array_any($result['state']['results'], static fn (array $item): bool => $item['status'] === 'failed')) {
            $this->error('Some theme updates failed; inspect the update results.');

            return $this->option('startup') ? self::SUCCESS : self::FAILURE;
        }

        return self::SUCCESS;
    }
}
