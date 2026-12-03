<?php

declare(strict_types=1);

namespace App\Theming;

use App\Console\Commands\themes\ThemesScanCommand;
use App\Theming\Rendering\ThemeRenderScope;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the ThemeRegistry as a singleton and scans on first resolution.
 *
 * Local workers check content revisions on access. Render placement state is
 * scoped to one request rather than retained in the worker singleton.
 */
final class ThemeServiceProvider extends ServiceProvider
{
    #[\Override]
    public function register(): void
    {
        $this->app->singleton(ThemeRegistry::class, function (): ThemeRegistry {
            $registry = new ThemeRegistry(
                (string) config('theming.path', base_path('themes')),
                watch: (bool) config('theming.watch', false),
            );
            $registry->scan();

            return $registry;
        });
        $this->app->scoped(ThemeRenderScope::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom((string) config('theming.path'), 'themes');
        $this->commands([ThemesScanCommand::class]);
    }
}
