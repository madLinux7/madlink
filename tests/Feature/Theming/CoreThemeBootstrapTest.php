<?php

declare(strict_types=1);

namespace Tests\Feature\Theming;

use App\Theming\Catalog\ThemeCatalog;
use App\Theming\Catalog\ThemeVerification;
use App\Theming\Distribution\CoreThemeBootstrap;
use App\Theming\Distribution\ThemeInstaller;
use App\Theming\Distribution\ThemeStorage;
use App\Theming\Manifest\TomlManifest;
use App\Theming\ThemeRegistry;
use App\Theming\ThemeValidator;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Process\Process;
use Tests\Concerns\ThemePackages;
use Tests\TestCase;

final class CoreThemeBootstrapTest extends TestCase
{
    use ThemePackages;

    private string $root;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->root = storage_path('framework/testing/bootstrap-'.bin2hex(random_bytes(8)));
        config(['theming.path' => $this->root]);
        Http::preventStrayRequests();
    }

    #[\Override]
    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_empty_installation_and_subsequent_offline_start_never_update_existing_themes(): void
    {
        $this->fakeCore();
        app(CoreThemeBootstrap::class)->ensure();
        $registry = new ThemeRegistry($this->root);
        $this->assertCount(3, $registry->all());
        $this->assertDirectoryExists($this->root.'/.madlink');
        $this->assertArrayNotHasKey('.madlink', $registry->withFaulty());
        Http::assertSentCount(3);
        Http::fake();
        app(CoreThemeBootstrap::class)->ensure();
        Http::assertNothingSent();
    }

    public function test_bootstrap_accepts_a_target_published_before_installer_starts(): void
    {
        $this->fakeCore();
        $this->putPackage($this->root, 'aviditas');
        $before = file_get_contents($this->root.'/aviditas/theme.toml');
        app(ThemeStorage::class)->writeJson('catalog-attempt', ['successful' => false, 'error' => 'Offline']);
        $theme = app(ThemeInstaller::class)->install('aviditas', 1, str_repeat('a', 40), bootstrap: true);
        $this->assertSame('aviditas', $theme->slug);
        $this->assertSame($before, file_get_contents($this->root.'/aviditas/theme.toml'));
        Http::assertNothingSent();
    }

    public function test_only_missing_theme_is_downloaded(): void
    {
        $this->putPackage($this->root, 'aviditas');
        $this->putPackage($this->root, 'aura');
        $this->fakeCore();
        app(CoreThemeBootstrap::class)->ensure();
        Http::assertSentCount(1);
    }

    public function test_existing_invalid_core_theme_is_retained_and_blocks_start_without_network(): void
    {
        $this->putPackage($this->root, 'aviditas');
        file_put_contents($this->root.'/aviditas/theme.toml', '{}');
        Http::fake();
        $this->artisan('themes:ensure-core')->expectsOutputToContain('existing files are preserved')->assertFailed();
        $this->assertSame('{}', file_get_contents($this->root.'/aviditas/theme.toml'));
        Http::assertNothingSent();
    }

    public function test_missing_release_or_connection_failure_never_publishes_partial_theme(): void
    {
        $this->fakeCore();
        foreach ([Http::response([], 404), Http::failedConnection()] as $response) {
            Http::swap(new Factory);
            Http::fake(['*' => $response]);
            $this->artisan('themes:ensure-core')->expectsOutputToContain('aviditas')->assertFailed();
            $this->assertDirectoryDoesNotExist($this->root.'/aviditas');
            $this->assertSame([], glob($this->root.'/.madlink/stage-*'));
        }
    }

    public function test_invalid_latest_package_does_not_fall_back_to_an_older_version(): void
    {
        foreach ([
            'theme_version' => 2,
            'madlink_min_version' => '99.0.0',
            'repository_url' => 'https://github.com/forged/theme',
        ] as $key => $value) {
            $files = $this->packageFiles('aviditas');
            $manifest = (array) TomlManifest::decode($files['theme.toml']);
            $manifest[$key] = $value;
            $files['theme.toml'] = TomlManifest::encode($manifest);
            $this->fakeCore($files);
            $this->artisan('themes:ensure-core')->assertFailed();
            $this->assertDirectoryDoesNotExist($this->root.'/aviditas');
            Http::assertSentCount(1);
        }
    }

    public function test_provider_and_registry_resolution_never_download(): void
    {
        Http::fake();
        $this->app->forgetInstance(ThemeRegistry::class);
        $this->assertSame([], app(ThemeRegistry::class)->all());
        Http::assertNothingSent();
    }

    public function test_parallel_starts_and_killed_download_never_publish_partial_packages(): void
    {
        File::ensureDirectoryExists($this->root);
        $routes = [];
        foreach ($this->catalogResponses([]) as $url => $response) {
            $routes[$url] = base64_encode($response->wait()->getBody()->getContents());
        }
        $script = $this->root.'/bootstrap.php';
        file_put_contents($this->root.'/responses.json', json_encode($routes));
        file_put_contents(
            $script,
            '<?php require '
            .var_export(base_path('vendor/autoload.php'), true)
            .'; $app = require '
            .var_export(base_path('bootstrap/app.php'), true)
            .';'
            .<<<'SCRIPT'
                $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
                config(['theming.path' => __DIR__.'/installed']);
                Illuminate\Support\Facades\Http::preventStrayRequests();
                $routes = json_decode(file_get_contents(__DIR__.'/responses.json'), true);
                $pauseDownloads = false;
                Illuminate\Support\Facades\Http::fake(function ($request) use ($routes, $argv, &$pauseDownloads) {
                    if (!isset($routes[$request->url()])) { throw new RuntimeException('Unexpected network'); }
                    if ($pauseDownloads && str_contains($request->url(), '/tar.gz/') && ($argv[1] ?? '') === 'pause') {
                        file_put_contents(__DIR__.'/ready', 'ready');
                        usleep(10000000);
                    }
                    return Illuminate\Support\Facades\Http::response(base64_decode($routes[$request->url()]));
                });
                $app->make(App\Theming\Catalog\ThemeCatalog::class)->refresh();
                $pauseDownloads = true;
                $app->make(App\Theming\Distribution\CoreThemeBootstrap::class)->ensure();
                SCRIPT,
        );
        $first = new Process([PHP_BINARY, $script, 'pause']);
        $first->start();
        try {
            $deadline = microtime(true) + 5;
            while (! is_file($this->root.'/ready') && $first->isRunning() && microtime(true) < $deadline) {
                usleep(10_000);
                clearstatcache();
            }
            $this->assertFileExists($this->root.'/ready', $first->getErrorOutput());
            $this->assertDirectoryDoesNotExist($this->root.'/installed/aviditas');
            $second = new Process([PHP_BINARY, $script]);
            $second->start();
            $this->assertSame(0, $second->wait(), $second->getErrorOutput());
            $this->assertTrue($first->isRunning(), 'A staged download must not hold the mutation lock.');
            $first->signal(SIGKILL);
            $first->wait();
            $this->assertCount(3, new ThemeRegistry($this->root.'/installed')->all());
        } finally {
            $first->stop();
            if (isset($second)) {
                $second->stop();
            }
        }
    }

    public function test_failed_catalog_refresh_blocks_missing_themes_but_allows_existing_valid_themes(): void
    {
        $this->fakeCore();
        app(CoreThemeBootstrap::class)->ensure();
        Http::swap(new Factory);
        Http::fake(['*' => Http::response([], 404)]);
        $this->artisan('themes:refresh-catalog')->assertFailed();
        $this->artisan('themes:ensure-core')->assertSuccessful();
        File::deleteDirectory($this->root.'/humilis');
        $this->artisan('themes:ensure-core')->expectsOutputToContain('successfully refreshed catalog')->assertFailed();
        $this->assertDirectoryDoesNotExist($this->root.'/humilis');
        Http::assertSentCount(1);
    }

    public function test_inventory_recovered_during_install_is_verified_only_for_listed_commit(): void
    {
        $responses = $this->catalogResponses([]);
        $entry = $this->entry('aviditas');
        $responses['https://api.github.com/repos/madLinux7/aviditas-madlink-theme/git/trees/'
            .$entry['commit']
            .'?recursive=1'] = Http::response([], 404);
        Http::fake($responses);
        app(ThemeCatalog::class)->refresh();
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake($this->catalogResponses([]));
        app(CoreThemeBootstrap::class)->ensure();
        $theme = new ThemeValidator()->validate($this->root.'/aviditas');
        $this->assertTrue(app(ThemeVerification::class)->status($theme)['verified']);
        $storage = app(ThemeStorage::class);
        $installed = $storage->readJson('installed-aviditas');
        $installed['commit'] = str_repeat('b', 40);
        $storage->writeJson('installed-aviditas', $installed);
        $this->assertFalse(app(ThemeVerification::class)->status($theme)['verified']);
    }

    private function fakeCore(?array $aviditas = null): void
    {
        $this->fakeCatalog([]);
        app(ThemeCatalog::class)->refresh();
        $responses = $this->catalogResponses([]);
        if ($aviditas !== null) {
            $entry = $this->entry('aviditas');
            $responses['https://codeload.github.com/madLinux7/aviditas-madlink-theme/tar.gz/'
                .$entry['commit']] = Http::response($this->archive(
                'aviditas-madlink-theme-'.$entry['commit'],
                $aviditas,
            ));
        }
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake($responses);
    }
}
