<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PasswordRecoveryConcurrencyTest extends TestCase
{
    private string $database;

    private string $barrier;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->database = tempnam(sys_get_temp_dir(), 'reset-sqlite-');
        $this->barrier = $this->database.'-go';
        config([
            'database.connections.sqlite.database' => $this->database,
            'database.connections.sqlite.busy_timeout' => 5000,
        ]);
        DB::purge('sqlite');
        $this->artisan('migrate', ['--force' => true, '--no-interaction' => true])->assertSuccessful();
        DB::table('global_settings')->update(['value' => 'true']);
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

    private function resetRequest(User $user): array
    {
        return [
            '/api/v1/auth/reset-password',
            [
                'email' => $user->email,
                'token' => Password::createToken($user),
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ],
            [],
        ];
    }

    private function context(User $user): string
    {
        $id = (string) Str::ulid();
        DB::table('recovery_enrollments')->insert([
            'id' => $id,
            'user_id' => $user->id,
            'authentication_version' => $user->authentication_version,
            'expires_at' => now()->addMinutes(15),
        ]);

        return $id;
    }

    public function test_parallel_redemption_only_one_password_reset_and_token_consumption(): void
    {
        $user = User::factory()->create();
        $request = $this->resetRequest($user);
        $this->assertSame([200, 422], $this->race([$request, $request]));
        $this->assertSame(2, $user->fresh()?->authentication_version);
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
        $this->assertSame(1, DB::table('recovery_enrollments')->count());
    }

    public function test_reset_against_old_enrollment_cannot_resurrect_factors(): void
    {
        $user = User::factory()->create();
        $id = $this->context($user);
        $statuses = $this->race([
            $this->resetRequest($user),
            [
                '/api/v1/auth/recovery/totp',
                [],
                ['recovery_enrollment_id' => $id, 'recovery_enrollment_version' => $user->authentication_version],
            ],
        ]);
        $this->assertContains(200, $statuses);
        $this->assertContains($statuses[1], [200, 401]);
        $this->assertNull($user->fresh()?->two_factor_secret);
        $this->assertDatabaseMissing('recovery_enrollments', ['id' => $id]);
    }

    public function test_parallel_context_operations_serialize_and_recheck_version(): void
    {
        $user = User::factory()->create();
        $session = [
            'recovery_enrollment_id' => $this->context($user),
            'recovery_enrollment_version' => $user->authentication_version,
        ];
        $this->assertSame(
            [200, 401],
            $this->race([
                ['/api/v1/auth/recovery/totp', [], $session],
                ['/api/v1/auth/recovery/totp', [], $session],
            ]),
        );
        $this->assertSame(2, $user->fresh()?->authentication_version);
        $this->assertNotNull($user->fresh()?->two_factor_secret);
    }

    public function test_finish_against_enrollment_never_recreates_consumed_context(): void
    {
        $user = User::factory()->create();
        $id = $this->context($user);
        $session = ['recovery_enrollment_id' => $id, 'recovery_enrollment_version' => $user->authentication_version];
        $statuses = $this->race([
            ['/api/v1/auth/recovery/finish', [], $session],
            ['/api/v1/auth/recovery/totp', [], $session],
        ]);
        $this->assertContains(200, $statuses);
        $this->assertDatabaseMissing('recovery_enrollments', ['id' => $id]);
    }

    private function race(array $requests): array
    {
        $worker = <<<'WORKER'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class); $kernel->bootstrap();
            config(['database.default' => 'sqlite', 'database.connections.sqlite.url' => null, 'database.connections.sqlite.database' => $argv[1], 'database.connections.sqlite.busy_timeout' => 5000, 'cache.default' => 'array', 'session.driver' => 'array', 'queue.default' => 'sync']);
            Illuminate\Support\Facades\DB::purge('sqlite');
            $app->instance(App\Services\MailAvailabilityService::class, new class(new App\Services\SmtpConnectionTest) extends App\Services\MailAvailabilityService { public function status(): array { return ['available' => true, 'reason' => null]; } });
            $session = $app->make('session')->driver(); $session->start();
            $session->put(json_decode($argv[4], true));
            $request = Illuminate\Http\Request::create($argv[2], 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $argv[3]);
            $request->setLaravelSession($session);
            touch($argv[5].$argv[6]); $deadline = microtime(true) + 10;
            while (!is_file($argv[5])) { if (microtime(true) > $deadline) { exit(2); } usleep(1000); }
            $response = $kernel->handle($request);
            echo $response->getStatusCode();
            WORKER;
        $processes = [];
        try {
            foreach ($requests as $index => [$url, $payload, $session]) {
                $process = new Process(
                    [
                        PHP_BINARY,
                        '-r',
                        $worker,
                        $this->database,
                        $url,
                        json_encode($payload),
                        json_encode($session),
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
                    $this->fail('Reset workers did not reach barrier.');
                }
                clearstatcache();
                usleep(1000);
            }
            touch($this->barrier);
            $statuses = [];
            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
                $statuses[] = (int) $process->getOutput();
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
