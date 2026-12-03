<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Models\Page;
use App\Models\PageView;
use App\Models\PageViewEuAttributionReceipt;
use App\Models\PageViewDaily;
use App\Services\PageViewEuAttributionService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;
use Throwable;

class AttributionConcurrencyTest extends TestCase
{
    private string $directory;

    private ?string $schema = null;

    private string $originalConnection;

    /** @var list<int> */
    private array $children = [];

    public static function races(): array
    {
        $cases = [];
        foreach (['sqlite', 'pgsql'] as $driver) {
            foreach (['replay', 'shared-group', 'aggregation', 'pruning', 'receipt-pruning'] as $race) {
                $cases[$driver.'-'.$race] = [$driver, $race];
            }
        }

        return $cases;
    }

    #[DataProvider('races')]
    public function test_concurrent_operations_preserve_each_visit(string $driver, string $race): void
    {
        if ($driver === 'pgsql' && ! getenv('ANALYTICS_TEST_PG_HOST')) {
            $this->markTestSkipped('Set ANALYTICS_TEST_PG_HOST to an isolated PostgreSQL test server.');
        }
        $this->assertTrue(function_exists('pcntl_fork'));
        $this->directory = sys_get_temp_dir().'/madlink-attribution-'.bin2hex(random_bytes(8));
        mkdir($this->directory);
        $this->originalConnection = config('database.default');
        if ($driver === 'sqlite') {
            touch($this->directory.'/database.sqlite');
            $connection = array_replace(config('database.connections.sqlite'), [
                'url' => null, 'database' => $this->directory.'/database.sqlite', 'busy_timeout' => 10000,
            ]);
        } else {
            $this->schema = 'attribution_'.bin2hex(random_bytes(8));
            $connection = array_replace(config('database.connections.pgsql'), [
                'url' => null,
                'host' => getenv('ANALYTICS_TEST_PG_HOST'),
                'port' => getenv('ANALYTICS_TEST_PG_PORT') ?: 5432,
                'database' => getenv('ANALYTICS_TEST_PG_DATABASE') ?: 'attribution_test',
                'username' => getenv('ANALYTICS_TEST_PG_USERNAME') ?: 'attribution_test',
                'password' => getenv('ANALYTICS_TEST_PG_PASSWORD') ?: 'attribution_test',
                'search_path' => $this->schema,
            ]);
        }
        config(['database.connections.analytics_concurrency' => $connection]);
        DB::setDefaultConnection('analytics_concurrency');
        if ($this->schema !== null) {
            DB::statement('CREATE SCHEMA '.$this->schema);
        }
        Artisan::call('migrate', ['--database' => 'analytics_concurrency', '--force' => true, '--no-interaction' => true]);
        $page = Page::factory()->create();
        $service = app(PageViewEuAttributionService::class);
        $dimensions = ['visited_at' => now()->subDays(60), 'referrer' => 'all.subdomains.example.org', 'country' => 'DE'];
        $token = $service->record($page, $dimensions, ['utm_campaign' => 'campaign']);
        if ($race === 'receipt-pruning') {
            PageViewEuAttributionReceipt::query()->update(['created_at' => now()->subMinutes(6)]);
        }
        $second = $race === 'shared-group' ? $service->record($page, $dimensions, ['utm_campaign' => 'campaign']) : $token;
        if ($race !== 'aggregation') {
            Artisan::call('analytics:aggregate');
        }
        DB::disconnect('analytics_concurrency');
        foreach ([0, 1] as $worker) {
            $pid = pcntl_fork();
            if ($pid === -1) {
                throw new RuntimeException('Cannot fork attribution worker.');
            }
            if ($pid === 0) {
                DB::purge('analytics_concurrency');
                file_put_contents($this->directory.'/ready-'.$worker, 'ready');
                try {
                    $this->awaitFile('start');
                    if ($worker === 1 && $race === 'aggregation') {
                        Artisan::call('analytics:aggregate');
                        $result = true;
                    } elseif ($worker === 1 && $race === 'pruning') {
                        config(['madlink.analytics_retention_days' => 30]);
                        Artisan::call('analytics:prune');
                        $result = true;
                    } elseif ($worker === 1 && $race === 'receipt-pruning') {
                        Artisan::call('eu-attribution:prune');
                        $result = true;
                    } else {
                        $result = app(PageViewEuAttributionService::class)->attribute($page, $worker === 0 ? $token : $second, ['utm_campaign' => 'campaign']);
                    }
                    file_put_contents($this->directory.'/result-'.$worker, json_encode(['success' => $result], JSON_THROW_ON_ERROR));
                    DB::disconnect('analytics_concurrency');
                    exit(0);
                } catch (Throwable $error) {
                    file_put_contents($this->directory.'/result-'.$worker, json_encode(['error' => $error->getMessage()], JSON_THROW_ON_ERROR));
                    exit(1);
                }
            }
            $this->children[] = $pid;
        }
        $this->awaitFile('ready-0');
        $this->awaitFile('ready-1');
        file_put_contents($this->directory.'/start', 'start');
        $successes = 0;
        foreach ($this->children as $worker => $pid) {
            $this->awaitFile('result-'.$worker);
            $result = json_decode(file_get_contents($this->directory.'/result-'.$worker), true, flags: JSON_THROW_ON_ERROR);
            pcntl_waitpid($pid, $status);
            $this->assertArrayNotHasKey('error', $result, $result['error'] ?? '');
            $this->assertSame(0, pcntl_wexitstatus($status));
            $successes += (int) $result['success'];
        }
        $this->children = [];
        DB::purge('analytics_concurrency');
        if ($race === 'pruning') {
            $this->assertSame(0, PageViewDaily::count());
            $this->assertSame(0, PageView::count());
        } else {
            $expected = $race === 'shared-group' ? 2 : 1;
            $this->assertSame($expected, (int) PageViewDaily::sum('count'));
            $this->assertSame(1, PageViewDaily::count());
            $daily = PageViewDaily::sole();
            if ($race === 'receipt-pruning') {
                $this->assertContains($daily->utm_campaign, [null, 'campaign']);
            } else {
                $this->assertSame('campaign', $daily->utm_campaign);
            }
            $this->assertSame('all.subdomains.example.org', $daily->referrer);
            $this->assertSame('DE', $daily->country);
            $this->assertSame(0, PageView::count());
            if ($race === 'replay') {
                $this->assertSame(1, $successes);
            }
        }
        $this->assertSame(0, PageViewEuAttributionReceipt::count());
    }

    private function awaitFile(string $name): void
    {
        $deadline = microtime(true) + 20;
        do {
            clearstatcache(true, $this->directory.'/'.$name);
            if (is_file($this->directory.'/'.$name)) {
                return;
            }
            usleep(10000);
        } while (microtime(true) < $deadline);
        throw new RuntimeException('Timed out waiting for '.$name);
    }

    protected function tearDown(): void
    {
        foreach ($this->children as $pid) {
            posix_kill($pid, SIGKILL);
            pcntl_waitpid($pid, $status);
        }
        if (isset($this->directory)) {
            if ($this->schema !== null) {
                DB::statement('DROP SCHEMA '.$this->schema.' CASCADE');
            }
            DB::purge('analytics_concurrency');
            DB::setDefaultConnection($this->originalConnection);
            foreach (glob($this->directory.'/*') as $file) {
                unlink($file);
            }
            rmdir($this->directory);
        }
        parent::tearDown();
    }
}
