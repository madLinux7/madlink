<?php

declare(strict_types=1);

namespace Tests\Feature\Theming;

use App\Models\User;
use App\Services\ThemeUpdateService;
use App\Theming\Catalog\ThemeCatalog;
use App\Theming\Distribution\ThemeInstaller;
use App\Theming\Distribution\ThemeStorage;
use App\Theming\Distribution\ThemeUpdateState;
use ErrorException;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\RefreshDatabase;
use Tests\Concerns\ThemePackages;
use Tests\TestCase;

final class ThemeUpdateTest extends TestCase
{
    use RefreshDatabase;
    use ThemePackages;

    public function test_install_update_and_local_change_confirmation(): void
    {
        $root = storage_path('framework/testing/update-'.bin2hex(random_bytes(8)));
        config(['theming.path' => $root, 'theming.update_apply_mode' => 'manual']);
        try {
            $this->fakeCatalog([$this->entry('example', 1)]);
            app(ThemeCatalog::class)->refresh();
            app(ThemeInstaller::class)->install('example', 1, str_repeat('a', 40));
            file_put_contents($root.'/example/old.txt', 'old');
            $this->fakeCatalog([$this->entry('example', 1), $this->entry('example', 2)]);
            $service = app(ThemeUpdateService::class);
            $state = $service->search();
            $candidate = $state['candidates'][0];
            $this->assertSame('local_changes', $candidate['reason']);
            $actor = User::factory()->superadmin()->create();
            $target = [...$candidate, 'theme_version' => 2];
            $result = $service->apply([$target], $actor);
            $this->assertSame('skipped', $result['state']['results'][0]['status']);
            $result = $service->apply([$target], $actor, true);
            $this->assertSame('updated', $result['state']['results'][0]['status']);
            $this->assertFileDoesNotExist($root.'/example/old.txt');
            $this->assertSame(2, app(ThemeStorage::class)->readJson('installed-example')['theme_version']);
            $this->assertSame([], $result['candidates']);
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_auto_applies_intact_packages_but_rejects_stale_snapshot_confirmation(): void
    {
        $root = storage_path('framework/testing/update-'.bin2hex(random_bytes(8)));
        config(['theming.path' => $root, 'theming.update_apply_mode' => 'manual']);
        try {
            $this->fakeCatalog([$this->entry('example', 1)]);
            app(ThemeCatalog::class)->refresh();
            app(ThemeInstaller::class)->install('example', 1, str_repeat('a', 40));
            $this->fakeCatalog([$this->entry('example', 1), $this->entry('example', 2)]);
            $service = app(ThemeUpdateService::class);
            $candidate = $service->search()['candidates'][0];
            file_put_contents($root.'/example/custom', 'changed');
            $actor = User::factory()->superadmin()->create();
            $result = $service->apply([[...$candidate, 'theme_version' => 2]], $actor, true);
            $this->assertSame('target_changed', $result['state']['results'][0]['code']);
            $this->assertSame(1, app(ThemeStorage::class)->readJson('installed-example')['theme_version']);
            unlink($root.'/example/custom');
            config(['theming.update_apply_mode' => 'auto']);
            $result = $service->search();
            $this->assertSame('updated', $result['state']['results'][0]['status']);
            $this->assertSame(2, app(ThemeStorage::class)->readJson('installed-example')['theme_version']);
            $result = $service->apply([[...$candidate, 'theme_version' => 2]], $actor);
            $this->assertSame('already_current', $result['state']['results'][0]['code']);
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_failed_search_preserves_packages_and_previous_success(): void
    {
        $root = storage_path('framework/testing/update-'.bin2hex(random_bytes(8)));
        config(['theming.path' => $root, 'theming.update_apply_mode' => 'manual']);
        try {
            $this->fakeCatalog([$this->entry('example', 1)]);
            $service = app(ThemeUpdateService::class);
            $successful = $service->search();
            app(ThemeInstaller::class)->install('example', 1, str_repeat('a', 40));
            Http::swap(new Factory);
            Http::fake(['*' => Http::response('', 503)]);
            try {
                $service->search();
                $this->fail('Expected failed catalog request.');
            } catch (RuntimeException) {
            }
            $state = $service->status();
            $this->assertSame($successful['state']['last_success_at'], $state['state']['last_success_at']);
            $this->assertSame('failed', $state['state']['status']);
            $this->assertSame(1, app(ThemeStorage::class)->readJson('installed-example')['theme_version']);
            $this->assertFileExists($root.'/example/theme.toml');
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_latest_incompatible_candidate_is_not_replaced_by_older_version(): void
    {
        $root = storage_path('framework/testing/update-'.bin2hex(random_bytes(8)));
        config(['theming.path' => $root]);
        try {
            $this->fakeCatalog([$this->entry('example', 1)]);
            app(ThemeCatalog::class)->refresh();
            app(ThemeInstaller::class)->install('example', 1, str_repeat('a', 40));
            $this->fakeCatalog([$this->entry('example', 1), $this->entry('example', 2), $this->entry('example', 3)]);
            app(ThemeCatalog::class)->refresh();
            $storage = app(ThemeStorage::class);
            $state = $storage->readJson('catalog');
            foreach ($state['catalog']['entries'] as &$entry) {
                if ($entry['slug'] === 'example' && $entry['theme_version'] === 3) {
                    $entry['metadata']['madlink_min_version'] = '99.0.0';
                }
            } unset($entry);
            $storage->writeJson('catalog', $state);
            $candidate = app(ThemeUpdateService::class)->status()['candidates'][0];
            $this->assertSame(3, $candidate['target_version']);
            $this->assertFalse($candidate['can_apply']);
            $this->assertSame('incompatible', $candidate['reason']);
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_failed_attempt_preserves_last_success_and_interrupted_run_is_visible(): void
    {
        $root = storage_path('framework/testing/update-'.bin2hex(random_bytes(8)));
        try {
            $state = new ThemeUpdateState(new ThemeStorage($root));
            $state->begin('first', 'manual');
            $state->finish('first', true, 'abc', []);
            $success = $state->read()['last_success_at'];
            $state->begin('second', 'manual');
            $this->assertSame('interrupted', $state->read()['status']);
            $state->finish('second', false, null, []);
            $this->assertSame($success, (new ThemeUpdateState(new ThemeStorage($root)))->read()['last_success_at']);
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_offline_candidates_use_installation_origin_and_block_missing_inventory(): void
    {
        $root = storage_path('framework/testing/update-'.bin2hex(random_bytes(8)));
        config(['theming.path' => $root]);
        try {
            $this->fakeCatalog([$this->entry('example', 1)]);
            app(ThemeCatalog::class)->refresh();
            app(ThemeInstaller::class)->install('example', 1, str_repeat('a', 40));
            $this->putPackage($root, 'local-only');
            $manifest = $root.'/example/theme.toml';
            file_put_contents($manifest, str_replace('example/example', 'other/forged', file_get_contents($manifest)));
            $this->fakeCatalog([$this->entry('example', 1), $this->entry('example', 2)]);
            app(ThemeCatalog::class)->refresh();
            Http::swap(new Factory);
            Http::preventStrayRequests();
            $service = app(ThemeUpdateService::class);
            $candidates = $service->status()['candidates'];
            $this->assertCount(1, $candidates);
            $this->assertSame('example', $candidates[0]['slug']);
            $this->assertSame(2, $candidates[0]['target_version']);
            $this->assertSame('local_changes', $candidates[0]['reason']);
            $storage = app(ThemeStorage::class);
            $catalog = $storage->readJson('catalog');
            foreach ($catalog['catalog']['entries'] as &$entry) {
                if ($entry['slug'] === 'example' && $entry['theme_version'] === 2) {
                    $entry['files'] = null;
                    $entry['download_error'] = 'unavailable';
                }
            }
            unset($entry);
            $storage->writeJson('catalog', $catalog);
            $candidate = $service->status()['candidates'][0];
            $this->assertFalse($candidate['can_apply']);
            $this->assertSame('metadata_unavailable', $candidate['reason']);
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_signal_failure_restores_old_package_and_retains_recoverable_journal(): void
    {
        $root = storage_path('framework/testing/update-'.bin2hex(random_bytes(8)));
        config(['theming.path' => $root]);
        try {
            $this->fakeCatalog([$this->entry('example', 1)]);
            app(ThemeCatalog::class)->refresh();
            $installer = app(ThemeInstaller::class);
            $installer->install('example', 1, str_repeat('a', 40));
            $storage = app(ThemeStorage::class);
            $previous = $storage->readJson('installed-example');
            $this->fakeCatalog([$this->entry('example', 1), $this->entry('example', 2)]);
            app(ThemeCatalog::class)->refresh();
            $candidate = app(ThemeUpdateService::class)->status()['candidates'][0];
            $generation = $storage->internal().'/generation.json';
            unlink($generation);
            mkdir($generation);
            set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
                throw new ErrorException($message, 0, $severity, $file, $line);
            });
            try {
                $installer->update('example', 2, str_repeat('a', 40), $candidate['fingerprint'], false);
                $this->fail('Expected a generation write failure.');
            } catch (ErrorException|RuntimeException) {
            } finally {
                restore_error_handler();
            }
            $this->assertSame($previous, $storage->readJson('installed-example'));
            $this->assertStringContainsString('theme_version = 1', file_get_contents($root.'/example/theme.toml'));
            $this->assertCount(1, glob($storage->internal().'/update-journal-*.json'));
            rmdir($generation);
            $storage->locked(static fn () => null);
            $this->assertSame([], glob($storage->internal().'/update-journal-*.json'));
            $this->assertSame($previous, $storage->readJson('installed-example'));
            $this->assertNotNull($storage->generation());
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_actor_deactivated_during_package_download_cannot_activate_update(): void
    {
        $root = storage_path('framework/testing/update-'.bin2hex(random_bytes(8)));
        config(['theming.path' => $root, 'theming.update_apply_mode' => 'manual']);
        try {
            $this->fakeCatalog([$this->entry('example', 1)]);
            app(ThemeCatalog::class)->refresh();
            app(ThemeInstaller::class)->install('example', 1, str_repeat('a', 40));
            $entries = [$this->entry('example', 1), $this->entry('example', 2)];
            $this->fakeCatalog($entries);
            $service = app(ThemeUpdateService::class);
            $candidate = $service->search()['candidates'][0];
            $actor = User::factory()->superadmin()->create();
            $responses = $this->catalogResponses($entries);
            Http::swap(new Factory);
            Http::preventStrayRequests();
            Http::fake(function (Request $request) use ($actor, $responses): PromiseInterface {
                if (str_ends_with($request->url(), '/tar.gz/'.sha1('example:2'))) {
                    User::query()->whereKey($actor->id)->update(['is_active' => false]);
                }

                return $responses[$request->url()] ?? Http::response('', 404);
            });
            try {
                $this->app->make(ThemeInstaller::class)->update('example', 2, str_repeat('a', 40), $candidate['fingerprint'], false, $actor);
                $this->fail('Expected revoked update authorization.');
            } catch (AuthorizationException) {
            }
            $this->assertFalse($actor->fresh()->is_active);
            $this->assertSame(1, app(ThemeStorage::class)->readJson('installed-example')['theme_version']);
            $this->assertStringContainsString('theme_version = 1', file_get_contents($root.'/example/theme.toml'));
        } finally {
            File::deleteDirectory($root);
        }
    }

    public static function downloadChanges(): iterable
    {
        yield 'package changed' => ['snapshot', 'snapshot_changed'];
        yield 'catalog pin changed' => ['catalog', 'target_changed'];
    }

    #[DataProvider('downloadChanges')]
    public function test_changes_during_download_prevent_activation(string $change, string $expectedCode): void
    {
        $root = storage_path('framework/testing/update-'.bin2hex(random_bytes(8)));
        config(['theming.path' => $root, 'theming.update_apply_mode' => 'manual']);
        try {
            $this->fakeCatalog([$this->entry('example', 1)]);
            app(ThemeCatalog::class)->refresh();
            $installer = app(ThemeInstaller::class);
            $installer->install('example', 1, str_repeat('a', 40));
            $entries = [$this->entry('example', 1), $this->entry('example', 2)];
            $this->fakeCatalog($entries);
            $candidate = app(ThemeUpdateService::class)->search()['candidates'][0];
            $storage = app(ThemeStorage::class);
            $previous = $storage->readJson('installed-example');
            $responses = $this->catalogResponses($entries);
            Http::swap(new Factory);
            Http::preventStrayRequests();
            Http::fake(function (Request $request) use ($change, $root, $storage, $responses): PromiseInterface {
                if (str_ends_with($request->url(), '/tar.gz/'.sha1('example:2'))) {
                    if ($change === 'snapshot') {
                        file_put_contents($root.'/example/late-change.txt', 'preserve this edit');
                    } else {
                        $catalog = $storage->readJson('catalog');
                        $catalog['source_commit'] = str_repeat('b', 40);
                        $storage->writeJson('catalog', $catalog);
                    }
                }

                return $responses[$request->url()] ?? Http::response('', 404);
            });
            try {
                $installer->update('example', 2, str_repeat('a', 40), $candidate['fingerprint'], true);
                $this->fail('Expected changed activation precondition.');
            } catch (RuntimeException $exception) {
                $this->assertSame($expectedCode, $exception->getMessage());
            }
            $this->assertSame($previous, $storage->readJson('installed-example'));
            $this->assertStringContainsString('theme_version = 1', file_get_contents($root.'/example/theme.toml'));
            $this->assertSame([], glob($storage->internal().'/update-journal-*.json'));
            if ($change === 'snapshot') {
                $this->assertSame('preserve this edit', file_get_contents($root.'/example/late-change.txt'));
            }
        } finally {
            File::deleteDirectory($root);
        }
    }
}
