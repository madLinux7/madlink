<?php

declare(strict_types=1);

namespace App\Services;

use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;

class SmtpConnectionTest
{
    /** @param array<string, mixed> $configuration */
    public function test(array $configuration, string $sender): void
    {
        $transport = $this->transport($configuration);
        try {
            $transport->start();
            $transport->executeCommand('MAIL FROM:<'.$sender.">\r\n", [250]);
            $transport->executeCommand("RSET\r\n", [250]);
        } finally {
            $transport->stop();
        }
    }

    /** @param array<string, mixed> $configuration */
    protected function transport(array $configuration): EsmtpTransport
    {
        $transport = new class(
            $configuration['host'],
            (int) $configuration['port'],
            $configuration['scheme'] === 'smtps',
        ) extends EsmtpTransport {
            #[\Override]
            public function start(): void
            {
                parent::start();
                if (! array_key_exists('AUTH', $this->getCapabilities())) {
                    throw new \RuntimeException('SMTP authentication is unavailable.');
                }
            }
        };
        $transport->setRequireTls(true);
        $transport->setUsername($configuration['username']);
        $transport->setPassword($configuration['password']);
        $transport->setLocalDomain($configuration['local_domain'] ?: 'localhost');
        $transport->getStream()->setTimeout(10);
        $transport
            ->getStream()
            ->setStreamOptions(['ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
            ]]);

        return $transport;
    }
}
