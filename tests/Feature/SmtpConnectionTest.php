<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\SmtpConnectionTest as Probe;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class SmtpConnectionTest extends TestCase
{
    private string $certificate;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        $csr = openssl_csr_new(['commonName' => 'localhost'], $key);
        $certificate = openssl_csr_sign($csr, null, $key, 1);
        openssl_x509_export($certificate, $public);
        openssl_pkey_export($key, $private);
        $this->certificate = tempnam(sys_get_temp_dir(), 'smtp-cert-');
        file_put_contents($this->certificate, $public.$private);
    }

    #[\Override]
    protected function tearDown(): void
    {
        unlink($this->certificate);
        parent::tearDown();
    }

    #[DataProvider('scenarios')]
    public function test_tls_login_sender_and_abort_without_message(string $scenario, bool $success): void
    {
        $server = <<<'SERVER'
            $context = stream_context_create(['ssl' => ['local_cert' => $argv[1]]]);
            $listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $error, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
            echo stream_socket_get_name($listener, false)."\n"; flush();
            $connection = stream_socket_accept($listener, 5);
            if (!$connection) { exit(2); }
            stream_set_timeout($connection, 3);
            if ($argv[2] === 'timeout') {
                usleep(600000);
                echo json_encode(['secure' => false, 'commands' => []]);
                fclose($connection); fclose($listener); exit;
            }
            fwrite($connection, "220 localhost ESMTP\r\n");
            $secure = false;
            $login = 0;
            $commands = [];
            while (($line = fgets($connection)) !== false) {
                $verb = strtoupper(strtok(trim($line), ' '));
                if ($login === 1) { fwrite($connection, "334 UGFzc3dvcmQ6\r\n"); $login = 2; continue; }
                if ($login === 2) { fwrite($connection, $argv[2] === 'auth-failure' ? "535 Authentication rejected\r\n" : "235 Authenticated\r\n"); $login = 0; continue; }
                $commands[] = $verb;
                if ($verb === 'EHLO') {
                    fwrite($connection, "250-localhost\r\n".(!$secure && $argv[2] !== 'no-tls' ? "250-STARTTLS\r\n" : '').($argv[2] !== 'no-auth' ? "250 AUTH LOGIN\r\n" : "250 OK\r\n"));
                } elseif ($verb === 'STARTTLS') {
                    fwrite($connection, "220 Start TLS\r\n");
                    if (!@stream_socket_enable_crypto($connection, true, STREAM_CRYPTO_METHOD_TLS_SERVER)) { break; }
                    $secure = true;
                } elseif ($verb === 'AUTH') { fwrite($connection, "334 VXNlcm5hbWU6\r\n"); $login = 1;
                } elseif ($verb === 'MAIL') { fwrite($connection, $argv[2] === 'sender-failure' ? "550 Sender rejected\r\n" : "250 Sender accepted\r\n");
                } elseif ($verb === 'RSET') { fwrite($connection, "250 Reset\r\n");
                } elseif ($verb === 'QUIT') { fwrite($connection, "221 Bye\r\n"); break;
                } else { fwrite($connection, "500 Unexpected command\r\n"); }
            }
            echo json_encode(['secure' => $secure, 'commands' => $commands]);
            fclose($connection); fclose($listener);
            SERVER;
        $process = new Process([PHP_BINARY, '-r', $server, $this->certificate, $scenario]);
        $process->setTimeout(8)->start();
        $address = '';
        $deadline = microtime(true) + 3;
        while (! str_contains($process->getOutput(), "\n")) {
            if (microtime(true) > $deadline) {
                $this->fail('SMTP fixture did not start.');
            }
            usleep(1000);
        }
        $address = trim(explode("\n", $process->getOutput())[0]);
        $port = (int) substr(strrchr($address, ':'), 1);
        $probe = new class($this->certificate, $scenario !== 'untrusted', $scenario === 'timeout') extends Probe {
            public function __construct(
                private string $certificate,
                private bool $trusted,
                private bool $shortTimeout,
            ) {}

            #[\Override]
            protected function transport(array $configuration): EsmtpTransport
            {
                $transport = parent::transport($configuration);
                if ($this->trusted) {
                    $options = $transport->getStream()->getStreamOptions();
                    $options['ssl']['cafile'] = $this->certificate;
                    $transport->getStream()->setStreamOptions($options);
                }
                if ($this->shortTimeout) {
                    $transport->getStream()->setTimeout(0.1);
                }

                return $transport;
            }

            public function configured(array $configuration): EsmtpTransport
            {
                return $this->transport($configuration);
            }
        };
        $configuration = [
            'host' => 'localhost',
            'port' => $port,
            'scheme' => 'smtp',
            'username' => 'fixture-user',
            'password' => 'fixture-password',
            'local_domain' => 'localhost',
        ];
        $configured = $probe->configured($configuration);
        $this->assertTrue($configured->isTlsRequired());
        $this->assertSame($scenario === 'timeout' ? 0.1 : 10.0, $configured->getStream()->getTimeout());
        $this->assertTrue($configured->getStream()->getStreamOptions()['ssl']['verify_peer']);
        $this->assertTrue($configured->getStream()->getStreamOptions()['ssl']['verify_peer_name']);
        try {
            $failure = null;
            try {
                $probe->test($configuration, 'sender@example.com');
            } catch (\Throwable $exception) {
                $failure = $exception;
            }
            $this->assertSame($success, $failure === null);
            if ($scenario === 'timeout') {
                $this->assertStringContainsString('timed out', $failure->getMessage());
            }
            $process->wait();
            $result = json_decode(explode("\n", $process->getOutput(), 2)[1], true);
            $this->assertNotContains('RCPT', $result['commands']);
            $this->assertNotContains('DATA', $result['commands']);
            if ($success) {
                $this->assertTrue($result['secure']);
                $this->assertSame(['EHLO', 'STARTTLS', 'EHLO', 'AUTH', 'MAIL', 'RSET', 'QUIT'], $result['commands']);
            }
        } finally {
            $process->stop();
        }
    }

    public static function scenarios(): array
    {
        return [
            ['success',        true],
            ['no-tls',         false],
            ['no-auth',        false],
            ['auth-failure',   false],
            ['sender-failure', false],
            ['untrusted',      false],
            ['timeout',        false],
        ];
    }
}
