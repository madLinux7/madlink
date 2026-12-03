<?php

declare(strict_types=1);

namespace App\Console\Commands\themes;

use App\Theming\Catalog\ThemeCatalog;
use App\Theming\Distribution\ThemeInstaller;
use Illuminate\Console\Command;
use Throwable;

final class ThemesInstallCommand extends Command
{
    protected $signature = 'themes:install {slug} {theme_version : Positive catalog theme version} {--catalog-revision= : Expected catalog commit; defaults to cached revision}';

    protected $description = 'Install a listed theme without overwriting existing files';

    public function handle(ThemeInstaller $installer, ThemeCatalog $catalog): int
    {
        try {
            $version = filter_var($this->argument('theme_version'), FILTER_VALIDATE_INT, ['options' => [
                'min_range' => 1,
            ]]);
            if ($version === false) {
                throw new \RuntimeException('Version must be a positive integer.');
            }
            $installer->install(
                $this->argument('slug'),
                $version,
                $this->option('catalog-revision') ?: $catalog->read()['source_commit'] ?? '',
            );
            $this->info('Theme installed.');

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
