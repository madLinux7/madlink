<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Theming\Manifest\TomlManifest;
use App\Theming\ThemeRegistry;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class ThemeDevelopmentTest extends TestCase
{
    public function test_development_state_is_not_exposed_in_production(): void
    {
        $this->app['env'] = 'production';
        $this->getJson('/theme-development/humilis')->assertNotFound();
    }

    public function test_local_state_is_cookieless_uncached_and_contains_no_paths(): void
    {
        $this->app['env'] = 'local';
        $response = $this
            ->getJson('/theme-development/humilis')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertCookieMissing(config('session.cookie'))
            ->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.errors', [])
            ->assertJsonPath('errors', null);

        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $response->json('data.revision'));
        $this->assertStringNotContainsString(base_path(), $response->getContent());
    }

    public function test_a_removed_local_theme_remains_watchable_for_recovery(): void
    {
        $this->app['env'] = 'local';
        $this
            ->getJson('/theme-development/missing-fixture')
            ->assertOk()
            ->assertJsonPath('data.valid', false)
            ->assertJsonPath('data.revision', 'missing');
    }

    public function test_unchanged_version_detects_edits_and_invalid_then_valid_recovery(): void
    {
        $this->app['env'] = 'local';
        $root = storage_path('framework/testing/theme-development-'.Str::ulid());
        File::ensureDirectoryExists($root.'/development-fixture');
        $manifest = [
            'slug' => 'development-fixture',
            'name' => 'Development fixture',
            'contract_version' => 1,
            'theme_version' => 1,
            'madlink_min_version' => '0.1.0',
            'preview_gradient' => 'brand-default',
            'link_type' => 'link_button',
            'avatar_customizable' => false,
            'default_config' => (object) [],
        ];

        try {
            File::put($root.'/development-fixture/theme.toml', TomlManifest::encode($manifest));
            File::put($root.'/development-fixture/theme.blade.php', '<main>Before</main>');
            File::put($root.'/development-fixture/css.blade.php', '');
            $registry = new ThemeRegistry($root);
            $registry->scan();
            $this->app->instance(ThemeRegistry::class, $registry);

            $first = $this
                ->getJson('/theme-development/development-fixture')
                ->assertOk()
                ->assertJsonPath('data.valid', true)
                ->json('data.revision');
            File::put($root.'/development-fixture/theme.blade.php', '<main>After!</main>');
            $second = $this
                ->getJson('/theme-development/development-fixture')
                ->assertOk()
                ->assertJsonPath('data.valid', true)
                ->json('data.revision');
            $this->assertNotSame($first, $second);

            File::put($root.'/development-fixture/theme.toml', '{');
            $this->getJson('/theme-development/development-fixture')->assertOk()->assertJsonPath('data.valid', false);
            File::put($root.'/development-fixture/theme.toml', TomlManifest::encode($manifest));
            $this->getJson('/theme-development/development-fixture')->assertOk()->assertJsonPath('data.valid', true);
            $this->assertSame(
                1,
                TomlManifest::toArray(TomlManifest::decode(File::get($root
                .'/development-fixture/theme.toml')))['theme_version'],
            );
        } finally {
            File::deleteDirectory($root);
        }
    }
}
