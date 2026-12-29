<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Page;
use App\Models\PageAccess;
use App\Models\TemporaryAsset;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\Sanctum;
use Override;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class AccountQuotaConcurrencyTest extends TestCase
{
    private string $database;

    private string $barrier;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->database = tempnam(sys_get_temp_dir(), 'quota-sqlite-');
        $this->barrier = $this->database.'-go';
        config([
            'database.connections.sqlite.database' => $this->database,
            'database.connections.sqlite.busy_timeout' => 5000,
        ]);
        DB::purge('sqlite');
        $this->artisan('migrate', ['--force' => true, '--no-interaction' => true])->assertExitCode(0);
    }

    #[Override]
    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        foreach ([
            $this->database,
            $this->database.'-wal',
            $this->database.'-shm',
            $this->barrier,
            $this->barrier.'0',
            $this->barrier.'1',
        ] as $path) {
            if (! is_file($path)) {
                continue;
            }

            unlink($path);
        }
        File::deleteDirectory($this->database.'-media');
        parent::tearDown();
    }

    public function test_parallel_page_creations_cannot_exceed_the_account_limit(): void
    {
        $owner = User::factory()->owner()->create();
        $statuses = $this->race([
            [$owner->id, '/api/v1/pages', ['slug' => 'race-one']],
            [$owner->id, '/api/v1/pages', ['slug' => 'race-two']],
        ], 'pages');
        $this->assertSame([201, 422], $statuses);
        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/account/quota')->assertOk()->assertJsonPath('data.quotas.pages.usage', 1);
    }

    public function test_parallel_owner_and_employee_link_creations_on_different_pages_share_one_limit(): void
    {
        $owner = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->create();
        $pages = Page::factory()->count(2)->create(['owner_user_id' => $owner->id]);
        PageAccess::create(['page_id' => $pages[1]->id, 'user_id' => $employee->id, 'links' => 'write']);
        $statuses = $this->race([
            [$owner->id, "/api/v1/pages/{$pages[0]->slug}/links", ['title' => 'Owner', 'url' => 'https://example.com']],
            [
                $employee->id,
                "/api/v1/pages/{$pages[1]->slug}/links",
                ['title' => 'Employee', 'url' => 'https://example.org'],
            ],
        ], 'links');
        $this->assertSame([201, 422], $statuses);
        Sanctum::actingAs($employee);
        $this->getJson('/api/v1/account/quota')->assertOk()->assertJsonPath('data.quotas.links.usage', 1);
    }

    public function test_parallel_upload_reservations_share_one_upload_across_owner_and_employee(): void
    {
        $owner = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->create();
        $pages = Page::factory()->count(2)->create(['owner_user_id' => $owner->id]);
        PageAccess::create([
            'page_id' => $pages[1]->id,
            'user_id' => $employee->id,
            'design' => 'write',
            'media' => 'write',
        ]);
        $statuses = $this->race([
            [$owner->id, "/api/v1/pages/{$pages[0]->slug}/temporary-assets/background", []],
            [$employee->id, "/api/v1/pages/{$pages[1]->slug}/temporary-assets/background", []],
        ], 'storage_bytes');
        $this->assertSame([200, 422], $statuses);
        Sanctum::actingAs($owner);
        $this
            ->getJson('/api/v1/account/quota')
            ->assertOk()
            ->assertJsonPath(
                'data.quotas.storage_bytes.reserved',
                filesize(base_path('tests/Fixtures/background.mp4')),
            );
        $this->assertSame(1, TemporaryAsset::query()->count());
    }

    /** @param list<array{string, string, array<string, mixed>}> $requests */
    private function race(array $requests, string $quota): array
    {
        $worker = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
            $kernel->bootstrap();
            config(['database.default' => 'sqlite', 'database.connections.sqlite.url' => null,
                'database.connections.sqlite.database' => $argv[1], 'database.connections.sqlite.busy_timeout' => 5000,
                'cache.default' => 'array', 'session.driver' => 'array', 'madlink.quotas.'.$argv[6] => $argv[6] === 'storage_bytes' ? filesize(base_path('tests/Fixtures/background.mp4')) : 1,
                'filesystems.disks.local.root' => $argv[1].'-media', 'filesystems.disks.public.root' => $argv[1].'-media']);
            Illuminate\Support\Facades\DB::purge('sqlite');
            Illuminate\Support\Facades\Http::fake();
            $app->instance('request', Illuminate\Http\Request::create('/'));
            Laravel\Sanctum\Sanctum::actingAs(App\Models\User::findOrFail($argv[2]));
            touch($argv[5].$argv[7]);
            $deadline = microtime(true) + 10;
            while (!is_file($argv[5])) {
                if (microtime(true) > $deadline) { exit(2); }
                usleep(1000);
            }
            $files = $argv[6] === 'storage_bytes' ? ['file' => new Illuminate\Http\UploadedFile(base_path('tests/Fixtures/background.mp4'), 'background.mp4', null, null, true)] : [];
            $request = Illuminate\Http\Request::create($argv[3], 'POST', [], [], $files,
                ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $argv[4]);
            $response = $kernel->handle($request);
            echo json_encode(['status' => $response->getStatusCode(), 'body' => json_decode($response->getContent(), true)]);
            PHP;
        $processes = [];
        try {
            foreach ($requests as $index => [$userId, $url, $payload]) {
                $process = new Process(
                    [
                        PHP_BINARY,
                        '-r',
                        $worker,
                        $this->database,
                        $userId,
                        $url,
                        json_encode($payload, JSON_THROW_ON_ERROR),
                        $this->barrier,
                        $quota,
                        (string) $index,
                    ],
                    base_path(),
                    ['APP_ENV' => 'testing'],
                );
                $process->setTimeout(15)->start();
                $processes[] = $process;
            }
            $deadline = microtime(true) + 10;
            while (! is_file($this->barrier.'0') || ! is_file($this->barrier.'1')) {
                foreach ($processes as $process) {
                    if ($process->isRunning()) {
                        continue;
                    }

                    $this->fail($process->getOutput().$process->getErrorOutput());
                }
                if (microtime(true) > $deadline) {
                    $this->fail('Workers did not reach the barrier.');
                }
                clearstatcache();
                usleep(1000);
            }
            touch($this->barrier);
            $statuses = [];
            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
                $result = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
                $statuses[] = $result['status'];
                if ($result['status'] === 422) {
                    $this->assertSame($quota, $result['body']['errors']['quota']['quota']);
                }
            }
            sort($statuses);

            return $statuses;
        } finally {
            foreach ($processes as $process) {
                $process->stop();
            }
        }
    }
}
