<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\Middleware\SanitizeMailFailure;
use App\Models\User;
use App\Notifications\PasswordRecoveryNotification;
use App\Services\MailAvailabilityService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\Concerns\EnablesMailFeatures;
use Tests\TestCase;

class PasswordRecoveryMailTest extends TestCase
{
    use EnablesMailFeatures;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true, '--no-interaction' => true])->assertSuccessful();
        $this->enableMailFeatures();
        config(['mail.default' => 'array', 'app.url' => 'https://trusted.example.test']);
        $this
            ->withHeader('Origin', 'http://localhost:8080')
            ->withSession(['_token' => 'mail-test'])
            ->withHeader('X-CSRF-TOKEN', 'mail-test');
    }

    #[DataProvider('locales')]
    public function test_localized_mail_uses_trusted_url_and_waits_for_commit(string $locale, string $subject): void
    {
        $user = User::factory()->create(['locale' => $locale]);
        DB::beginTransaction();
        $token = Password::createToken($user);
        $user->notify(new PasswordRecoveryNotification($token)->locale($locale));
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
        DB::commit();
        $message = Mail::mailer('array')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
        $this->assertSame($subject, $message->getSubject());
        foreach ([$message->getHtmlBody(), $message->getTextBody()] as $body) {
            $this->assertStringContainsString('https://trusted.example.test/dashboard/reset-password?', $body);
            $this->assertStringContainsString($token, $body);
            $this->assertStringContainsString('60', $body);
            $this->assertStringNotContainsString('localhost', $body);
        }
        $this->assertSame('en', app()->getLocale());
    }

    public static function locales(): array
    {
        return [
            ['de', 'Passwort zurücksetzen'],
            ['en', 'Reset password'],
        ];
    }

    public function test_queue_payload_is_encrypted_and_retries_are_bounded(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);
        $payload = '';
        Queue::before(function (JobProcessing $event) use (&$payload): void {
            $payload = $event->job->getRawBody();
        });
        $user->notify(new PasswordRecoveryNotification($token));
        $this->assertStringNotContainsString($token, $payload);
        $this->assertStringNotContainsString($user->email, $payload);
        $job = json_decode($payload, true);
        $this->assertSame(3, $job['maxTries']);
        $this->assertSame(30, $job['timeout']);
        $this->assertSame('10,30,60', $job['backoff']);
    }

    #[DataProvider('staleStates')]
    public function test_stale_reset_jobs_are_not_sent(string $state): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);
        Queue::fake();
        $user->notify(new PasswordRecoveryNotification($token));
        $job = Queue::pushed(SendQueuedNotifications::class)->first();
        match ($state) {
            'replaced' => Password::createToken($user),
            'consumed' => Password::deleteToken($user),
            'disabled' => DB::table('global_settings')->update(['value' => 'false']),
            'inactive' => $user->update(['is_active' => false]),
            'expired' => DB::table('password_reset_tokens')->update(['created_at' => now()->subMinutes(61)]),
        };
        $job->handle(app(ChannelManager::class));
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    public static function staleStates(): array
    {
        return [['replaced'], ['consumed'], ['disabled'], ['inactive'], ['expired']];
    }

    public function test_temporary_availability_failure_retries_without_sending_and_stale_tokens_do_not_retry(): void
    {
        $user = User::factory()->create();
        $notification = new PasswordRecoveryNotification(Password::createToken($user));
        $this
            ->mock(MailAvailabilityService::class)
            ->shouldReceive('status')
            ->andReturn(['available' => false, 'reason' => 'mail_connection_failed']);
        $failure = null;
        try {
            $notification->shouldSend($user, 'mail');
        } catch (RuntimeException $exception) {
            $failure = $exception;
        }
        $this->assertSame('Transactional mail is temporarily unavailable.', $failure?->getMessage());
        Password::deleteToken($user);
        $this->assertFalse($notification->shouldSend($user, 'mail'));
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_delivery_failure_has_uniform_response_and_never_logs_transport_secrets(): void
    {
        $user = User::factory()->create();
        $this
            ->mock(MailChannel::class)
            ->shouldReceive('send')
            ->andThrow(new TransportException('AUTH fixture-secret-password private-protocol'));
        $this
            ->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])
            ->assertOk()
            ->assertExactJson([
                'data' => null,
                'message' => 'If recovery is available for this address, a link will be sent.',
                'errors' => null,
            ]);
        $middleware = new SanitizeMailFailure;
        $failure = null;
        try {
            $middleware->handle(new \stdClass, fn () => throw new TransportException('private-secret'));
        } catch (RuntimeException $exception) {
            $failure = $exception;
        }
        $this->assertSame('Transactional mail delivery failed.', $failure?->getMessage());
        $this->assertNull($failure?->getPrevious());
    }

    public function test_password_reset_event_occurs_after_atomic_commit(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);
        Event::fake([PasswordReset::class]);
        $this->postJson('/api/v1/auth/reset-password', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'changed-password123',
            'password_confirmation' => 'changed-password123',
        ])->assertOk();
        Event::assertDispatched(PasswordReset::class, function (PasswordReset $event) use ($token): bool {
            return (
                ! Password::tokenExists($event->user, $token)
                && $event->user->authentication_version === 2
                && DB::table('recovery_enrollments')->where('user_id', $event->user->id)->exists()
            );
        });
    }
}
