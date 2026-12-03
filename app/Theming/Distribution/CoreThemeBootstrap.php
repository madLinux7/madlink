<?php

declare(strict_types=1);

namespace App\Theming\Distribution;

use App\Theming\Catalog\ThemeCatalog;
use App\Theming\CoreThemes;
use App\Theming\ThemeValidator;
use RuntimeException;

final readonly class CoreThemeBootstrap
{
    public function __construct(
        private ThemeStorage $storage,
        private ThemeCatalog $catalog,
        private ThemeInstaller $installer,
        private ThemeValidator $validator,
    ) {}

    public function ensure(): void
    {
        foreach (CoreThemes::REPOSITORIES as $slug => $repository) {
            $target = $this->storage->root().'/'.$slug;
            if (file_exists($target) || is_link($target)) {
                $theme = $this->validator->validate($target);
                if (
                    ! $theme->valid
                    || $theme->repositoryUrl !== 'https://github.com/'.$repository
                    || trim((string) @file_get_contents($target.'/LICENSE')) === ''
                ) {
                    throw new RuntimeException(
                        'Invalid required core theme '.$slug.'; existing files are preserved: '
                            .implode('; ', $theme->faults),
                    );
                }

                continue;
            }
            try {
                $state = $this->catalog->read();
                $entries = array_values(array_filter(
                    $state['catalog']['entries'] ?? [],
                    fn (array $entry): bool => $entry['slug'] === $slug,
                ));
                usort($entries, fn (array $a, array $b): int => $b['theme_version'] <=> $a['theme_version']);
                $entry = $entries[0] ?? throw new RuntimeException(
                    'Missing core themes require a successfully refreshed catalog.',
                );
                $this->installer->install($slug, $entry['theme_version'], $state['source_commit'], bootstrap: true);
            } catch (\Throwable $exception) {
                throw new RuntimeException(
                    'Core theme '.$slug.' could not be installed: '.$exception->getMessage(),
                    previous: $exception,
                );
            }
        }
    }
}
