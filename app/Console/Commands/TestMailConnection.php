<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\MailAvailabilityService;
use Illuminate\Console\Command;
use Throwable;

class TestMailConnection extends Command
{
    protected $signature = 'mail:test-connection';

    protected $description = 'Verify SMTP TLS, authentication and sender without sending a message';

    public function handle(MailAvailabilityService $mail): int
    {
        try {
            $result = $mail->test();
            $this->line(match ($result['reason']) {
                null => '📧 Successfully connected to '.config('mail.from.address').' — email feature active ✅',
                'mail_not_configured' => '📧 No email configuration set ❎',
                default => '📧 Invalid or incomplete email configuration ❌',
            });
            if ($result['diagnostic'] !== null) {
                $this->line($result['diagnostic']);
            }
        } catch (Throwable) {
            $this->line('📧 Invalid or incomplete email configuration ❌');
            $this->line('Unable to publish mail availability status.');
        }

        return self::SUCCESS;
    }
}
