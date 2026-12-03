<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Page;
use App\Theming\ThemeRegistry;

class AvatarService
{
    public function __construct(
        private readonly ThemeRegistry $themeRegistry,
        private readonly \App\Theming\DesignConfigResolver $resolver,
    ) {}

    public function resolveBorderRadius(Page $page): ?string
    {
        $theme = $this->themeRegistry->get($page->theme);
        if ($theme === null || ! $theme->avatarCustomizable) {
            return null;
        }

        return $this->resolver->resolve($page->theme_config ?? [], $theme)->values['avatar']['border-radius'];
    }

    public function resolveBreakpointClass(Page $page): ?string
    {
        $theme = $this->themeRegistry->get($page->theme);

        return $theme?->avatarBreakpointClass;
    }

    /**
     * @return list<array{x: int, max-width: int, max-height: int}>
     */
    public function resolveBreakpoints(Page $page): array
    {
        $theme = $this->themeRegistry->get($page->theme);
        if ($theme === null || $theme->avatarBreakpointClass === null) {
            return [];
        }

        $breakpoints = $this->resolver->resolve($page->theme_config ?? [], $theme)->values['avatar']['breakpoints'];

        if (! is_array($breakpoints)) {
            return [];
        }

        usort($breakpoints, static fn (array $left, array $right): int => $right['x'] <=> $left['x']);

        return $breakpoints;
    }
}
