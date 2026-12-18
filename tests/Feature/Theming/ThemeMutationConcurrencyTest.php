<?php

declare(strict_types=1);

namespace Tests\Feature\Theming;

use App\Http\Controllers\PageViewController;
use App\Models\Page;
use App\Models\User;
use App\Services\PageContentSaveService;
use App\Services\PagePreviewRenderer;
use App\Services\PageViewDataService;
use App\Services\ThemeMarketplaceService;
use App\Theming\Assets\ThemeAssetDelivery;
use App\Theming\Assets\ThemePackage;
use App\Theming\Catalog\ThemeVerification;
use App\Theming\Distribution\ThemeStorage;
use App\Theming\ThemeDevelopment;
use App\Theming\ThemeRegistry;
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Override;
use PDO;
use RuntimeException;
use Tests\Concerns\RefreshDatabase;
use Tests\Concerns\ThemePackages;
use Tests\TestCase;
use Throwable;

final class ThemeMutationConcurrencyTest extends TestCase
{
    use RefreshDatabase;
    use ThemePackages;

    private string $root;

    /** @var list<int> */
    private array $children = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(\function_exists('pcntl_fork'), 'Real concurrency checks require pcntl.');
        $this->root = storage_path('framework/testing/theme-concurrency-'.bin2hex(random_bytes(8)));
        File::ensureDirectoryExists($this->root);
        config(['theming.path' => $this->root]);
        $this->app->instance(ThemeRegistry::class, new ThemeRegistry($this->root, watch: false));
    }

    #[Override]
    protected function tearDown(): void
    {
        foreach ($this->children as $pid) {
            if (pcntl_waitpid($pid, $status, WNOHANG) !== 0) {
                continue;
            }

            posix_kill($pid, SIGTERM);
            pcntl_waitpid($pid, $status);
        }
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_workers_can_initialize_shared_metadata_directories_concurrently(): void
    {
        foreach (range(1, 8) as $worker) {
            $this->fork('initialize-'.$worker, function (): array {
                $this->awaitFile('initialize-start');
                foreach (range(1, 20) as $round) {
                    $storage = new ThemeStorage($this->root.'/initialize-'.$round);
                    $storage->internal();
                }

                return ['status' => 'initialized'];
            });
        }
        file_put_contents($this->root.'/initialize-start', 'go');
        foreach (range(1, 8) as $worker) {
            $this->assertSame(['status' => 'initialized'], $this->childResult('initialize-'.$worker));
        }
        $this->reap();
    }

    public function test_two_processes_hold_the_shared_lock_at_once(): void
    {
        $storage = new ThemeStorage($this->root);
        $this->holdInChild('first-reader', $storage, shared: true);
        $this->fork('second-reader', fn (): array => $storage->locked(
            fn (): array => ['status' => 'read'],
            timeout: 0,
            shared: true,
        ));

        $this->assertSame(['status' => 'read'], $this->childResult('second-reader'));
        file_put_contents($this->root.'/release-first-reader', 'go');
        $this->assertSame(['status' => 'held'], $this->childResult('first-reader'));
        $this->reap();
    }

    public function test_exclusive_and_shared_holders_wait_for_each_other(): void
    {
        $storage = new ThemeStorage($this->root);
        foreach ([[false, true], [true, false]] as $round => [$holderShared, $waiterShared]) {
            $this->holdInChild('holder-'.$round, $storage, $holderShared);
            $this->fork('waiter-'.$round, function () use ($storage, $round, $waiterShared): array {
                file_put_contents($this->root.'/waiting-'.$round, 'ready');

                return $storage->locked(fn (): array => ['status' => 'acquired'], shared: $waiterShared);
            });
            $this->awaitFile('waiting-'.$round);
            usleep(200_000);
            $this->assertFileDoesNotExist($this->root.'/waiter-'.$round.'.result');
            file_put_contents($this->root.'/release-holder-'.$round, 'go');
            $this->assertSame(['status' => 'held'], $this->childResult('holder-'.$round));
            $this->assertSame(['status' => 'acquired'], $this->childResult('waiter-'.$round));
        }
        $this->reap();
    }

    public function test_an_exclusive_request_inside_a_shared_lock_throws_and_the_reverse_runs(): void
    {
        $storage = new ThemeStorage($this->root);

        $this->assertSame('nested', $storage->locked(
            fn (): string => $storage->locked(fn (): string => 'nested', shared: true),
        ));
        $this->expectExceptionMessage('An exclusive theme lock cannot be taken inside a shared one.');
        $storage->locked(fn (): string => $storage->locked(fn (): string => 'upgraded'), shared: true);
    }

    public function test_a_waiting_writer_gets_the_lock_while_readers_keep_arriving(): void
    {
        $storage = new ThemeStorage($this->root);
        foreach ([1, 2] as $reader) {
            $this->fork('reader-'.$reader, function () use ($storage, $reader): array {
                usleep(($reader - 1) * 50_000);
                $rounds = 0;
                while (! is_file($this->root.'/stop-readers')) {
                    $storage->locked(function () use ($reader): void {
                        file_put_contents($this->root.'/reading-'.$reader, 'ready');
                        usleep(100_000);
                    }, timeout: 10, shared: true);
                    $rounds++;
                }

                return ['status' => 'stopped', 'rounds' => $rounds];
            });
        }
        $this->awaitFile('reading-1');
        $this->awaitFile('reading-2');

        $acquired = $storage->locked(fn (): string => 'acquired', timeout: 3);

        file_put_contents($this->root.'/stop-readers', 'go');
        $this->assertSame('acquired', $acquired);
        foreach ([1, 2] as $reader) {
            $this->assertSame('stopped', $this->childResult('reader-'.$reader)['status']);
        }
        $this->reap();
    }

    public function test_the_gate_is_free_again_after_a_writer_times_out(): void
    {
        $storage = new ThemeStorage($this->root);
        $this->holdInChild('reader', $storage, shared: true);

        try {
            $storage->locked(fn (): null => null, timeout: 0.2);
            $this->fail('The writer acquired the lock while a reader held it.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Timed out waiting for another theme operation.', $exception->getMessage());
        }
        $this->fork('late-reader', fn (): array => $storage->locked(
            fn (): array => ['status' => 'read'],
            timeout: 0,
            shared: true,
        ));

        $this->assertSame(['status' => 'read'], $this->childResult('late-reader'));
        file_put_contents($this->root.'/release-reader', 'go');
        $this->assertSame(['status' => 'held'], $this->childResult('reader'));
        $this->reap();
    }

    public function test_public_reads_finish_while_another_process_holds_the_shared_lock(): void
    {
        $this->putPackage($this->root, 'example', [...$this->packageFiles('example'), 'assets/theme.css' => '.asset {}']);
        $actor = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $actor->id, 'theme' => 'example', 'is_published' => true]);
        $registry = app(ThemeRegistry::class);
        $revision = $registry->get('example')->revision;
        $request = Request::create('/'.$page->slug);
        $request->setUserResolver(fn (): User => $actor);
        $this->holdInChild('reader', new ThemeStorage($this->root), shared: true);

        $this->assertSame(200, app(PageViewController::class)->show($request, $page->slug)->getStatusCode());
        $this->assertSame(
            200,
            app(ThemeAssetDelivery::class)->response('example', $revision, 'assets/theme.css')->getStatusCode(),
        );
        $this->assertStringContainsString(
            'madlink-example',
            app(PagePreviewRenderer::class)->render($request, $page, ['page' => []]),
        );

        file_put_contents($this->root.'/release-reader', 'go');
        $this->assertSame(['status' => 'held'], $this->childResult('reader'));
        $this->reap();
    }

    public function test_two_concurrent_strict_eu_page_views_both_record(): void
    {
        $this->putPackage($this->root, 'example');
        $actor = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $actor->id, 'theme' => 'example', 'is_published' => true]);
        DB::table('global_settings')->updateOrInsert(['key' => 'strict_eu_compliance_mode'], ['value' => 'true']);
        $database = $this->cloneDatabase();
        new ThemeStorage($this->root)->internal();
        foreach ([1, 2] as $view) {
            $this->fork('view-'.$view, function () use ($database, $page, $view): array {
                $this->useDatabase($database);
                // Like a booted Octane worker, scan once before serving requests.
                app(ThemeRegistry::class)->get('example');
                file_put_contents($this->root.'/warm-'.$view, 'ready');
                $this->awaitFile('warm-'.(3 - $view));
                $waited = false;
                DB::listen(function (QueryExecuted $query) use ($view, &$waited): void {
                    if ($waited || ! str_contains($query->sql, 'from "links"')) {
                        return;
                    }
                    $waited = true;
                    // Both views are inside their theme lock before either records.
                    file_put_contents($this->root.'/inside-'.$view, 'ready');
                    $this->awaitFile('inside-'.(3 - $view));
                });
                $response = app(PageViewController::class)
                    ->show(Request::create('/'.$page->slug.'?utm_source=newsletter'), $page->slug);

                return ['status' => $response->getStatusCode()];
            });
        }

        foreach ([1, 2] as $view) {
            $this->assertSame(['status' => 200], $this->childResult('view-'.$view));
        }
        $this->reap();
        $pdo = new PDO('sqlite:'.$database);
        $this->assertSame(2, (int) $pdo->query('SELECT COUNT(*) FROM page_views')->fetchColumn());
        $this->assertSame(2, (int) $pdo->query('SELECT COUNT(*) FROM page_view_eu_attribution_receipts')->fetchColumn());
    }

    public function test_public_reads_proceed_while_a_save_writes(): void
    {
        $this->putPackage($this->root, 'example');
        $actor = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['owner_user_id' => $actor->id, 'theme' => 'example']);
        $database = $this->cloneDatabase();
        new ThemeStorage($this->root)->internal();
        $this->fork('save', function () use ($database, $actor, $page): array {
            $this->useDatabase($database);
            $paused = false;
            DB::listen(function (QueryExecuted $query) use (&$paused): void {
                if ($paused || ! str_starts_with($query->sql, 'update "pages"')) {
                    return;
                }
                $paused = true;
                file_put_contents($this->root.'/save-writing', 'ready');
                $this->awaitFile('release-save');
            });

            return $this->mutate(true, $page->id, $actor->id);
        });
        $this->awaitFile('save-writing');

        $read = new ThemeStorage($this->root)->locked(fn (): string => 'read', timeout: 0, shared: true);

        file_put_contents($this->root.'/release-save', 'go');
        $this->assertSame('read', $read);
        $this->assertSame(['status' => 'saved'], $this->childResult('save'));
        $this->reap();
    }

    public function test_an_uninstall_between_the_rescan_and_the_shared_section_fails_the_theme_check(): void
    {
        $this->putPackage($this->root, 'example');
        $actor = User::factory()->superadmin()->create();
        $registry = app(ThemeRegistry::class);
        $registry->scan();
        $this->fork('uninstall', fn (): array => $this->mutate(false, '', $actor->id));
        $this->assertSame(['status' => 'removed'], $this->childResult('uninstall'));
        $this->reap();

        try {
            $registry->locked(fn (): mixed => $registry->requireAvailable('example', 'design.theme'), shared: true);
            $this->fail('The theme check accepted a theme removed after the rescan.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('design.theme', $exception->errors());
        }
    }

    public function test_a_leftover_update_journal_is_recovered_before_a_reader_proceeds(): void
    {
        $id = str_repeat('a1', 12);
        $storage = new ThemeStorage($this->root);
        $this->putPackage($storage->internal(), 'backup-'.$id, $this->packageFiles('example'));
        $this->putPackage($this->root, 'example', $this->packageFiles('example', 2));
        $registry = app(ThemeRegistry::class);
        $this->assertSame(2, $registry->get('example')->themeVersion);
        file_put_contents($storage->internal().'/update-journal-'.$id.'.json', json_encode([
            'id' => $id,
            'slug' => 'example',
            'previous' => null,
            'committed' => false,
        ], JSON_THROW_ON_ERROR));

        $this->assertSame(1, $registry->get('example')->themeVersion);
        $this->assertFileDoesNotExist($storage->internal().'/update-journal-'.$id.'.json');
    }

    public function test_saved_assignment_wins_against_competing_removal(): void
    {
        $this->race(true);
    }

    public function test_removal_wins_against_competing_assignment_without_partial_save(): void
    {
        $this->race(false);
    }

    public function test_two_production_worker_processes_refresh_views_after_install_remove_and_reinstall(): void
    {
        $storage = new ThemeStorage($this->root);
        $storage->internal();
        foreach ([1, 2] as $worker) {
            $this->fork('worker-'.$worker, function () use ($worker): array {
                $registry = new ThemeRegistry($this->root, watch: false);
                foreach (range(0, 3) as $step) {
                    if ($step > 0) {
                        $this->awaitFile('generation-'.$step);
                    }
                    $theme = $registry->get('example');
                    $sample = $theme === null ? null : view($theme->viewName, ['page' => (object) [
                        'title' => 'Test',
                    ]])->render();
                    file_put_contents(
                        $this->root.'/sample-'.$worker.'-'.$step,
                        json_encode($sample, JSON_THROW_ON_ERROR),
                    );
                }

                return ['status' => 'observed'];
            });
        }
        foreach ([1, 2] as $worker) {
            $this->awaitFile('sample-'.$worker.'-0');
            $this->assertNull(json_decode(file_get_contents($this->root.'/sample-'.$worker.'-0'), true));
        }
        foreach ([1 => 'First install', 2 => null, 3 => 'Reinstalled with changed Blade'] as $step => $content) {
            $storage->locked(function () use ($storage, $content): void {
                if ($content === null) {
                    File::deleteDirectory($this->root.'/example');
                } else {
                    $files = $this->packageFiles('example');
                    $files['theme.blade.php'] = '<main class="madlink-page madlink-example">'.$content.'</main>';
                    $this->putPackage($this->root, 'example', $files);
                }
                $storage->signal();
            });
            file_put_contents($this->root.'/generation-'.$step, 'go');
            foreach ([1, 2] as $worker) {
                $this->awaitFile('sample-'.$worker.'-'.$step);
                $sample = json_decode(file_get_contents($this->root.'/sample-'.$worker.'-'.$step), true);
                if ($content === null) {
                    $this->assertNull($sample);
                } else {
                    $this->assertStringContainsString($content, $sample);
                }
            }
        }
        foreach ([1, 2] as $worker) {
            $this->assertSame(['status' => 'observed'], $this->childResult('worker-'.$worker));
        }
        $this->reap();
    }

    public function test_package_readers_wait_for_complete_activation_before_selecting_the_theme(): void
    {
        $this->putPackage($this->root, 'example');
        $actor = User::factory()->owner()->create();
        $page = Page::factory()->create([
            'owner_user_id' => $actor->id,
            'theme' => 'example',
            'is_published' => true,
        ]);
        $database = $this->cloneDatabase();
        $files = $this->packageFiles('example', 2);
        $files['theme.blade.php'] = '<main class="madlink-page madlink-example">Complete version two</main>';
        $files['assets/version.css'] = '.version-two {}';
        $this->putPackage($this->root.'/.next', 'example', $files);
        $revision = new ThemePackage()->revision($this->root.'/.next/example');
        $previous = app(ThemeRegistry::class)->get('example');
        $storage = new ThemeStorage($this->root);
        $storage->writeJson('installed-example', ['revision' => $revision]);
        $this->fork('activation', function () use ($storage): array {
            $storage->locked(function () use ($storage): void {
                rename($this->root.'/example', $this->root.'/.previous');
                file_put_contents($this->root.'/activation-gap', 'ready');
                $this->awaitFile('activate-complete');
                rename($this->root.'/.next/example', $this->root.'/example');
                $storage->signal();
            });

            return ['status' => 'activated'];
        });
        $this->awaitFile('activation-gap');
        $readers = ['registry', 'asset', 'verification', 'development', 'marketplace', 'page', 'preview', 'view-data'];
        foreach ($readers as $reader) {
            $this->fork('reader-'.$reader, function () use ($reader, $database, $actor, $page, $revision, $previous): array {
                $this->useDatabase($database);
                $request = Request::create('/'.$page->slug);
                $request->setUserResolver(fn (): User => User::findOrFail($actor->id));
                file_put_contents($this->root.'/attempt-'.$reader, 'ready');
                $result = match ($reader) {
                    'registry' => app(ThemeRegistry::class)->get('example')?->themeVersion,
                    'asset' => app(ThemeAssetDelivery::class)
                        ->response('example', $revision, 'assets/version.css')->getContent(),
                    'verification' => app(ThemeVerification::class)
                        ->status($previous)['locally_modified'],
                    'development' => app(ThemeDevelopment::class)->state('example')['revision'],
                    'marketplace' => app(ThemeMarketplaceService::class)
                        ->detail(User::findOrFail($actor->id), 'example')['installed']['theme_version'],
                    'page' => app(PageViewController::class)
                        ->show($request, $page->slug)->getContent(),
                    'preview' => app(PagePreviewRenderer::class)
                        ->render($request, Page::withoutGlobalScopes()->findOrFail($page->id), ['page' => []]),
                    'view-data' => app(PageViewDataService::class)
                        ->viewData($request, Page::withoutGlobalScopes()->findOrFail($page->id), collect(), false)['themeHtml'],
                };

                return ['status' => 'read', 'value' => $result];
            });
        }
        foreach ($readers as $reader) {
            $this->awaitFile('attempt-'.$reader);
        }
        usleep(200_000);
        foreach ($readers as $reader) {
            $this->assertFileDoesNotExist($this->root.'/reader-'.$reader.'.result', $reader.' read the rename gap.');
        }
        file_put_contents($this->root.'/activate-complete', 'go');
        $this->assertSame(['status' => 'activated'], $this->childResult('activation'));
        foreach ($readers as $reader) {
            $result = $this->childResult('reader-'.$reader);
            $this->assertSame('read', $result['status'], json_encode($result));
            if (\in_array($reader, ['page', 'preview', 'view-data'], true)) {
                $this->assertStringContainsString('Complete version two', $result['value']);
            } else {
                $this->assertSame(match ($reader) {
                    'registry', 'marketplace' => 2,
                    'asset' => '.version-two {}',
                    'verification' => false,
                    'development' => $revision,
                }, $result['value']);
            }
        }
        $this->reap();
    }

    public function test_activation_waits_until_public_response_bytes_are_materialized(): void
    {
        $files = $this->packageFiles('example');
        $files['theme.blade.php'] = '<main class="madlink-page madlink-example">Complete version one</main>';
        $this->putPackage($this->root, 'example', $files);
        $actor = User::factory()->owner()->create();
        $page = Page::factory()->create([
            'owner_user_id' => $actor->id,
            'theme' => 'example',
            'is_published' => true,
        ]);
        $database = $this->cloneDatabase();
        $storage = new ThemeStorage($this->root);
        $storage->internal();
        $this->fork('rendering', function () use ($database, $page): array {
            $this->useDatabase($database);
            $paused = false;
            DB::listen(function (QueryExecuted $query) use (&$paused): void {
                if ($paused || ! str_contains($query->sql, 'from "links"')) {
                    return;
                }
                $paused = true;
                file_put_contents($this->root.'/response-selected', 'ready');
                $this->awaitFile('finish-response');
            });
            $response = app(PageViewController::class)
                ->show(Request::create('/'.$page->slug), $page->slug);

            return ['status' => $response->getStatusCode(), 'html' => $response->getContent()];
        });
        $this->awaitFile('response-selected');
        $this->fork('waiting-activation', function () use ($storage): array {
            file_put_contents($this->root.'/activation-attempt', 'ready');
            $storage->locked(function () use ($storage): void {
                File::deleteDirectory($this->root.'/example');
                $files = $this->packageFiles('example', 2);
                $files['theme.blade.php'] = '<main class="madlink-page madlink-example">Complete version two</main>';
                $this->putPackage($this->root, 'example', $files);
                $storage->signal();
            });

            return ['status' => 'activated'];
        });
        $this->awaitFile('activation-attempt');
        usleep(200_000);
        $this->assertFileDoesNotExist($this->root.'/waiting-activation.result');
        file_put_contents($this->root.'/finish-response', 'go');
        $response = $this->childResult('rendering');
        $this->assertSame(200, $response['status'], json_encode($response));
        $this->assertStringContainsString('Complete version one', $response['html']);
        $this->assertStringNotContainsString('Complete version two', $response['html']);
        $this->assertSame(['status' => 'activated'], $this->childResult('waiting-activation'));
        $this->reap();
    }

    private function race(bool $assignmentFirst): void
    {
        $this->putPackage($this->root, 'example');
        File::copyDirectory(base_path('tests/Fixtures/official-themes/humilis'), $this->root.'/humilis');
        $actor = User::factory()->superadmin()->create();
        $page = Page::factory()->create([
            'owner_user_id' => $actor->id,
            'theme' => 'humilis',
            'title' => 'Persisted title',
        ]);
        $database = $this->cloneDatabase();
        new ThemeStorage($this->root)->internal();

        $this->fork('first', function () use ($database, $actor, $page, $assignmentFirst): array {
            $this->useDatabase($database);

            $paused = false;
            DB::listen(function (QueryExecuted $query) use ($assignmentFirst, &$paused): void {
                $insideMutation = $assignmentFirst
                    ? str_starts_with($query->sql, 'update "users"')
                    : str_contains($query->sql, 'from "pages"') && \in_array('example', $query->bindings, true);
                if ($paused || ! $insideMutation) {
                    return;
                }
                $paused = true;
                $lock = fopen($this->root.'/.madlink/mutation.lock', 'c');
                if ($lock === false || flock($lock, LOCK_EX | LOCK_NB)) {
                    throw new RuntimeException('The service reached its database mutation without the theme lock.');
                }
                fclose($lock);
                file_put_contents($this->root.'/first-holds-lock', 'ready');
                $this->awaitFile('release-first');
            });

            return $this->mutate($assignmentFirst, $page->id, $actor->id);
        });
        $this->awaitFile('first-holds-lock');
        $this->fork('second', function () use ($database, $actor, $page, $assignmentFirst): array {
            $this->useDatabase($database);
            $lock = fopen($this->root.'/.madlink/mutation.lock', 'c');
            if ($lock === false || flock($lock, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('The first process did not hold the shared mutation lock.');
            }
            fclose($lock);
            file_put_contents($this->root.'/second-contended', 'blocked');

            return $this->mutate(! $assignmentFirst, $page->id, $actor->id);
        });
        $this->awaitFile('second-contended');
        $this->assertFileDoesNotExist($this->root.'/second.result');
        file_put_contents($this->root.'/release-first', 'go');

        $this->assertSame(['status' => $assignmentFirst ? 'saved' : 'removed'], $this->childResult('first'));
        $second = $this->childResult('second');
        $this->assertSame(
            $assignmentFirst ? 'usage-blocked' : 'theme-unavailable',
            $second['status'],
            json_encode($second),
        );
        $this->reap();

        $pdo = new PDO('sqlite:'.$database);
        $saved = $pdo->query('SELECT theme, title FROM pages WHERE id = '.$pdo->quote($page->id))->fetch(
            PDO::FETCH_ASSOC,
        );
        $this->assertSame($assignmentFirst ? 'example' : 'humilis', $saved['theme']);
        $this->assertSame($assignmentFirst ? 'Draft title' : 'Persisted title', $saved['title']);
        if ($assignmentFirst) {
            $this->assertDirectoryExists($this->root.'/example');
        } else {
            $this->assertDirectoryDoesNotExist($this->root.'/example');
        }
    }

    private function mutate(bool $assign, string $pageId, string $actorId): array
    {
        $actor = User::query()->findOrFail($actorId);
        if (! $assign) {
            try {
                app(ThemeMarketplaceService::class)->uninstall('example', $actor);

                return ['status' => 'removed'];
            } catch (RuntimeException $exception) {
                if (str_contains($exception->getMessage(), 'used by saved pages')) {
                    return ['status' => 'usage-blocked'];
                }
                throw $exception;
            }
        }
        $page = Page::withoutGlobalScopes()->findOrFail($pageId);
        $request = Request::create('/api/v1/pages/'.$page->slug.'/content', 'PATCH');
        $request->setUserResolver(fn (): User => $actor);
        try {
            $result = app(PageContentSaveService::class)->save(
                $page,
                $actor,
                (string) Str::ulid(),
                [
                    'revisions' => ['profile' => 0, 'design' => 0],
                    'profile' => ['title' => 'Draft title'],
                    'design' => ['theme' => 'example'],
                ],
                $request,
            );
            if ($result['status'] !== 200) {
                throw new RuntimeException('Unexpected save response: '.json_encode($result));
            }

            return ['status' => 'saved'];
        } catch (ValidationException $exception) {
            if (isset($exception->errors()['design.theme'])) {
                return ['status' => 'theme-unavailable'];
            }
            throw $exception;
        }
    }

    private function cloneDatabase(): string
    {
        $path = $this->root.'/isolated.sqlite';
        $source = DB::connection()->getPdo();
        $target = new PDO('sqlite:'.$path);
        $target->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        foreach ($source
            ->query("SELECT name, sql FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'")
            ->fetchAll(PDO::FETCH_ASSOC) as $table) {
            $target->exec($table['sql']);
            $name = '"'.str_replace('"', '""', $table['name']).'"';
            foreach ($source->query('SELECT * FROM '.$name)->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $columns = implode(', ', array_map(
                    fn (string $column): string => '"'.str_replace('"', '""', $column).'"',
                    array_keys($row),
                ));
                $statement = $target->prepare(
                    'INSERT INTO '.$name.' ('.$columns.') VALUES ('.implode(', ', array_fill(0, \count($row), '?')).')',
                );
                $statement->execute(array_values($row));
            }
        }

        return $path;
    }

    private function useDatabase(string $path): void
    {
        config(['database.connections.sqlite.database' => $path]);
        DB::purge('sqlite');
        $this->app->instance(ThemeRegistry::class, new ThemeRegistry($this->root, watch: false));
    }

    private function fork(string $name, Closure $operation): void
    {
        $pid = pcntl_fork();
        if ($pid === -1) {
            throw new RuntimeException('Cannot fork a theme mutation worker.');
        }
        if ($pid === 0) {
            try {
                $result = $operation();
            } catch (Throwable $exception) {
                $result = [
                    'status' => 'failed',
                    'exception' => $exception::class,
                    'message' => $exception->getMessage(),
                ];
            }
            file_put_contents($this->root.'/'.$name.'.result', json_encode($result, JSON_THROW_ON_ERROR));
            exit(0);
        }
        $this->children[] = $pid;
    }

    private function holdInChild(string $name, ThemeStorage $storage, bool $shared): void
    {
        $this->fork($name, function () use ($name, $storage, $shared): array {
            $storage->locked(function () use ($name): void {
                file_put_contents($this->root.'/'.$name.'-holds', 'ready');
                $this->awaitFile('release-'.$name);
            }, shared: $shared);

            return ['status' => 'held'];
        });
        $this->awaitFile($name.'-holds');
    }

    private function awaitFile(string $name): void
    {
        $deadline = microtime(true) + 10;
        do {
            clearstatcache(true, $this->root.'/'.$name);
            if (is_file($this->root.'/'.$name) && filesize($this->root.'/'.$name) > 0) {
                return;
            }
            usleep(10_000);
        } while (microtime(true) < $deadline);
        throw new RuntimeException('Timed out waiting for child process signal '.$name.'.');
    }

    private function childResult(string $name): array
    {
        $this->awaitFile($name.'.result');

        return json_decode(file_get_contents($this->root.'/'.$name.'.result'), true, flags: JSON_THROW_ON_ERROR);
    }

    private function reap(): void
    {
        foreach ($this->children as $pid) {
            $this->assertSame($pid, pcntl_waitpid($pid, $status));
            $this->assertTrue(pcntl_wifexited($status));
            $this->assertSame(0, pcntl_wexitstatus($status));
        }
        $this->children = [];
    }
}
