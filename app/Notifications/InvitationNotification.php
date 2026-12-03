<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\GlobalSetting;
use App\Models\Invitation;
use App\Services\GlobalSettingsService;
use Illuminate\Notifications\Messages\MailMessage;

class InvitationNotification extends TransactionalMailNotification
{
    public function __construct(
        public readonly string $invitationId,
        #[\SensitiveParameter]
        public readonly string $token,
    ) {
        $this->afterCommit();
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return (
            Invitation::query()
                ->pending()
                ->whereKey($this->invitationId)
                ->where('token_hash', hash('sha256', $this->token))
                ->exists()
            && app(GlobalSettingsService::class)->canDeliver(GlobalSetting::EmailInvites)
        );
    }

    #[\Override]
    protected function mailContent(object $notifiable): MailMessage
    {
        return new MailMessage()
            ->subject(__('invitations.mail_subject'))
            ->line(__('invitations.mail_intro'))
            ->line(__('invitations.mail_expiry'))
            ->action(__('invitations.mail_action'), rtrim((string) (config('dashboard.origin') ?? config('app.url')), '/').config('dashboard.path').'/invitation?'.http_build_query(['token' => $this->token]));
    }
}
