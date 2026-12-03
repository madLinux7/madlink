<?php

declare(strict_types=1);

namespace Tests\Feature\Theming;

use App\Theming\Assets\ThemePackageSnapshot;
use App\Theming\Catalog\ThemeCatalog;
use App\Theming\Distribution\CommitClient;
use App\Theming\Distribution\ThemeStorage;
use App\Theming\Manifest\TomlManifest;
use App\Theming\Presentation\ThemeMediaCache;
use App\Theming\Presentation\ThemePresentationCache;
use App\Theming\ThemeRegistry;
use App\Theming\ThemeValidator;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\Concerns\ThemePackages;
use Tests\TestCase;

final class ThemePresentationCacheTest extends TestCase
{
    use ThemePackages;

    private string $root;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->root = storage_path('framework/testing/presentation-cache-'.bin2hex(random_bytes(8)));
        config(['theming.path' => $this->root]);
        Http::preventStrayRequests();
    }

    #[\Override]
    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_catalog_images_are_local_offline_and_reused_until_revision_or_media_changes(): void
    {
        $files = $this->presentableFiles('example');
        $entry = [...$this->entry('example'), 'files' => CommitClient::hashes($files)];
        $this->fakePresentableCatalog($entry, $files);
        $catalog = app(ThemeCatalog::class);
        $catalog->refresh();
        $cache = app(ThemePresentationCache::class);
        $presentation = $cache->catalog($entry);
        $this->assertSame('<h1>Package one</h1>', trim($presentation['readmes']['en']));
        $url = $presentation['gallery'][0]['url'];
        $this->assertStringStartsWith('/theme-presentation-media/', $url);
        $this->assertStringNotContainsString('data:', $url);
        $this
            ->get($url)
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Type', 'image/png')
            ->assertContent($this->png());
        $this->assertArrayNotHasKey('example', app(ThemeRegistry::class)->withFaulty());

        $state = app(ThemeStorage::class)->readJson('catalog');
        foreach ($state['catalog']['entries'] as &$cachedEntry) {
            if ($cachedEntry['slug'] !== 'example') {
                continue;
            }

            $cachedEntry['metadata']['presentation_revision'] = 0;
        }
        unset($cachedEntry);
        app(ThemeStorage::class)->writeJson('catalog', $state);
        $this->fakePresentableCatalog($entry, $files);
        $catalog->refresh();
        Http::assertSentCount(4);
        $this->fakePresentableCatalog($entry, $files);
        $catalog->refresh();
        Http::assertSentCount(3);
        Http::swap(new Factory);
        Http::preventStrayRequests();
        $this->assertSame($presentation, $cache->catalog($entry));
        $this->get($url)->assertOk();
        Http::assertNothingSent();
    }

    public function test_catalog_identity_never_falls_back_to_another_version_or_commit(): void
    {
        $cache = app(ThemePresentationCache::class);
        $files = $this->presentableFiles('example');
        $entry = [...$this->entry('example'), 'files' => CommitClient::hashes($files)];
        $cache->storeCatalog($entry, $files, TomlManifest::decode($files['theme.toml']));
        $this->assertNull($cache->catalog([...$entry, 'commit' => str_repeat('b', 40)]));
        $this->assertNull($cache->catalog([...$entry, 'theme_version' => 2]));
        $this->assertNull($cache->catalog([...$entry, 'repository_url' => 'https://github.com/other/example']));
    }

    public function test_installed_snapshot_changes_replace_only_the_matching_local_presentation(): void
    {
        $files = $this->presentableFiles('local');
        $this->putPackage($this->root, 'local', $files);
        $cache = app(ThemePresentationCache::class);
        $first = $cache->installed(new ThemeValidator()->validate($this->root.'/local'));
        file_put_contents($this->root.'/local/README.md', '# Local edit');
        $second = $cache->installed(new ThemeValidator()->validate($this->root.'/local'));
        $this->assertNotSame($first['identity']['snapshot'], $second['identity']['snapshot']);
        $this->assertStringContainsString('Local edit', $second['readmes']['en']);
        $this->assertStringNotContainsString('Package one', $second['readmes']['en']);
        $this->assertSame(
            ThemePackageSnapshot::capture($this->root.'/local')->revision,
            $second['identity']['snapshot'],
        );
        Http::assertNothingSent();
    }

    public function test_budget_failure_keeps_old_record_and_image_without_half_published_references(): void
    {
        $media = app(ThemeMediaCache::class);
        config(['theming.presentation_media_max_bytes' => strlen($this->png())]);
        $first = $media->publish('repository:https://github.com/example/theme', fn ($url): array => ['avatar_url' => $url(
            'avatar.png',
            $this->png(),
            'image/png',
        )]);
        try {
            $media->publish('repository:https://github.com/example/theme', fn ($url): array => ['avatar_url' => $url(
                'avatar.gif',
                $this->gif(),
                'image/gif',
            )]);
            $this->fail('Expected capacity rejection.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('budget', $exception->getMessage());
        }
        $this->assertSame($first, $media->record('repository:https://github.com/example/theme'));
        $this->get($first['avatar_url'])->assertOk()->assertContent($this->png());
        $this->assertCount(1, glob($this->root.'/.madlink/presentation-media/*'));
    }

    public function test_interrupted_extraction_publishes_neither_media_nor_record(): void
    {
        $media = app(ThemeMediaCache::class);
        try {
            $media->publish('catalog:broken', function ($url): never {
                $url('image.png', $this->png(), 'image/png');
                throw new RuntimeException('Interrupted rendering.');
            });
            $this->fail('Expected interrupted extraction.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Interrupted rendering.', $exception->getMessage());
        }
        $this->assertNull($media->record('catalog:broken'));
        $this->assertSame([], glob($this->root.'/.madlink/presentation-media/*') ?: []);
    }

    public function test_missing_cached_image_invalidates_presentation_and_refresh_repairs_it(): void
    {
        $files = $this->presentableFiles('example');
        $entry = [...$this->entry('example'), 'files' => CommitClient::hashes($files)];
        $this->fakePresentableCatalog($entry, $files);
        app(ThemeCatalog::class)->refresh();
        $cache = app(ThemePresentationCache::class);
        $presentation = $cache->catalog($entry);
        $path = $this->root.'/.madlink/presentation-media/'.basename($presentation['gallery'][0]['url']);
        unlink($path);
        $this->assertNull($cache->catalog($entry));
        $this->fakePresentableCatalog($entry, $files);
        app(ThemeCatalog::class)->refresh();
        Http::assertSentCount(4);
        $this->get($cache->catalog($entry)['gallery'][0]['url'])->assertOk();
        file_put_contents($path, 'Corrupt cached image');
        $this->assertNull($cache->catalog($entry));
        $this->fakePresentableCatalog($entry, $files);
        app(ThemeCatalog::class)->refresh();
        Http::assertSentCount(4);
        $this->get($cache->catalog($entry)['gallery'][0]['url'])->assertOk()->assertContent($this->png());
    }

    public function test_cleanup_retains_repository_and_current_installed_images_but_removes_withdrawn_catalog_media(): void
    {
        $media = app(ThemeMediaCache::class);
        $avatar = $media->publish('repository:https://github.com/example/theme', fn ($url): array => ['avatar_url' => $url(
            'avatar.gif',
            $this->gif(),
            'image/gif',
        )]);
        $files = $this->presentableFiles('example');
        $entry = [...$this->entry('example'), 'files' => CommitClient::hashes($files)];
        $cache = app(ThemePresentationCache::class);
        $catalog = $cache->storeCatalog($entry, $files, TomlManifest::decode($files['theme.toml']));
        $this->putPackage($this->root, 'local', $this->presentableFiles('local'));
        $installed = $cache->installed(new ThemeValidator()->validate($this->root.'/local'));
        $heldResponse = $this->get($catalog['gallery'][0]['url']);
        $cache->retainCatalog([]);
        $this->assertNull($cache->catalog($entry));
        $this->get($avatar['avatar_url'])->assertOk();
        $this->get($installed['gallery'][0]['url'])->assertOk();
        File::deleteDirectory($this->root.'/local');
        $cache->retainCatalog([]);
        $this->get($installed['gallery'][0]['url'])->assertNotFound();
        $this->get($avatar['avatar_url'])->assertOk();
        $heldResponse->assertContent($this->png());
    }

    public function test_media_endpoint_rejects_tampered_or_linked_cache_bytes(): void
    {
        $media = app(ThemeMediaCache::class);
        $value = $media->publish('catalog:example', fn ($url): array => ['url' => $url(
            'image.png',
            $this->png(),
            'image/png',
        )]);
        $path = $this->root.'/.madlink/presentation-media/'.basename($value['url']);
        file_put_contents($path, '<script>bad</script>');
        $this->get($value['url'])->assertNotFound();
        unlink($path);
        symlink($this->root.'/.madlink/presentation-cache.json', $path);
        $this->get($value['url'])->assertNotFound();
    }

    public function test_cleanup_waits_for_a_concurrent_reader_and_cannot_change_its_response_bytes(): void
    {
        $this->assertTrue(function_exists('pcntl_fork'));
        $media = app(ThemeMediaCache::class);
        $value = $media->publish('catalog:concurrent', fn ($url): array => ['url' => $url(
            'image.png',
            $this->png(),
            'image/png',
        )]);
        $pid = pcntl_fork();
        $this->assertNotSame(-1, $pid);
        if ($pid === 0) {
            try {
                $this->awaitFile('cleanup-start');
                file_put_contents($this->root.'/cleanup-attempted', 'ready');
                $media->forgetExcept('catalog:', []);
                file_put_contents($this->root.'/cleanup-done', 'done');
                exit(0);
            } catch (\Throwable) {
                exit(1);
            }
        }
        try {
            $held = app(ThemeStorage::class)->locked(function () use ($media, $value) {
                $response = $media->response(basename($value['url']));
                file_put_contents($this->root.'/cleanup-start', 'go');
                $this->awaitFile('cleanup-attempted');
                usleep(50_000);
                $this->assertFileDoesNotExist($this->root.'/cleanup-done');

                return $response;
            }, 'presentation');
            $this->awaitFile('cleanup-done');
            pcntl_waitpid($pid, $status);
            $this->assertSame(0, pcntl_wexitstatus($status));
            $this->get($value['url'])->assertNotFound();
            $this->assertSame($this->png(), $held->getContent());
        } finally {
            if (pcntl_waitpid($pid, $status, WNOHANG) === 0) {
                posix_kill($pid, SIGTERM);
                pcntl_waitpid($pid, $status);
            }
        }
    }

    public function test_failed_revision_refresh_keeps_last_matching_metadata_and_presentation(): void
    {
        $files = $this->presentableFiles('example');
        $entry = [...$this->entry('example'), 'files' => CommitClient::hashes($files)];
        $this->fakePresentableCatalog($entry, $files);
        $catalog = app(ThemeCatalog::class);
        $catalog->refresh();
        $before = app(ThemePresentationCache::class)->catalog($entry);
        $state = app(ThemeStorage::class)->readJson('catalog');
        foreach ($state['catalog']['entries'] as &$cachedEntry) {
            if ($cachedEntry['slug'] !== 'example') {
                continue;
            }

            $cachedEntry['metadata']['presentation_revision'] = 0;
        }
        unset($cachedEntry);
        app(ThemeStorage::class)->writeJson('catalog', $state);
        $this->fakePresentableCatalog($entry, $files);
        config(['theming.presentation_media_max_bytes' => 1]);
        $result = $catalog->refresh();
        $saved = array_find($result['catalog']['entries'], fn ($candidate): bool => $candidate['slug'] === 'example');
        $this->assertSame(0, $saved['metadata']['presentation_revision']);
        $this->assertNotNull($saved['download_error']);
        $this->assertSame($before, app(ThemePresentationCache::class)->catalog($entry));
        $this->get($before['gallery'][0]['url'])->assertOk();
    }

    public function test_renderer_revision_upgrade_preserves_exact_previous_presentation_until_success(): void
    {
        $files = $this->presentableFiles('example');
        $entry = [...$this->entry('example'), 'files' => CommitClient::hashes($files)];
        $this->fakePresentableCatalog($entry, $files);
        $catalog = app(ThemeCatalog::class);
        $catalog->refresh();
        $cache = app(ThemePresentationCache::class);
        $media = app(ThemeMediaCache::class);
        $before = $cache->catalog($entry);
        $before['revision'] = 0;
        $oldOwner =
            'catalog:'
            .hash('sha256', json_encode([
                $entry['repository_url'],
                $entry['slug'],
                $entry['theme_version'],
                $entry['commit'],
                0,
            ], JSON_THROW_ON_ERROR));
        $media->publish($oldOwner, function ($url) use ($before): array {
            $url('screen.png', $this->png(), 'image/png');

            return $before;
        });
        $media->forgetExcept('catalog:', [$oldOwner]);
        $this->assertNull($cache->catalog($entry, currentRevisionOnly: true));
        $this->assertSame($before, $cache->catalog($entry));
        $this->fakePresentableCatalog($entry, $files);
        config(['theming.presentation_media_max_bytes' => 1]);
        $catalog->refresh();
        Http::swap(new Factory);
        Http::preventStrayRequests();
        $this->assertSame($before, $cache->catalog($entry));
        $this->assertNotNull($media->record($oldOwner));
        $this->get($before['gallery'][0]['url'])->assertOk()->assertContent($this->png());
        $this->assertNull($cache->catalog([...$entry, 'theme_version' => 2]));
        $this->assertNull($cache->catalog([...$entry, 'commit' => str_repeat('b', 40)]));
        $this->assertNull($cache->catalog([...$entry, 'repository_url' => 'https://github.com/other/example']));
        Http::assertNothingSent();
        config(['theming.presentation_media_max_bytes' => 512 * 1024 * 1024]);
        $this->fakePresentableCatalog($entry, $files);
        $catalog->refresh();
        Http::assertSent(
            fn ($request): bool => (
                $request->url()
                === 'https://codeload.github.com/'
                .substr($entry['repository_url'], strlen('https://github.com/'))
                .'/tar.gz/'
                .$entry['commit']
            ),
        );
        $this->assertSame(\App\Theming\Presentation\ThemePresentation::REVISION, $cache->catalog($entry)['revision']);
        $this->assertNull($media->record($oldOwner));
        $this->get($before['gallery'][0]['url'])->assertOk();
    }

    public function test_installed_revision_failure_keeps_only_the_same_snapshot_presentation(): void
    {
        $this->putPackage($this->root, 'local', $this->presentableFiles('local'));
        $cache = app(ThemePresentationCache::class);
        $validator = new ThemeValidator;
        $before = $cache->installed($validator->validate($this->root.'/local'));
        $before['revision'] = 0;
        app(ThemeMediaCache::class)->publish('installed:local', function ($url) use ($before): array {
            $url('screen.png', $this->png(), 'image/png');

            return $before;
        });
        config(['theming.presentation_media_max_bytes' => 1]);
        $this->assertSame($before, $cache->installed($validator->validate($this->root.'/local')));
        $this->get($before['gallery'][0]['url'])->assertOk();
        file_put_contents($this->root.'/local/README.md', '# Changed snapshot');
        $this->assertNull($cache->installed($validator->validate($this->root.'/local')));
        Http::assertNothingSent();
    }

    private function awaitFile(string $name): void
    {
        $deadline = microtime(true) + 3;
        do {
            clearstatcache(true, $this->root.'/'.$name);
            if (is_file($this->root.'/'.$name)) {
                return;
            }
            usleep(10_000);
        } while (microtime(true) < $deadline);
        throw new RuntimeException('Concurrent cache operation timed out: '.$name);
    }

    private function presentableFiles(string $slug): array
    {
        $files = $this->packageFiles($slug);
        $manifest = TomlManifest::decode($files['theme.toml']);
        $manifest->screenshots = ['screen.png'];
        $manifest->tags = ['Modern'];
        $manifest->summary = (object) ['en' => 'Package summary'];
        $files['theme.toml'] = TomlManifest::encode($manifest);

        return [...$files, 'README.md' => '# Package one', 'screen.png' => $this->png()];
    }

    private function fakePresentableCatalog(array $entry, array $files): void
    {
        $responses = $this->catalogResponses([$this->entry($entry['slug'], $entry['theme_version'])]);
        $repository = substr($entry['repository_url'], strlen('https://github.com/'));
        $tree = [];
        foreach ($files as $path => $bytes) {
            $tree[] = [
                'path' => $path,
                'mode' => '100644',
                'type' => 'blob',
                'sha' => $entry['files'][$path],
                'size' => strlen($bytes),
            ];
        }
        $responses['https://api.github.com/repos/'
            .$repository
            .'/git/trees/'
            .$entry['commit']
            .'?recursive=1'] = Http::response(['truncated' => false, 'tree' => $tree]);
        $responses['https://codeload.github.com/'
            .$repository
            .'/tar.gz/'
            .$entry['commit']] = Http::response($this->archive(basename($repository).'-'.$entry['commit'], $files));
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake($responses);
    }

    private function png(): string
    {
        return base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/i9sAAAAASUVORK5CYII=',
        );
    }

    private function gif(): string
    {
        return base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
    }
}
