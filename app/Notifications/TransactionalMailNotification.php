<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Jobs\Middleware\SanitizeMailFailure;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Mail;
use LogicException;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;

#[Tries(3)]
#[Timeout(30)]
#[Backoff(10, 30, 60)]
abstract class TransactionalMailNotification extends Notification implements ShouldBeEncrypted, ShouldQueueAfterCommit
{
    use Queueable;

    /** @return list<string> */
    final public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /** @return array{mail: string} */
    final public function viaQueues(): array
    {
        return ['mail' => 'mail'];
    }

    /** @return list<object> */
    final public function middleware(object $notifiable, string $channel): array
    {
        return [new SanitizeMailFailure];
    }

    final public function toMail(object $notifiable): MailMessage
    {
        $message = $this->mailContent($notifiable);
        $mailer = $message->mailer ?? config('mail.default');

        if (app()->isProduction()) {
            $transport = Mail::mailer($mailer)->getSymfonyTransport();
            if (! $transport instanceof EsmtpTransport || ! $transport->isTlsRequired()) {
                throw new LogicException('Transactional mail requires SMTP with mandatory TLS in production.');
            }

            $ssl = $transport->getStream()->getStreamOptions()['ssl'] ?? [];
            if (($ssl['verify_peer'] ?? true) !== true || ($ssl['verify_peer_name'] ?? true) !== true) {
                throw new LogicException('Transactional mail requires TLS certificate verification.');
            }
        }

        return $message
            ->mailer($mailer)
            ->markdown('mail.transactional');
    }

    abstract protected function mailContent(object $notifiable): MailMessage;
}
