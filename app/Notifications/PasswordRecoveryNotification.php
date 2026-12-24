<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\GlobalSetting;
use App\Models\User;
use App\Services\GlobalSettingsService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Password;
use Override;
use SensitiveParameter;

class PasswordRecoveryNotification extends TransactionalMailNotification
{
    public function __construct(
        #[SensitiveParameter]
        public readonly string $token,
    ) {
        $this->afterCommit();
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        $user = User::query()->find($notifiable->id);

        return
            $user !== null
            && $user->hasActiveAccount()
            && Password::tokenExists($user, $this->token)
            && app(GlobalSettingsService::class)->canDeliver(GlobalSetting::ForgotPassword);
    }

    #[Override]
    protected function mailContent(object $notifiable): MailMessage
    {
        $reset = new class($this->token) extends ResetPassword
        {
            public function url(object $user): string
            {
                return $this->resetUrl($user);
            }
        };

        return new MailMessage()
            ->subject(__('recovery.mail_subject'))
            ->line(__('recovery.mail_intro'))
            ->line(__('recovery.mail_expiry'))
            ->action(__('recovery.mail_action'), $reset->url($notifiable));
    }
}
