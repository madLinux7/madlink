<?php

declare(strict_types=1);

namespace App\Console\Commands\themes;

use App\Theming\Catalog\ThemeCatalog;
use Illuminate\Console\Command;
use Throwable;

final class ThemesRefreshCatalogCommand extends Command
{
    protected $signature = 'themes:refresh-catalog';

    protected $description = 'Refresh the published theme catalog and metadata without installing themes';

    public function handle(ThemeCatalog $catalog): int
    {
        try {
            $state = $catalog->refresh();
            $this->info('Theme catalog checked at '.$state['checked_at']);

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
