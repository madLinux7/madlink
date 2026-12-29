<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Media;
use App\Models\Page;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\Sanctum;
use Override;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class OwnershipTransferConcurrencyTest extends TestCase
{
    private string $database;

    private string $barrier;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->database = tempnam(sys_get_temp_dir(), 'ownership-sqlite-');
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

    public function test_parallel_transfers_cannot_spend_the_same_target_page_slot(): void
    {
        $admin = User::factory()->superadmin()->create();
        $target = User::factory()
            ->owner()
            ->create(['quota_overrides' => ['pages' => ['mode' => 'custom', 'value' => 1]]]);
        $pages = Page::factory()->count(2)->create(['owner_user_id' => $admin->id]);
        Sanctum::actingAs($admin);
        $requests = [];
        foreach ($pages as $page) {
            $url = "/api/v1/page-assignments/{$page->id}";
            $confirmation = $this
                ->postJson($url.'/preview', ['owner_user_id' => $target->id])
                ->assertOk()
                ->json('data.confirmation');
            $requests[] = [$admin->id, 'PUT', $url, ['owner_user_id' => $target->id, 'confirmation' => $confirmation]];
        }
        $this->assertSame([200, 409], $this->race($requests));
        $this->assertSame(1, Page::withoutGlobalScopes()->where('owner_user_id', $target->id)->count());
    }

    public function test_parallel_draft_selection_and_transfer_cannot_create_cross_account_references(): void
    {
        $admin = User::factory()->superadmin()->create();
        $source = User::factory()->owner()->create();
        $target = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $source->id]);
        $other = Page::factory()->create(['owner_user_id' => $source->id]);
        $media = Media::create([
            'account_owner_id' => $source->id,
            'disk' => 'local',
            'path' => 'uploads/race.png',
            'display_name' => 'Race',
            'mime_type' => 'image/png',
            'bytes' => 5,
            'width' => 300,
            'height' => 300,
        ]);
        $page->update(['image_path' => $media->path]);
        Sanctum::actingAs($admin);
        $url = "/api/v1/page-assignments/{$page->id}";
        $confirmation = $this
            ->postJson($url.'/preview', ['owner_user_id' => $target->id])
            ->assertOk()
            ->json('data.confirmation');
        $statuses = $this->race([
            [$admin->id, 'PUT', $url, ['owner_user_id' => $target->id, 'confirmation' => $confirmation]],
            [
                $source->id,
                'POST',
                "/api/v1/pages/{$other->slug}/media-reservations",
                ['media_id' => $media->id, 'kind' => 'profile-image'],
            ],
        ]);
        $this->assertNotContains(500, $statuses);
        $this->assertNotSame([200, 200], $statuses);
        $this->assertSame(
            0,
            DB::table('temporary_assets')
                ->join('media', 'media.id', '=', 'temporary_assets.media_id')
                ->whereColumn('media.account_owner_id', '!=', 'temporary_assets.account_owner_id')
                ->count(),
        );
        $this->assertSame($page->fresh()?->owner_user_id, $media->fresh()->account_owner_id);
    }

    public function test_parallel_old_editor_save_and_transfer_are_serialized(): void
    {
        $admin = User::factory()->superadmin()->create();
        $source = User::factory()->owner()->create();
        $target = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $source->id, 'title' => 'Before']);
        Sanctum::actingAs($admin);
        $url = "/api/v1/page-assignments/{$page->id}";
        $confirmation = $this
            ->postJson($url.'/preview', ['owner_user_id' => $target->id])
            ->assertOk()
            ->json('data.confirmation');
        $statuses = $this->race([
            [$admin->id, 'PUT', $url, ['owner_user_id' => $target->id, 'confirmation' => $confirmation]],
            [$source->id, 'PUT', "/api/v1/pages/{$page->slug}", ['title' => 'Saved before transfer']],
        ]);
        $this->assertTrue(\in_array($statuses, [[200, 403], [200, 409]], true), json_encode($statuses));
        if ($page->fresh()?->owner_user_id === $target->id) {
            $this->assertSame('Before', $page->fresh()?->title);
        }
    }

    public function test_parallel_owner_deletion_and_page_creation_cannot_delete_content(): void
    {
        $admin = User::factory()->superadmin()->create();
        $owner = User::factory()->owner()->create();
        $statuses = $this->race([
            [$admin->id, 'DELETE', "/api/v1/accounts/{$owner->id}", []],
            [$owner->id, 'POST', '/api/v1/pages', ['slug' => 'new-during-deletion']],
        ]);
        $this->assertTrue(\in_array($statuses, [[200, 404], [201, 422]], true), json_encode($statuses));
        $this->assertSame(
            0,
            DB::table('pages')
                ->leftJoin('users', 'users.id', '=', 'pages.owner_user_id')
                ->whereNull('users.id')
                ->count(),
        );
    }

    public function test_parallel_limit_reduction_cannot_be_bypassed_by_transfer(): void
    {
        $admin = User::factory()->superadmin()->create();
        $target = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $admin->id]);
        Sanctum::actingAs($admin);
        $url = "/api/v1/page-assignments/{$page->id}";
        $confirmation = $this
            ->postJson($url.'/preview', ['owner_user_id' => $target->id])
            ->assertOk()
            ->json('data.confirmation');
        $statuses = $this->race([
            [$admin->id, 'PUT', $url, ['owner_user_id' => $target->id, 'confirmation' => $confirmation]],
            [
                $admin->id,
                'PUT',
                "/api/v1/accounts/{$target->id}/limits",
                ['limits' => ['pages' => ['mode' => 'custom', 'value' => 0]]],
            ],
        ]);
        $this->assertTrue(\in_array($statuses, [[200, 200], [200, 409]], true), json_encode($statuses));
        $this->assertSame(0, $target->fresh()?->quota_overrides['pages']['value']);
        if ($page->fresh()?->owner_user_id === $target->id) {
            // Existing content survives a later reduction; no transfer can bypass an earlier reduction.
            $this->assertSame([200, 200], $statuses);
        }
    }

    public function test_parallel_employee_moves_cannot_spend_the_same_target_slot(): void
    {
        $admin = User::factory()->superadmin()->create();
        $source = User::factory()->owner()->create();
        $target = User::factory()
            ->owner()
            ->create(['quota_overrides' => ['employees' => ['mode' => 'custom', 'value' => 1]]]);
        $employees = User::factory()->employee($source)->count(2)->create();
        $this->assertSame(
            [200, 422],
            $this->race([
                [
                    $admin->id,
                    'PUT',
                    "/api/v1/accounts/{$employees[0]->id}/membership",
                    ['owner_user_id' => $target->id],
                ],
                [
                    $admin->id,
                    'PUT',
                    "/api/v1/accounts/{$employees[1]->id}/membership",
                    ['owner_user_id' => $target->id],
                ],
            ]),
        );
        $this->assertSame(1, $target->employees()->count());
        $this->assertSame(1, $source->employees()->count());
    }

    /** @param list<array{string, string, string, array<string, mixed>}> $requests @return list<int> */
    private function race(array $requests): array
    {
        $worker = <<<'WORKER'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
            $kernel->bootstrap();
            config(['database.default' => 'sqlite', 'database.connections.sqlite.url' => null,
                'database.connections.sqlite.database' => $argv[1], 'database.connections.sqlite.busy_timeout' => 5000,
                'cache.default' => 'array', 'session.driver' => 'array',
                'filesystems.disks.local.root' => $argv[1].'-media', 'filesystems.disks.public.root' => $argv[1].'-media']);
            Illuminate\Support\Facades\DB::purge('sqlite');
            $app->instance('request', Illuminate\Http\Request::create('/'));
            Laravel\Sanctum\Sanctum::actingAs(App\Models\User::findOrFail($argv[2]));
            touch($argv[6].$argv[7]);
            $deadline = microtime(true) + 10;
            while (!is_file($argv[6])) {
                if (microtime(true) > $deadline) exit(2);
                usleep(1000);
            }
            $request = Illuminate\Http\Request::create($argv[4], $argv[3], [], [], [],
                ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $argv[5]);
            $response = $kernel->handle($request);
            echo json_encode(['status' => $response->getStatusCode(), 'body' => json_decode($response->getContent(), true)]);
            WORKER;
        $processes = [];
        try {
            foreach ($requests as $index => [$userId, $method, $url, $payload]) {
                $process = new Process(
                    [
                        PHP_BINARY,
                        '-r',
                        $worker,
                        $this->database,
                        $userId,
                        $method,
                        $url,
                        json_encode($payload, JSON_THROW_ON_ERROR),
                        $this->barrier,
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
                $this->assertLessThan(500, $result['status'], json_encode($result));
                $statuses[] = $result['status'];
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
