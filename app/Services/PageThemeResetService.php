<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Page;
use App\Theming\DesignConfigDefaults;
use App\Theming\Distribution\ThemeStorage;
use App\Theming\ThemeRegistry;
use LogicException;

final class PageThemeResetService
{
    public function __construct(
        private readonly ThemeRegistry $themeRegistry,
    ) {}

    public function reset(Page $page, string $themeSlug): void
    {
        app(ThemeStorage::class)->locked(function () use ($page, $themeSlug): void {
            $theme = $this->themeRegistry->requireAvailable($themeSlug);

            if ($theme->defaultConfig === null) {
                throw new LogicException("Theme [{$themeSlug}] is not available for reset.");
            }

            $page->update([
                'theme' => $theme->slug,
                'theme_config' => DesignConfigDefaults::merge($page->theme_config ?? [], DesignConfigDefaults::standard($theme)),
            ]);
        });
    }
}
