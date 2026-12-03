<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Invitation;
use App\Models\Page;
use App\Models\User;
use App\Notifications\InvitationNotification;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\Process\Process;
use Tests\Concerns\EnablesMailFeatures;
use Tests\TestCase;

class InvitationConcurrencyTest extends TestCase
{
    use EnablesMailFeatures;

    private string $database;

    private string $barrier;

    #[\Override]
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
        $this->enableMailFeatures();
    }

    #[\Override]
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
        parent::tearDown();
    }

    private function payload(User $owner, string $email): array
    {
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);

        return [
            'email' => $email,
            'role' => 'employee',
            'locale' => 'en',
            'account_owner_id' => $owner->id,
            'page_access' => [[
                'page_id' => $page->id,
                'profile' => 'read',
                'design' => 'none',
                'links' => 'none',
                'support' => 'none',
                'analytics' => 'none',
                'media' => 'none',
                'can_change_slug' => false,
            ]],
        ];
    }

    private function invitation(User $owner): array
    {
        Notification::fake();
        Sanctum::actingAs($owner);
        $id = $this
            ->postJson('/api/v1/invitations', $this->payload($owner, 'invite@example.com'))
            ->assertCreated()
            ->json('data.id');
        $token = Notification::sent(new AnonymousNotifiable, InvitationNotification::class)->last()->token;

        return [
            $id,
            [
                'token' => $token,
                'name' => 'Invited',
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ],
        ];
    }

    public function test_parallel_invitations_share_the_last_place(): void
    {
        $owner = User::factory()->owner()->create();
        $this->assertSame(
            [201, 422],
            $this->race([
                [$owner->id, '/api/v1/invitations', $this->payload($owner, 'one@example.com'), 'POST'],
                [$owner->id, '/api/v1/invitations', $this->payload($owner, 'two@example.com'), 'POST'],
            ]),
        );
        $this->assertSame(1, Invitation::pending()->count());
    }

    public function test_parallel_same_address_in_different_accounts_is_unique(): void
    {
        $one = User::factory()->owner()->create();
        $two = User::factory()->owner()->create();
        $this->assertSame(
            [201, 422],
            $this->race([
                [$one->id, '/api/v1/invitations', $this->payload($one, 'same@example.com'), 'POST'],
                [$two->id, '/api/v1/invitations', $this->payload($two, ' SAME@EXAMPLE.COM '), 'POST'],
            ]),
        );
        $this->assertSame(1, Invitation::pending()->count());
    }

    public function test_direct_creation_and_invitation_share_the_last_place(): void
    {
        $owner = User::factory()->owner()->create();
        $admin = User::factory()->superadmin()->create();
        $this->assertSame(
            [201, 422],
            $this->race([
                [$owner->id, '/api/v1/invitations', $this->payload($owner, 'invite@example.com'), 'POST'],
                [
                    $admin->id,
                    '/api/v1/accounts',
                    [
                        'role' => 'employee',
                        'account_owner_id' => $owner->id,
                        'name' => 'Direct',
                        'email' => 'direct@example.com',
                        'password' => 'password123',
                        'password_confirmation' => 'password123',
                    ],
                    'POST',
                ],
            ]),
        );
        $this->assertSame(1, $owner->employees()->count() + Invitation::pending()->count());
    }

    public function test_double_acceptance_creates_one_identity(): void
    {
        $owner = User::factory()->owner()->create();
        [$id, $accept] = $this->invitation($owner);
        $this->assertSame(
            [200, 422],
            $this->race([
                ['', '/api/v1/invitations/accept', $accept, 'POST'],
                ['', '/api/v1/invitations/accept', $accept, 'POST'],
            ]),
        );
        $this->assertSame(1, $owner->employees()->count());
    }

    public function test_acceptance_and_revocation_have_one_winner(): void
    {
        $owner = User::factory()->owner()->create();
        [$id, $accept] = $this->invitation($owner);
        $statuses = $this->race([
            ['', '/api/v1/invitations/accept', $accept, 'POST'],
            [$owner->id, '/api/v1/invitations/'.$id, [], 'DELETE'],
        ]);
        $this->assertContains($statuses, [[200, 422], [200, 404]]);
        $fresh = Invitation::find($id);
        $this->assertSame($fresh === null ? 1 : 0, $owner->employees()->count());
        if ($fresh !== null) {
            $this->assertNotNull($fresh->revoked_at);
        }
    }

    public function test_acceptance_and_replacement_cannot_both_use_the_old_link(): void
    {
        $owner = User::factory()->owner()->create();
        [$id, $accept] = $this->invitation($owner);
        $statuses = $this->race([
            ['', '/api/v1/invitations/accept', $accept, 'POST'],
            [$owner->id, '/api/v1/invitations/'.$id.'/resend', [], 'POST'],
        ]);
        $this->assertContains($statuses, [[200, 422], [200, 404]]);
        $this->assertLessThanOrEqual(1, $owner->employees()->count());
    }

    public function test_parallel_direct_owner_creation_rejects_a_normalized_address_collision(): void
    {
        $admin = User::factory()->superadmin()->create();
        $payload = [
            'role' => 'owner',
            'name' => 'Owner',
            'email' => 'one@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ];
        $this->assertSame(
            [201, 422],
            $this->race([
                [$admin->id, '/api/v1/accounts', $payload, 'POST'],
                [$admin->id, '/api/v1/accounts', [...$payload, 'email' => ' ONE@EXAMPLE.COM '], 'POST'],
            ]),
        );
        $this->assertSame(2, User::count());
    }

    /** @param list<array{string, string, array<string, mixed>}> $requests */
    private function race(array $requests): array
    {
        $worker = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
            $kernel->bootstrap();
            config(['database.default' => 'sqlite', 'database.connections.sqlite.url' => null,
                'database.connections.sqlite.database' => $argv[1], 'database.connections.sqlite.busy_timeout' => 5000,
                'cache.default' => 'array', 'session.driver' => 'array', 'madlink.quotas.employees' => 1, 'queue.default' => 'sync', 'mail.default' => 'array']);
            $app->instance(App\Services\MailAvailabilityService::class, new class(new App\Services\SmtpConnectionTest) extends App\Services\MailAvailabilityService { public function status(): array { return ['available' => true, 'reason' => null]; } });
            Illuminate\Support\Facades\DB::purge('sqlite');
            Illuminate\Support\Facades\Http::fake();
            $app->instance('request', Illuminate\Http\Request::create('/'));
            if ($argv[2] !== '') { Laravel\Sanctum\Sanctum::actingAs(App\Models\User::findOrFail($argv[2])); }
            touch($argv[5].$argv[6]);
            $deadline = microtime(true) + 10;
            while (!is_file($argv[5])) {
                if (microtime(true) > $deadline) { exit(2); }
                usleep(1000);
            }
            $request = Illuminate\Http\Request::create($argv[3], $argv[7], [], [], [],
                ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $argv[4]);
            $session = $app->make('session')->driver();
            $session->start();
            $request->setLaravelSession($session);
            $response = $kernel->handle($request);
            echo json_encode(['status' => $response->getStatusCode(), 'body' => json_decode($response->getContent(), true)]);
            PHP;
        $processes = [];
        try {
            foreach ($requests as $index => [$userId, $url, $payload, $method]) {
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
                        (string) $index,
                        $method,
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
