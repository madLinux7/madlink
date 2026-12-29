<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/** Caddy accepts a filter for a field that does not exist, so only a real log line shows whether the filter works. */
final class DockerAccessLogTest extends TestCase
{
    private string $publicPath;

    private Process $server;

    private int $port;

    protected function setUp(): void
    {
        parent::setUp();

        $this->publicPath = sys_get_temp_dir().'/madlink-access-log-'.bin2hex(random_bytes(6));
        mkdir($this->publicPath);
        file_put_contents(
            $this->publicPath.'/frankenphp-worker.php',
            '<?php while (frankenphp_handle_request(static function (): void { echo "ok"; })) {}',
        );
        $this->port = $this->freePort();
        $this->server = new Process(['frankenphp', 'run', '-c', \dirname(__DIR__, 2).'/docker/octane.Caddyfile'], null, [
            'APP_PUBLIC_PATH' => $this->publicPath,
            'CADDY_GLOBAL_OPTIONS' => 'auto_https disable_redirects',
            'CADDY_SERVER_ADMIN_HOST' => '127.0.0.1',
            'CADDY_SERVER_ADMIN_PORT' => (string) $this->freePort(),
            'CADDY_SERVER_LOG_LEVEL' => 'INFO',
            'CADDY_SERVER_LOGGER' => 'json',
            'CADDY_SERVER_SERVER_NAME' => "http://127.0.0.1:{$this->port}",
            'CADDY_SERVER_WORKER_DIRECTIVE' => 'num 1',
            'XDG_CONFIG_HOME' => $this->publicPath,
            'XDG_DATA_HOME' => $this->publicPath,
        ]);
        $this->server->start();
    }

    protected function tearDown(): void
    {
        $this->server->stop(5);
        (new Process(['rm', '-rf', $this->publicPath]))->mustRun();

        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function secretParameters(): array
    {
        return ['signed upload address' => ['signature'], 'token in the address' => ['authorization']];
    }

    #[DataProvider('secretParameters')]
    public function test_secrets_in_an_address_stay_out_of_the_access_log(string $parameter): void
    {
        $this->waitForLog('serving initial configuration');
        $this->assertSame('ok', file_get_contents("http://127.0.0.1:{$this->port}/upload?page=1&{$parameter}=topsecret"));
        $this->waitForLog('handled request');

        $log = $this->server->getErrorOutput();
        $this->assertStringContainsString('/upload?', $log);
        $this->assertStringNotContainsString(
            'topsecret',
            $log,
            "The access log shows the value of `{$parameter}`. The filter in docker/octane.Caddyfile must name the field by its full path in the log line, `request>uri`, and list the parameter.",
        );
    }

    private function waitForLog(string $message): void
    {
        $end = microtime(true) + 15;
        while (! str_contains($this->server->getErrorOutput(), $message)) {
            $this->assertLessThan($end, microtime(true), "The server never logged \"{$message}\": ".$this->server->getErrorOutput());
            usleep(50_000);
        }
    }

    private function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $this->assertNotFalse($socket);
        $port = (int) explode(':', stream_socket_get_name($socket, false))[1];
        fclose($socket);

        return $port;
    }
}
