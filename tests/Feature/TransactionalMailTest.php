<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\TransactionalMailNotification;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Tests\TestCase;

class TransactionalMailTest extends TestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true, '--no-interaction' => true])->run();
        config(['mail.default' => 'array', 'mail.from.address' => 'sender@example.com', 'mail.from.name' => 'madlink']);
    }

    public function test_smtp_transport_requires_tls_and_preserves_certificate_validation(): void
    {
        $transport = Mail::mailer('smtp')->getSymfonyTransport();
        $this->assertInstanceOf(EsmtpTransport::class, $transport);
        $this->assertTrue($transport->isTlsRequired());
        $ssl = $transport->getStream()->getStreamOptions()['ssl'] ?? [];
        $this->assertTrue($ssl['verify_peer'] ?? true);
        $this->assertTrue($ssl['verify_peer_name'] ?? true);
        $this->assertSame(['smtp'], config('mail.mailers.failover.mailers'));
    }

    #[DataProvider('locales')]
    public function test_mail_is_localized_in_html_and_text_and_locale_is_restored(
        string $locale,
        string $greeting,
        string $salutation,
    ): void {
        app()->setLocale('en');
        $user = User::factory()->create([
            'email' => 'recipient@example.com',
            'name' => 'Recipient',
            'locale' => $locale,
        ]);
        $user->notify(new SampleTransactionalMail);
        $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $message = $messages->first()->getOriginalMessage();
        foreach ([$message->getHtmlBody(), $message->getTextBody()] as $body) {
            $this->assertStringContainsString($greeting, $body);
            $this->assertStringContainsString($salutation, $body);
            $this->assertStringContainsString('https://example.com/action?token=sample-secret', $body);
            $this->assertStringNotContainsString('mail.action_help', $body);
        }
        $this->assertSame('sender@example.com', $message->getFrom()[0]->getAddress());
        $this->assertSame('recipient@example.com', $message->getTo()[0]->getAddress());
        $this->assertSame('en', app()->getLocale());
    }

    public static function locales(): array
    {
        return [
            'German' => ['de', 'Hallo!', 'Viele Grüße,'],
            'English' => ['en', 'Hello!', 'Regards,'],
            'fallback' => ['fr', 'Hello!', 'Regards,'],
        ];
    }

    public function test_on_demand_mail_uses_the_explicit_recipient_locale(): void
    {
        Notification::route('mail', 'invited@example.com')->notify(new SampleTransactionalMail()->locale('de'));
        $message = Mail::mailer('array')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
        $this->assertStringContainsString('Hallo!', $message->getTextBody());
        $this->assertSame('invited@example.com', $message->getTo()[0]->getAddress());
        $this->assertSame('en', app()->getLocale());
    }

    #[DataProvider('unsafeMailers')]
    public function test_production_rejects_non_smtp_mailers_without_logging_contents(string $mailer): void
    {
        app()->instance('env', 'production');
        config(['mail.default' => $mailer]);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Transactional mail requires SMTP with mandatory TLS in production.');
        Notification::route('mail', 'recipient@example.com')->notify(new SampleTransactionalMail);
    }

    public static function unsafeMailers(): array
    {
        return [['log'], ['array'], ['failover']];
    }

    public function test_production_rejects_smtp_without_required_tls(): void
    {
        app()->instance('env', 'production');
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.require_tls' => false]);
        $this->expectException(LogicException::class);
        new SampleTransactionalMail()->toMail(new User);
    }

    public function test_production_rejects_disabled_certificate_verification(): void
    {
        app()->instance('env', 'production');
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.verify_peer' => false]);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Transactional mail requires TLS certificate verification.');
        new SampleTransactionalMail()->toMail(new User);
    }

    public function test_production_accepts_secure_smtp_without_connecting_during_rendering(): void
    {
        app()->instance('env', 'production');
        config(['mail.default' => 'smtp']);
        $message = new SampleTransactionalMail()->toMail(new User);
        $this->assertSame('smtp', $message->mailer);
        $this->assertSame('mail.transactional', $message->markdown);
    }

    public function test_delivery_waits_for_commit_and_rollback_discards_it(): void
    {
        DB::beginTransaction();
        Notification::route('mail', 'recipient@example.com')->notify(new SampleTransactionalMail);
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
        DB::rollBack();
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());

        DB::beginTransaction();
        Notification::route('mail', 'recipient@example.com')->notify(new SampleTransactionalMail()->locale('de'));
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
        DB::commit();
        $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('Hallo!', $messages->first()->getOriginalMessage()->getTextBody());
    }

    public function test_job_payload_encrypts_recipient_and_action_link_and_has_bounded_retries(): void
    {
        $payload = '';
        Queue::before(function (JobProcessing $event) use (&$payload): void {
            $payload = $event->job->getRawBody();
        });
        Notification::route('mail', 'recipient@example.com')->notify(new SampleTransactionalMail);
        $this->assertStringNotContainsString('sample-secret', $payload);
        $this->assertStringNotContainsString('recipient@example.com', $payload);
        $data = json_decode($payload, true);
        $this->assertSame(3, $data['maxTries']);
        $this->assertSame(30, $data['timeout']);
        $this->assertSame('10,30,60', $data['backoff']);
        $this->assertStringContainsString('sample-secret', decrypt($data['data']['command']));
    }

    public function test_mail_uses_a_dedicated_queue(): void
    {
        Queue::fake();
        Notification::route('mail', 'recipient@example.com')->notify(new SampleTransactionalMail);
        Queue::assertPushedOn('mail', SendQueuedNotifications::class);
    }

    public function test_delivery_failure_after_commit_is_propagated_without_a_log_fallback(): void
    {
        app()->instance('env', 'production');
        config(['mail.default' => 'log']);
        DB::beginTransaction();
        Notification::route('mail', 'recipient@example.com')->notify(new SampleTransactionalMail);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Transactional mail requires SMTP with mandatory TLS in production.');
        DB::commit();
    }
}

class SampleTransactionalMail extends TransactionalMailNotification
{
    public function __construct(
        public string $actionUrl = 'https://example.com/action?token=sample-secret',
    ) {}

    #[\Override]
    protected function mailContent(object $notifiable): MailMessage
    {
        return new MailMessage()
            ->subject('Sample transactional mail')
            ->line('Sample content')
            ->action('Continue', $this->actionUrl);
    }
}
