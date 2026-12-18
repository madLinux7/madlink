<?php

declare(strict_types=1);

namespace Tests\Feature\Theming;

use App\Theming\Distribution\ThemeStorage;
use App\Theming\Manifest\TomlManifest;
use App\Theming\ThemeRegistry;
use Illuminate\Support\Facades\File;
use Laravel\Octane\ApplicationFactory;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

final class ThemeRegistryBootTest extends TestCase
{
    use RefreshDatabase;

    public function test_registry_is_resolved_as_singleton_and_scanned_at_boot(): void
    {
        $a = $this->app->make(ThemeRegistry::class);
        $b = $this->app->make(ThemeRegistry::class);

        $this->assertSame($a, $b, 'ThemeRegistry should be a singleton');

        // The three shipped built-in themes must be discovered at boot.
        $this->assertTrue($a->isValid('aviditas'));
        $this->assertTrue($a->isValid('aura'));
        $this->assertTrue($a->isValid('humilis'));
        $this->assertContains('aviditas', $a->validSlugs());
    }

    public function test_an_octane_worker_reuses_one_registry_across_requests(): void
    {
        $this->app->forgetInstance(ThemeRegistry::class);
        $worker = new ApplicationFactory(base_path())->warm($this->app);

        // Octane serves every request from a clone of the booted app and discards the clone afterwards.
        $first = (clone $worker)->make(ThemeRegistry::class);
        $second = (clone $worker)->make(ThemeRegistry::class);

        $this->assertSame(
            $first,
            $second,
            'Each request would build its own ThemeRegistry and rescan themes under the exclusive theme lock. Keep ThemeRegistry a singleton listed in the "warm" array of config/octane.php.',
        );
    }

    public function test_production_workers_observe_install_remove_and_reinstall_generations(): void
    {
        $root = storage_path('framework/testing/worker-generation-'.bin2hex(random_bytes(6)));
        File::ensureDirectoryExists($root);
        $storage = new ThemeStorage($root);
        $first = new ThemeRegistry($root, watch: false);
        $second = new ThemeRegistry($root, watch: false);
        try {
            $this->assertSame([], $first->validSlugs());
            $this->assertSame([], $second->validSlugs());
            foreach (['First install', 'Reinstalled'] as $name) {
                $storage->locked(function () use ($root, $storage, $name): void {
                    File::copyDirectory(base_path('tests/Fixtures/official-themes/humilis'), $root.'/humilis');
                    $manifest = (array) TomlManifest::decode(file_get_contents($root.'/humilis/theme.toml'));
                    $manifest['name'] = $name;
                    file_put_contents($root.'/humilis/theme.toml', TomlManifest::encode($manifest));
                    $storage->signal();
                });
                $this->assertSame($name, $first->get('humilis')?->name);
                $this->assertSame($name, $second->get('humilis')?->name);
                $storage->locked(function () use ($root, $storage): void {
                    File::deleteDirectory($root.'/humilis');
                    $storage->signal();
                });
                $this->assertNull($first->get('humilis'));
                $this->assertNull($second->get('humilis'));
            }
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_built_in_themes_carry_manifest_metadata(): void
    {
        $registry = $this->app->make(ThemeRegistry::class);

        $aura = $registry->get('aura');
        $this->assertNotNull($aura);
        $this->assertTrue($aura->builtin);
        $this->assertSame('Aura', $aura->name);
        $this->assertSame('sunset-lavender', $aura->previewGradient);
        $this->assertNotNull($aura->defaultConfig);
        $this->assertSame('themes::aura.theme', $aura->viewName);
        $this->assertSame('themes::aura.css', $aura->cssViewName);
    }
}
