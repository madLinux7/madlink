<?php

declare(strict_types=1);

namespace Tests\Feature;

use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RetentionConfigTest extends TestCase
{
    private const array KEYS = ['ANALYTICS_RETENTION_DAYS', 'AUDIT_RETENTION_DAYS'];

    /** @var array<string, array{mixed, mixed, string|false}> */
    private array $original = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::KEYS as $key) {
            $this->original[$key] = [$_ENV[$key] ?? null, $_SERVER[$key] ?? null, getenv($key)];
        }
    }

    #[Override]
    protected function tearDown(): void
    {
        foreach ($this->original as $key => [$env, $server, $process]) {
            $this->setEnv($key, null);
            if ($env !== null) {
                $_ENV[$key] = $env;
            }
            if ($server !== null) {
                $_SERVER[$key] = $server;
            }
            if ($process !== false) {
                putenv("{$key}={$process}");
            }
        }
        parent::tearDown();
    }

    public static function validValues(): iterable
    {
        yield 'unset keeps the default' => [null, 400];
        yield 'number of days' => ['30', 30];
        yield 'null disables pruning' => ['null', null];
    }

    #[DataProvider('validValues')]
    public function test_retention_days_are_read_from_the_environment(?string $value, ?int $expected): void
    {
        foreach (self::KEYS as $key) {
            $this->setEnv($key, $value);
        }

        $config = require config_path('madlink.php');

        $this->assertSame($expected, $config['analytics_retention_days']);
        $this->assertSame($expected, $config['audit_retention_days']);
    }

    public static function invalidValues(): iterable
    {
        yield 'empty' => [''];
        yield 'zero' => ['0'];
        yield 'negative' => ['-1'];
        yield 'not a number' => ['abc'];
        yield 'unit suffix' => ['30d'];
        yield 'boolean' => ['true'];
        yield 'overflows the cutoff date' => ['9223372036854775807'];
    }

    #[DataProvider('invalidValues')]
    public function test_an_invalid_retention_period_stops_the_boot(string $value): void
    {
        $this->setEnv('AUDIT_RETENTION_DAYS', $value);

        $this->expectException(InvalidArgumentException::class);
        require config_path('madlink.php');
    }

    private function setEnv(string $key, ?string $value): void
    {
        if ($value === null) {
            unset($_ENV[$key], $_SERVER[$key]);
            putenv($key);
        } else {
            $_ENV[$key] = $_SERVER[$key] = $value;
        }
    }
}
