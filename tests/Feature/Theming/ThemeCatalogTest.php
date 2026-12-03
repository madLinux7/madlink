<?php

declare(strict_types=1);

namespace Tests\Feature\Theming;

use App\Models\User;
use App\Theming\Catalog\ThemeCatalog;
use App\Theming\Catalog\ThemeVerification;
use App\Theming\Distribution\CommitClient;
use App\Theming\Distribution\ThemeRepository;
use App\Theming\Distribution\ThemeStorage;
use App\Theming\Manifest\TomlManifest;
use App\Theming\ThemeValidator;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RefreshDatabase;
use Tests\Concerns\ThemePackages;
use Tests\TestCase;

final class ThemeCatalogTest extends TestCase
{
    use RefreshDatabase;
    use ThemePackages;

    private string $root;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->root = storage_path('framework/testing/catalog-'.bin2hex(random_bytes(8)));
        config(['theming.path' => $this->root]);
        Http::preventStrayRequests();
    }

    #[\Override]
    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_official_community_and_local_origins_and_older_approved_version_with_update(): void
    {
        $entries = [$this->entry('aviditas'), $this->entry('community'), $this->entry('community', 2)];
        foreach (['aviditas', 'community', 'local'] as $slug) {
            $this->putPackage($this->root, $slug);
        }
        $this->fakeCatalog($entries);
        app(ThemeCatalog::class)->refresh();
        $official = $this->verification('aviditas');
        $this->assertTrue($official['verified']);
        $this->assertSame('official', $official['origin']);
        $community = $this->verification('community');
        $this->assertTrue($community['verified']);
        $this->assertSame('community', $community['origin']);
        $this->assertSame(2, $community['available_theme_version']);
        $this->assertFalse($this->verification('local')['verified']);
        $this->assertSame('local', $this->verification('local')['origin']);
        Http::assertSentCount(13);
    }

    public static function additionalSources(): iterable
    {
        yield ['https://codeberg.org/author/theme'];
    }

    #[DataProvider('additionalSources')]
    public function test_codeberg_themes_receive_verified_from_exact_catalog_files(string $url): void
    {
        $files = $this->packageFiles('example');
        $manifest = (array) TomlManifest::decode($files['theme.toml']);
        $manifest['repository_url'] = $url;
        $files['theme.toml'] = TomlManifest::encode($manifest);
        $this->putPackage($this->root, 'example', $files);
        $entry = [...$this->entry('example'), 'repository_url' => $url, 'files' => CommitClient::hashes($files)];
        $responses = $this->catalogResponses([$entry]);
        $repository = ThemeRepository::parse($url);
        $tree = [];
        foreach ($entry['files'] as $path => $hash) {
            $tree[] = [
                'path' => $path,
                'mode' => '100644',
                'type' => 'blob',
                'sha' => $hash,
                'size' => strlen($files[$path]),
            ];
        }
        $responses[$repository->inventoryUrl($entry['commit'], 1)] = Http::response(
            [
                'tree' => $tree,
                'truncated' => false,
                'page' => 1,
                'total_count' => count($tree),
            ],
        );
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake($responses);
        app(ThemeCatalog::class)->refresh();
        $status = $this->verification('example');
        $this->assertTrue($status['verified']);
        $this->assertSame('community', $status['origin']);
        file_put_contents($this->root.'/example/css.blade.php', '/* local change */');
        $this->assertFalse($this->verification('example')['verified']);
    }

    public function test_changed_added_removed_files_and_forged_manifest_cannot_retain_verification_in_production(): void
    {
        $this->app->instance('env', 'production');
        config(['theming.watch' => false]);
        $this->putPackage($this->root, 'example');
        $this->fakeCatalog([$this->entry('example')]);
        app(ThemeCatalog::class)->refresh();
        $theme = new ThemeValidator()->validate($this->root.'/example');
        foreach (['change', 'add', 'remove', 'forge'] as $operation) {
            $this->putPackage($this->root, 'example');
            if ($operation === 'change') {
                file_put_contents($theme->path.'/css.blade.php', 'changed');
            } elseif ($operation === 'add') {
                file_put_contents($theme->path.'/extra', 'added');
            } elseif ($operation === 'remove') {
                unlink($theme->path.'/LICENSE');
            } else {
                $manifest = (array) TomlManifest::decode(file_get_contents($theme->path.'/theme.toml'));
                $manifest['verified'] = true;
                file_put_contents($theme->path.'/theme.toml', TomlManifest::encode($manifest));
            }
            $status = app(ThemeVerification::class)->status($theme);
            $this->assertFalse($status['verified']);
            $this->assertTrue($status['locally_modified']);
            @unlink($theme->path.'/extra');
        }
    }

    public function test_failed_refresh_preserves_success_timestamp_and_recovers(): void
    {
        $this->putPackage($this->root, 'example');
        $this->fakeCatalog([$this->entry('example')]);
        $first = app(ThemeCatalog::class)->refresh();
        $this->travel(2)->hours();
        Http::swap(new Factory);
        Http::fake(['*' => Http::response([], 404)]);
        $this->artisan('themes:refresh-catalog')->assertFailed();
        $cached = app(ThemeCatalog::class)->read();
        $this->assertSame($first['checked_at'], $cached['checked_at']);
        $this->assertSame($first['catalog'], $cached['catalog']);
        $this->assertSame($first['source_commit'], $cached['source_commit']);
        $this->assertTrue($cached['historical']);
        $this->assertTrue($this->verification('example')['verified']);
        $this->fakeCatalog([$this->entry('example')]);
        $fresh = app(ThemeCatalog::class)->refresh();
        $this->assertNotSame($first['checked_at'], $fresh['checked_at']);
        $this->assertFalse($fresh['historical']);
    }

    public function test_removal_revokes_badge_without_removing_files_and_reassignment_is_rejected(): void
    {
        $this->putPackage($this->root, 'example');
        $entry = $this->entry('example');
        $this->fakeCatalog([$entry]);
        app(ThemeCatalog::class)->refresh();
        $entry['commit'] = str_repeat('b', 40);
        $this->fakeCatalog([$entry]);
        $this->artisan('themes:refresh-catalog')->assertFailed();
        $this->assertTrue($this->verification('example')['verified']);
        $this->fakeCatalog([]);
        app(ThemeCatalog::class)->refresh();
        $this->assertFalse($this->verification('example')['verified']);
        $this->assertFileExists($this->root.'/example/theme.toml');
    }

    public function test_catalog_reads_never_download_and_refresh_is_superadmin_only(): void
    {
        Http::fake();
        $this->getJson('/api/v1/themes/catalog')->assertUnauthorized();
        $this->postJson('/api/v1/themes/catalog/refresh')->assertUnauthorized();
        $this->actingAs(User::factory()->owner()->create());
        $this->getJson('/api/v1/themes/catalog')->assertOk()->assertJsonPath('data.checked_at', null);
        $this->postJson('/api/v1/themes/catalog/refresh')->assertForbidden();
        Http::assertNothingSent();
        $this->fakeCatalog([$this->entry('example')]);
        $this
            ->actingAs(User::factory()->superadmin()->create())
            ->postJson('/api/v1/themes/catalog/refresh')
            ->assertOk()
            ->assertJsonPath('errors', null);
        Http::assertSentCount(11);
    }

    public function test_without_cache_failure_never_claims_a_success(): void
    {
        Http::fake(['*' => Http::response([], 404)]);
        $this->artisan('themes:refresh-catalog')->assertFailed();
        $state = app(ThemeCatalog::class)->read();
        $this->assertNull($state['checked_at']);
        $this->assertNull($state['catalog']);
        $this->assertNotNull($state['last_error']);
    }

    public function test_installation_baseline_detects_local_changes_before_any_catalog_success(): void
    {
        $this->putPackage($this->root, 'aviditas');
        $theme = new ThemeValidator()->validate($this->root.'/aviditas');
        app(ThemeStorage::class)->writeJson('installed-aviditas', ['revision' => $theme->revision]);
        $this->assertFalse($this->verification('aviditas')['locally_modified']);
        file_put_contents($theme->path.'/css.blade.php', '/* local edit */');
        $state = $this->verification('aviditas');
        $this->assertTrue($state['locally_modified']);
        $this->assertFalse($state['verified']);
        $this->assertSame('modified', $state['verification_status']);
    }

    public function test_catalog_is_pinned_to_main_commit_without_using_any_release(): void
    {
        $this->fakeCatalog([$this->entry('example')]);
        $state = app(ThemeCatalog::class)->refresh();
        $this->assertSame(str_repeat('a', 40), $state['source_commit']);
        $this->assertSame($state, app(ThemeCatalog::class)->read());
        Http::assertSentCount(11);
        Http::assertNotSent(
            fn ($request): bool => (
                str_contains($request->url(), '/releases/') || str_contains($request->url(), '/main/builtin.toml')
            ),
        );
        Http::assertSent(
            fn ($request): bool => (
                $request->url()
                === 'https://raw.githubusercontent.com/'
                .ThemeCatalog::REPOSITORY
                .'/'
                .str_repeat('a', 40)
                .'/builtin.toml'
            ),
        );
    }

    public function test_invalid_branch_reference_never_loads_candidate_data(): void
    {
        foreach (['../main', str_repeat('a', 39), null] as $commit) {
            Http::swap(new Factory);
            Http::preventStrayRequests();
            Http::fake([
                'https://api.github.com/repos/'.ThemeCatalog::REPOSITORY.'/git/ref/heads/main' => Http::response([
                    'ref' => 'refs/heads/main',
                    'object' => ['type' => 'commit', 'sha' => $commit],
                ]),
            ]);
            $this->artisan('themes:refresh-catalog')->assertFailed();
            Http::assertSentCount(1);
            $this->assertNull(app(ThemeCatalog::class)->read()['source_commit']);
        }
    }

    public function test_failed_commit_file_fetch_preserves_previous_catalog_and_source(): void
    {
        $this->fakeCatalog([$this->entry('example')]);
        $first = app(ThemeCatalog::class)->refresh();
        foreach ([Http::response([], 404), Http::response('redirect', 302, [
            'Location' => 'https://example.org/catalog.json',
        ]), Http::response(str_repeat('x', (5 * 1024 * 1024) + 1)), Http::response('{invalid')] as $failure) {
            Http::swap(new Factory);
            Http::preventStrayRequests();
            Http::fake([
                'https://api.github.com/repos/'.ThemeCatalog::REPOSITORY.'/git/ref/heads/main' => Http::response([
                    'ref' => 'refs/heads/main',
                    'object' => ['type' => 'commit', 'sha' => str_repeat('b', 40)],
                ]),
                'https://raw.githubusercontent.com/'.ThemeCatalog::REPOSITORY.'/'.str_repeat('b', 40).'/builtin.toml' =>
                    $failure,
            ]);
            $this->artisan('themes:refresh-catalog')->assertFailed();
            $cached = app(ThemeCatalog::class)->read();
            $this->assertSame($first['catalog'], $cached['catalog']);
            $this->assertSame($first['source_commit'], $cached['source_commit']);
            $this->assertSame($first['checked_at'], $cached['checked_at']);
            $this->assertTrue($cached['historical']);
            Http::assertSentCount(2);
        }
    }

    public function test_unreachable_commit_remains_listed_without_claiming_verification(): void
    {
        $entry = $this->entry('example');
        $this->putPackage($this->root, 'example');
        $responses = $this->catalogResponses([$entry]);
        $responses['https://api.github.com/repos/example/example/git/trees/'
            .$entry['commit']
            .'?recursive=1'] = Http::response([], 404);
        Http::fake($responses);
        $state = app(ThemeCatalog::class)->refresh();
        $listed = array_find($state['catalog']['entries'], fn (array $entry): bool => $entry['slug'] === 'example');
        $this->assertSame(1, $listed['theme_version']);
        $this->assertNotNull($listed['download_error']);
        $this->assertFalse($this->verification('example')['verified']);
    }

    public function test_second_document_failure_preserves_atomic_catalog_and_timestamp(): void
    {
        $this->fakeCatalog([]);
        $before = app(ThemeCatalog::class)->refresh();
        $responses = $this->catalogResponses([$this->entry('new-theme')]);
        $responses['https://raw.githubusercontent.com/'
            .ThemeCatalog::REPOSITORY
            .'/'
            .str_repeat('a', 40)
            .'/community.toml'] = Http::response('broken = [');
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake($responses);
        $this->artisan('themes:refresh-catalog')->assertFailed();
        $after = app(ThemeCatalog::class)->read();
        $this->assertSame($before['catalog'], $after['catalog']);
        $this->assertSame($before['checked_at'], $after['checked_at']);
        Http::assertSentCount(3);
    }

    private function verification(string $slug): array
    {
        return app(ThemeVerification::class)->status(new ThemeValidator()->validate($this->root.'/'.$slug));
    }
}
