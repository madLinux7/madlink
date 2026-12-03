<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Models\Page;
use App\Services\AvatarService;
use App\Theming\ThemeRegistry;
use Tests\TestCase;

final class AvatarServiceTest extends TestCase
{
    private AvatarService $service;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $registry = new ThemeRegistry(base_path('tests/Fixtures/official-themes'));
        $registry->scan();
        $this->service = new AvatarService($registry, app(\App\Theming\DesignConfigResolver::class));
    }

    public function test_theme_default_is_used_when_avatar_config_is_missing(): void
    {
        $page = new Page(['theme' => 'humilis', 'theme_config' => []]);

        $this->assertSame('50%', $this->service->resolveBorderRadius($page));
    }

    public function test_saved_override_is_used_when_theme_defaults_are_disabled(): void
    {
        $page = new Page([
            'theme' => 'aura',
            'theme_config' => [
                'avatar' => [
                    'custom' => true,
                    'border-radius' => '12%',
                ],
            ],
        ]);

        $this->assertSame('12%', $this->service->resolveBorderRadius($page));
    }

    public function test_malformed_saved_override_falls_back_to_theme_default(): void
    {
        $page = new Page([
            'theme' => 'humilis',
            'theme_config' => [
                'avatar' => [
                    'custom' => true,
                    'border-radius' => '999px',
                ],
            ],
        ]);

        $this->assertSame('50%', $this->service->resolveBorderRadius($page));
    }

    public function test_non_customizable_theme_does_not_resolve_avatar_radius(): void
    {
        $page = new Page([
            'theme' => 'aviditas',
            'theme_config' => [
                'avatar' => [
                    'custom' => true,
                    'border-radius' => '12%',
                ],
            ],
        ]);

        $this->assertNull($this->service->resolveBorderRadius($page));
    }

    public function test_theme_default_breakpoints_are_resolved_widest_first(): void
    {
        $page = new Page(['theme' => 'aura', 'theme_config' => []]);

        $this->assertSame(
            [
                ['x' => 1000, 'max-width' => 200, 'max-height' => 200],
            ],
            $this->service->resolveBreakpoints($page),
        );
        $this->assertSame('aura-avatar-wrapper', $this->service->resolveBreakpointClass($page));
    }

    public function test_custom_breakpoints_are_sorted_widest_first(): void
    {
        $page = new Page([
            'theme' => 'aura',
            'theme_config' => [
                'avatar' => [
                    'custom' => true,
                    'breakpoints' => [
                        ['x' => 320, 'max-width' => 100, 'max-height' => 120],
                        ['x' => 1280, 'max-width' => 400, 'max-height' => 420],
                    ],
                ],
            ],
        ]);

        $this->assertSame([1280, 320], array_column($this->service->resolveBreakpoints($page), 'x'));
    }

    public function test_explicit_empty_custom_breakpoints_disable_responsive_overrides(): void
    {
        $page = new Page([
            'theme' => 'aura',
            'theme_config' => ['avatar' => ['custom' => true, 'breakpoints' => []]],
        ]);

        $this->assertSame([], $this->service->resolveBreakpoints($page));
    }

    public function test_custom_avatar_config_without_breakpoints_falls_back_to_theme_defaults(): void
    {
        $page = new Page([
            'theme' => 'aura',
            'theme_config' => ['avatar' => ['custom' => true, 'border-radius' => '12%']],
        ]);

        $this->assertSame([1000], array_column($this->service->resolveBreakpoints($page), 'x'));
    }

    public function test_theme_without_breakpoint_selector_does_not_resolve_one(): void
    {
        $page = new Page(['theme' => 'aviditas', 'theme_config' => []]);

        $this->assertNull($this->service->resolveBreakpointClass($page));
        $this->assertSame([], $this->service->resolveBreakpoints($page));
    }
}
