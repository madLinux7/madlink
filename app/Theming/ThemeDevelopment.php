<?php

declare(strict_types=1);

namespace App\Theming;

final readonly class ThemeDevelopment
{
    public function __construct(
        private ThemeRegistry $themes,
    ) {}

    /** @return array{revision: string, valid: bool, errors: list<string>} */
    public function state(string $slug): array
    {
        return $this->themes->locked(function () use ($slug): array {
            $this->themes->scan();
            $theme = $this->themes->withFaulty()[$slug] ?? null;

            return [
                'revision' => $theme->revision ?? 'missing',
                'valid' => $theme->valid ?? false,
                'errors' => $theme === null
                    ? ['Theme is unavailable.']
                    : array_map(
                        static fn (string $fault): string => str_replace([base_path(), $theme->path], '[theme]', $fault),
                        $theme->faults,
                    ),
            ];
        });
    }
}
