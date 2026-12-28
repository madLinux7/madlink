<?php

declare(strict_types=1);

namespace Tests\Feature\Theming;

use App\Models\Page;
use App\Models\User;
use App\Services\ThemeMarketplaceService;
use App\Theming\Catalog\ThemeCatalog;
use App\Theming\Distribution\ThemeInstaller;
use App\Theming\Distribution\ThemeStorage;
use App\Theming\ThemeRegistry;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RefreshDatabase;
use Tests\Concerns\ThemePackages;
use Tests\TestCase;
use Throwable;

final class ThemeMarketplaceLifecycleTest extends TestCase
{
    use RefreshDatabase;
    use ThemePackages;

    private string $root;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->root = storage_path('framework/testing/marketplace-'.bin2hex(random_bytes(8)));
        config(['theming.path' => $this->root]);
        $this->app->instance(ThemeRegistry::class, new ThemeRegistry($this->root, watch: false));
        Http::preventStrayRequests();
    }

    #[Override]
    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_read_endpoints_are_offline_and_include_local_and_catalog_details(): void
    {
        $this->putPackage($this->root, 'local');
        $this->fakeCatalog([$this->entry('example')]);
        app(ThemeCatalog::class)->refresh();
        Http::swap(new Factory);
        Http::fake();
        $user = User::factory()->owner()->create();
        $this
            ->actingAs($user)
            ->getJson('/api/v1/themes/marketplace')
            ->assertOk()
            ->assertJsonPath('data.catalog.revision', str_repeat('a', 40))
            ->assertJsonCount(1, 'data.groups.local');
        $this
            ->getJson('/api/v1/themes/marketplace/example')
            ->assertOk()
            ->assertJsonPath('data.versions.0.license', 'MIT')
            ->assertJsonPath('data.versions.0.compatible', true);
        $this->getJson('/api/v1/themes/marketplace/local')->assertOk()->assertJsonPath('data.origin', 'local');
        Http::assertNothingSent();
    }

    public static function marketplaceActors(): iterable
    {
        yield 'install only' => [false, false, true, false, 2];
        yield 'uninstall only' => [false, false, false, true, 2];
        yield 'both rights' => [false, false, true, true, 2];
        yield 'no rights' => [false, false, false, false, 0];
        yield 'employee with raw flags' => [false, true, true, true, 0];
        yield 'superadmin' => [true, false, false, false, 1];
    }

    public function test_malformed_directory_keys_do_not_hide_addressable_installed_or_catalog_themes(): void
    {
        $malformed = ['MyTheme', '123', 'has_underscore', 'has space', str_repeat('a', 65)];
        foreach (['local', 'faulty', ...$malformed] as $slug) {
            $this->putPackage($this->root, $slug);
        }
        $this->fakeCatalog([$this->entry('example')]);
        app(ThemeCatalog::class)->refresh();
        $user = User::factory()->owner()->withGlobalPermissions(['theme_install' => true, 'theme_uninstall' => true])->create();
        $page = Page::factory()->create(['owner_user_id' => $user->id, 'theme' => 'local']);
        file_put_contents($this->root.'/faulty/theme.toml', '{}');
        app(ThemeStorage::class)->signal();
        Http::swap(new Factory);
        Http::fake();

        $response = $this->actingAs($user)->getJson('/api/v1/themes/marketplace')->assertOk();
        $themes = collect($response->json('data.groups'))->flatten(1)->keyBy('slug');
        $this->assertEqualsCanonicalizing(
            ['aviditas', 'humilis', 'aura', 'example', 'local', 'faulty'],
            $themes->keys()->all(),
        );
        $this->assertTrue($themes['local']['installed_valid']);
        $this->assertSame([$page->only(['id', 'title', 'slug'])], $themes['local']['usage']['pages']);
        $this->assertFalse($themes['faulty']['installed_valid']);
        $this->assertTrue($themes['faulty']['actions']['uninstall']);
        $this->assertNotNull($themes['faulty']['installed']);
        foreach (['local', 'faulty', 'example'] as $slug) {
            $this->assertSame(
                $themes[$slug],
                $this->compactDetail(
                    $this
                        ->getJson('/api/v1/themes/marketplace/'.$slug)
                        ->assertOk()
                        ->json('data'),
                ),
            );
        }
        foreach ($malformed as $slug) {
            $this->getJson('/api/v1/themes/marketplace/'.rawurlencode($slug))->assertNotFound();
            $this->getJson('/api/v1/themes/'.rawurlencode($slug).'/usage')->assertNotFound();
        }
        Http::assertNothingSent();
    }

    #[DataProvider('marketplaceActors')]
    public function test_listing_batches_usage_without_exposing_foreign_pages(
        bool $superadmin,
        bool $employee,
        bool $install,
        bool $uninstall,
        int $expectedQueries,
    ): void {
        foreach (['alpha', 'beta', 'unused'] as $slug) {
            $this->putPackage($this->root, $slug);
        }
        $this->fakeCatalog([$this->entry('example')]);
        app(ThemeCatalog::class)->refresh();
        $owner = User::factory()->owner()->create();
        $factory = $superadmin
            ? User::factory()->superadmin()
            : ($employee ? User::factory()->employee($owner) : User::factory()->owner());
        $actor = $factory->withGlobalPermissions(['theme_install' => $install, 'theme_uninstall' => $uninstall])->create();
        $pageOwner = $employee ? $owner : $actor;
        $other = User::factory()->owner()->create();
        $ownPages = [];
        $foreignPages = [];
        foreach (['alpha', 'beta'] as $slug) {
            $ownPages[$slug] = Page::factory()->create([
                'owner_user_id' => $pageOwner->id,
                'theme' => $slug,
                'is_published' => false,
            ]);
            $foreignPages[$slug] = Page::factory()->create([
                'owner_user_id' => $other->id,
                'theme' => $slug,
                'title' => 'Private '.$slug,
                'is_published' => false,
            ]);
        }
        file_put_contents($this->root.'/beta/theme.toml', '{}');
        app(ThemeStorage::class)->signal();
        $this->actingAs($actor);
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $response = $this->getJson('/api/v1/themes/marketplace')->assertOk();
            $queries = array_filter(DB::getQueryLog(), fn (array $query): bool => str_contains(
                $query['query'],
                'from "pages"',
            ));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->assertCount($expectedQueries, $queries);
        $themes = collect($response->json('data.groups'))->flatten(1)->keyBy('slug');
        foreach (['alpha', 'beta'] as $slug) {
            if ($expectedQueries === 0) {
                $this->assertNull($themes[$slug]['usage']);
            } else {
                $expectedPages = [$ownPages[$slug]->only(['id', 'title', 'slug'])];
                if ($superadmin) {
                    $expectedPages[] = $foreignPages[$slug]->only(['id', 'title', 'slug']);
                }
                $this->assertEqualsCanonicalizing($expectedPages, $themes[$slug]['usage']['pages']);
                $this->assertSame(! $superadmin, $themes[$slug]['usage']['foreign_usage']);
                $this->assertSame(
                    $themes[$slug]['usage'],
                    $this
                        ->getJson('/api/v1/themes/'.$slug.'/usage')
                        ->assertOk()
                        ->json('data'),
                );
            }
            $this->assertSame(
                $themes[$slug],
                $this->compactDetail(
                    $this
                        ->getJson('/api/v1/themes/marketplace/'.$slug)
                        ->assertOk()
                        ->json('data'),
                ),
            );
        }
        $this->assertSame(
            $expectedQueries === 0 ? null : ['pages' => [], 'foreign_usage' => false],
            $themes['unused']['usage'],
        );
        $this->assertNull($themes['example']['usage']);
        $this->assertFalse($themes['beta']['installed_valid']);
        if (! $superadmin) {
            $response->assertDontSee('Private alpha')->assertDontSee('Private beta');
        }
    }

    public function test_install_older_version_then_uninstall_and_reinstall_without_overwrite(): void
    {
        $this->fakeCatalog([$this->entry('example'), $this->entry('example', 2)]);
        app(ThemeCatalog::class)->refresh();
        $user = User::factory()->owner()->withGlobalPermissions(['theme_install' => true, 'theme_uninstall' => true])->create();
        $body = ['slug' => 'example', 'theme_version' => 1, 'catalog_revision' => str_repeat('a', 40)];
        $this
            ->actingAs($user)
            ->postJson('/api/v1/themes/install', $body)
            ->assertCreated()
            ->assertJsonPath('data.installed.theme_version', 1)
            ->assertJsonPath('data.installed.verified', true);
        $installation = app(ThemeStorage::class)->readJson('installed-example');
        $this->assertSame(1, $installation['theme_version']);
        $this->assertArrayNotHasKey('version', $installation);
        $before = file_get_contents($this->root.'/example/theme.toml');
        $this->postJson('/api/v1/themes/install', $body)->assertConflict();
        $this->assertSame($before, file_get_contents($this->root.'/example/theme.toml'));
        $this->deleteJson('/api/v1/themes/example')->assertOk();
        $this->assertDirectoryDoesNotExist($this->root.'/example');
        $this->assertNull(app(ThemeStorage::class)->readJson('installed-example'));
        $this->postJson('/api/v1/themes/install', $body)->assertCreated();
    }

    public function test_independent_permissions_and_employees_cannot_install_or_uninstall(): void
    {
        $this->fakeCatalog([$this->entry('example')]);
        app(ThemeCatalog::class)->refresh();
        $install = User::factory()->owner()->withGlobalPermissions(['theme_install' => true])->create();
        $remove = User::factory()->owner()->withGlobalPermissions(['theme_uninstall' => true])->create();
        $employee = User::factory()->employee($install)->withGlobalPermissions(['theme_install' => true, 'theme_uninstall' => true])->create();
        $body = ['slug' => 'example', 'theme_version' => 1, 'catalog_revision' => str_repeat('a', 40)];
        $this->actingAs($remove)->postJson('/api/v1/themes/install', $body)->assertForbidden();
        $this->actingAs($employee)->postJson('/api/v1/themes/install', $body)->assertForbidden();
        $this->actingAs($install)->postJson('/api/v1/themes/install', $body)->assertCreated();
        $this->deleteJson('/api/v1/themes/example')->assertForbidden();
        $this->actingAs($employee)->deleteJson('/api/v1/themes/example')->assertForbidden();
        $this->actingAs($remove)->deleteJson('/api/v1/themes/example')->assertOk();
    }

    public function test_uninstalling_an_invalid_slug_is_not_found(): void
    {
        $user = User::factory()->owner()->withGlobalPermissions(['theme_uninstall' => true])->create();

        $this->actingAs($user)->deleteJson('/api/v1/themes/INVALID')->assertNotFound();
    }

    public function test_saved_foreign_unpublished_and_faulty_pages_block_removal_without_leaking_details(): void
    {
        $this->putPackage($this->root, 'example');
        $owner = User::factory()->owner()->withGlobalPermissions(['theme_uninstall' => true])->create();
        $other = User::factory()->owner()->create();
        Page::factory()->create([
            'owner_user_id' => $other->id,
            'theme' => 'example',
            'title' => 'Secret',
            'is_published' => false,
        ]);
        file_put_contents($this->root.'/example/theme.toml', '{}');
        $this
            ->actingAs($owner)
            ->getJson('/api/v1/themes/example/usage')
            ->assertOk()
            ->assertJsonPath('data.foreign_usage', true)
            ->assertJsonPath('data.pages', [])
            ->assertDontSee('Secret');
        $refusal = fn (): string => $this->deleteJson('/api/v1/themes/example')->assertConflict()->json('message');
        $this->assertStringEndsWith('first. Pages you cannot see use it too.', $refusal());
        Page::factory()->create(['owner_user_id' => $owner->id, 'theme' => 'example', 'slug' => 'own-page']);
        $this->assertStringEndsWith('first. Pages: 1 (own-page). Pages you cannot see use it too.', $refusal());
        $this->assertDirectoryExists($this->root.'/example');
    }

    public function test_core_protection_is_independent_of_manifest(): void
    {
        $user = User::factory()->owner()->withGlobalPermissions(['theme_uninstall' => true])->create();
        foreach (['aviditas', 'humilis', 'aura'] as $slug) {
            $this->putPackage($this->root, $slug);
            file_put_contents($this->root.'/'.$slug.'/theme.toml', '{}');
            $this
                ->actingAs($user)
                ->deleteJson('/api/v1/themes/'.$slug)
                ->assertConflict();
            $this->assertDirectoryExists($this->root.'/'.$slug);
        }
    }

    public function test_stale_revision_and_integrity_failure_preserve_existing_inventory(): void
    {
        $this->fakeCatalog([$this->entry('example')]);
        app(ThemeCatalog::class)->refresh();
        $user = User::factory()->owner()->withGlobalPermissions(['theme_install' => true])->create();
        $body = ['slug' => 'example', 'theme_version' => 1, 'catalog_revision' => str_repeat('b', 40)];
        $this->actingAs($user)->postJson('/api/v1/themes/install', $body)->assertConflict();
        $files = $this->packageFiles('example');
        $files['css.blade.php'] = 'changed';
        Http::swap(new Factory);
        Http::fake(['*' => Http::response($this->archive('example-'.sha1('example:1'), $files))]);
        $body['catalog_revision'] = str_repeat('a', 40);
        $this->postJson('/api/v1/themes/install', $body)->assertConflict();
        $this->assertDirectoryDoesNotExist($this->root.'/example');
        $this->assertSame([], glob($this->root.'/.madlink/stage-*'));
    }

    public static function catalogChangesDuringDownload(): iterable
    {
        yield 'new catalog revision' => [true, 'Catalog changed. Refresh the marketplace before installing.'];
        yield 'requested version withdrawn' => [false, 'This theme version is no longer listed in the catalog.'];
    }

    #[DataProvider('catalogChangesDuringDownload')]
    public function test_catalog_changes_during_download_cannot_publish(bool $changeRevision, string $message): void
    {
        $this->fakeCatalog([$this->entry('example'), $this->entry('example', 2), $this->entry('existing')]);
        app(ThemeCatalog::class)->refresh();
        $user = User::factory()->owner()->withGlobalPermissions(['theme_install' => true])->create();
        $body = ['slug' => 'existing', 'theme_version' => 1, 'catalog_revision' => str_repeat('a', 40)];
        $this->actingAs($user)->postJson('/api/v1/themes/install', $body)->assertCreated();
        $storage = app(ThemeStorage::class);
        $metadata = file_get_contents($storage->internal().'/installed-existing.json');
        $generation = $storage->generation();
        $existingFiles = [];
        foreach (File::allFiles($this->root.'/existing') as $file) {
            $existingFiles[$file->getRelativePathname()] = $file->getContents();
        }
        $downloaded = false;
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(function () use ($storage, $changeRevision, &$downloaded) {
            $downloaded = true;
            $storage->locked(function () use ($storage, $changeRevision): void {
                $state = $storage->readJson('catalog');
                if ($changeRevision) {
                    $state['source_commit'] = str_repeat('b', 40);
                } else {
                    $state['catalog']['entries'] = array_values(array_filter(
                        $state['catalog']['entries'],
                        fn (array $entry): bool => $entry['slug'] !== 'example' || $entry['theme_version'] !== 1,
                    ));
                }
                $storage->writeJson('catalog', $state);
            });

            return Http::response($this->archive('example-'.sha1('example:1'), $this->packageFiles('example')));
        });
        $body['slug'] = 'example';
        $this->postJson('/api/v1/themes/install', $body)->assertConflict()->assertJsonPath('message', $message);
        $this->assertTrue($downloaded);
        Http::assertSentCount(1);
        $this->assertDirectoryDoesNotExist($this->root.'/example');
        $this->assertFileDoesNotExist($storage->internal().'/installed-example.json');
        $this->assertSame([], glob($storage->internal().'/stage-*'));
        $this->assertSame($metadata, file_get_contents($storage->internal().'/installed-existing.json'));
        $this->assertSame($generation, $storage->generation());
        $preservedFiles = [];
        foreach (File::allFiles($this->root.'/existing') as $file) {
            $preservedFiles[$file->getRelativePathname()] = $file->getContents();
        }
        $this->assertSame($existingFiles, $preservedFiles);
        $this
            ->getJson('/api/v1/themes/marketplace/existing')
            ->assertOk()
            ->assertJsonPath('data.installed_valid', true)
            ->assertJsonPath('data.installed.verified', true);
        $this
            ->getJson('/api/v1/themes/marketplace/example')
            ->assertOk()
            ->assertJsonPath('data.installed', null)
            ->assertJsonPath('data.versions.0.theme_version', 2);
    }

    public function test_revocation_during_download_is_checked_before_publication(): void
    {
        $this->fakeCatalog([$this->entry('example')]);
        app(ThemeCatalog::class)->refresh();
        $user = User::factory()->owner()->withGlobalPermissions(['theme_install' => true])->create();
        Http::swap(new Factory);
        Http::fake(function () use ($user) {
            $user->globalPermissions->update(['theme_install' => false]);

            return Http::response($this->archive('example-'.sha1('example:1'), $this->packageFiles('example')));
        });
        $this
            ->actingAs($user)
            ->postJson('/api/v1/themes/install', [
                'slug' => 'example',
                'theme_version' => 1,
                'catalog_revision' => str_repeat('a', 40),
            ])
            ->assertForbidden();
        $this->assertDirectoryDoesNotExist($this->root.'/example');
        $this->assertSame([], glob($this->root.'/.madlink/stage-*'));
    }

    public function test_signal_and_metadata_failure_roll_back_installation_and_removal(): void
    {
        $this->fakeCatalog([$this->entry('example')]);
        app(ThemeCatalog::class)->refresh();
        $storage = app(ThemeStorage::class);
        foreach (['installed-example', 'generation'] as $broken) {
            File::ensureDirectoryExists($storage->internal().'/'.$broken.'.json');
            $failure = null;
            try {
                app(ThemeInstaller::class)->install('example', 1, str_repeat('a', 40));
            } catch (Throwable $exception) {
                $failure = $exception;
            }
            $this->assertNotNull($failure, 'Publication must fail when metadata cannot be written.');
            $this->assertDirectoryDoesNotExist($this->root.'/example');
            $this->assertNull($storage->readJson('installed-example'));
            File::deleteDirectory($storage->internal().'/'.$broken.'.json');
        }
        app(ThemeInstaller::class)->install('example', 1, str_repeat('a', 40));
        $metadata = $storage->readJson('installed-example');
        unlink($storage->internal().'/generation.json');
        File::ensureDirectoryExists($storage->internal().'/generation.json');
        $failure = null;
        try {
            app(ThemeMarketplaceService::class)->uninstall('example');
        } catch (Throwable $exception) {
            $failure = $exception;
        }
        $this->assertNotNull($failure, 'Removal must fail when generation cannot be written.');
        $this->assertDirectoryExists($this->root.'/example');
        $this->assertSame($metadata, $storage->readJson('installed-example'));
    }

    public function test_additional_official_themes_are_installable_and_removable(): void
    {
        $entry = [...$this->entry('extra'), 'origin' => 'official'];
        $this->fakeCatalog([$entry]);
        app(ThemeCatalog::class)->refresh();
        $user = User::factory()->owner()->withGlobalPermissions(['theme_install' => true, 'theme_uninstall' => true])->create();
        $this
            ->actingAs($user)
            ->postJson('/api/v1/themes/install', [
                'slug' => 'extra',
                'theme_version' => 1,
                'catalog_revision' => str_repeat('a', 40),
            ])
            ->assertCreated()
            ->assertJsonPath('data.origin', 'official')
            ->assertJsonPath('data.core', false);
        $this->deleteJson('/api/v1/themes/extra')->assertOk();
    }

    public function test_withdrawn_missing_metadata_and_incompatible_versions_remain_readable_but_not_installable(): void
    {
        $this->fakeCatalog([$this->entry('example')]);
        app(ThemeCatalog::class)->refresh();
        $user = User::factory()->owner()->withGlobalPermissions(['theme_install' => true])->create();
        $storage = app(ThemeStorage::class);
        foreach ([null, ['compatible' => false, 'madlink_min_version' => '99.0.0']] as $metadata) {
            $state = $storage->readJson('catalog');
            foreach ($state['catalog']['entries'] as &$entry) {
                if ($entry['slug'] !== 'example') {
                    continue;
                }

                $entry['metadata'] = $metadata;
            }
            unset($entry);
            $storage->writeJson('catalog', $state);
            $this
                ->actingAs($user)
                ->getJson('/api/v1/themes/marketplace/example')
                ->assertOk()
                ->assertJsonPath('data.versions.0.can_install', false);
            $this->postJson('/api/v1/themes/install', [
                'slug' => 'example',
                'theme_version' => 1,
                'catalog_revision' => str_repeat('a', 40),
            ])->assertConflict();
        }
        $this->putPackage($this->root, 'example');
        $storage->signal();
        $this->fakeCatalog([]);
        app(ThemeCatalog::class)->refresh();
        $this
            ->getJson('/api/v1/themes/marketplace/example')
            ->assertOk()
            ->assertJsonPath('data.versions', [])
            ->assertJsonPath('data.installed.verified', false);
    }

    public function test_deactivation_during_download_denies_publication(): void
    {
        $this->fakeCatalog([$this->entry('example')]);
        app(ThemeCatalog::class)->refresh();
        $user = User::factory()->owner()->withGlobalPermissions(['theme_install' => true])->create();
        Http::swap(new Factory);
        Http::fake(function () use ($user) {
            $user->forceFill(['is_active' => false])->save();

            return Http::response($this->archive('example-'.sha1('example:1'), $this->packageFiles('example')));
        });
        $this
            ->actingAs($user)
            ->postJson('/api/v1/themes/install', [
                'slug' => 'example',
                'theme_version' => 1,
                'catalog_revision' => str_repeat('a', 40),
            ])
            ->assertForbidden();
        $this->assertDirectoryDoesNotExist($this->root.'/example');
    }

    public function test_cached_metadata_compatibility_is_evaluated_against_running_application(): void
    {
        $this->fakeCatalog([$this->entry('example')]);
        app(ThemeCatalog::class)->refresh();
        $user = User::factory()->owner()->withGlobalPermissions(['theme_install' => true])->create();
        $this
            ->actingAs($user)
            ->getJson('/api/v1/themes/marketplace/example')
            ->assertOk()
            ->assertJsonPath('data.versions.0.can_install', true);
        config(['madlink.version' => '0.0.9']);
        $this
            ->getJson('/api/v1/themes/marketplace/example')
            ->assertOk()
            ->assertJsonPath('data.versions.0.compatible', false)
            ->assertJsonPath('data.versions.0.can_install', false);
        $this->postJson('/api/v1/themes/install', [
            'slug' => 'example',
            'theme_version' => 1,
            'catalog_revision' => str_repeat('a', 40),
        ])->assertConflict();
        config(['madlink.version' => '0.1.0']);
        $this
            ->getJson('/api/v1/themes/marketplace/example')
            ->assertOk()
            ->assertJsonPath('data.versions.0.can_install', true);
        $this->assertDirectoryDoesNotExist($this->root.'/example');
    }

    private function compactDetail(array $detail): array
    {
        if ($detail['installed'] !== null) {
            unset(
                $detail['installed']['default_config'],
                $detail['installed']['reset_config'],
                $detail['installed']['summary'],
                $detail['installed']['tags'],
                $detail['installed']['screenshots'],
            );
        }

        return $detail;
    }
}
