<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\MailAvailabilityService;
use App\Services\SmtpConnectionTest;
use App\Theming\ThemeRegistry;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

class MailAvailabilityTest extends TestCase
{
    private string $statusPath;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->statusPath = sys_get_temp_dir().'/madlink-mail-test-'.bin2hex(random_bytes(8)).'.json';
        config([
            'mail.runtime_status_path' => $this->statusPath,
            'mail.runtime_guard_path' => $this->statusPath.'.guard',
            'mail.explicit' => [],
        ]);
    }

    #[\Override]
    protected function tearDown(): void
    {
        File::delete([$this->statusPath, $this->statusPath.'.guard', $this->statusPath.'.guard.lock']);
        parent::tearDown();
    }

    private function configure(): void
    {
        $values = [
            'host' => 'smtp.example.com',
            'port' => 587,
            'username' => 'secret-user',
            'password' => 'secret-password',
            'from_address' => 'sender@example.com',
        ];
        config(['mail.explicit' => $values, 'mail.default' => 'smtp', 'mail.from.address' => $values['from_address']]);
        foreach (['host', 'port', 'username', 'password'] as $key) {
            config(['mail.mailers.smtp.'.$key => $values[$key]]);
        }
    }

    public function test_missing_corrupt_and_mismatched_status_fail_closed(): void
    {
        $this->configure();
        $this->mock(SmtpConnectionTest::class)->shouldReceive('test')->once();
        $mail = app(MailAvailabilityService::class);
        $this->assertFalse($mail->status()['available']);
        $this->assertTrue($mail->test()['available']);
        $this->assertTrue($mail->status()['available']);
        $payload = File::get($this->statusPath);
        $this->assertStringNotContainsString('secret', $payload);
        config(['mail.mailers.smtp.password' => 'changed']);
        $this->assertFalse($mail->status()['available']);
        File::put($this->statusPath, 'broken');
        $this->assertFalse($mail->status()['available']);
    }

    public function test_absent_and_incomplete_explicit_configuration_do_not_connect(): void
    {
        $this->mock(SmtpConnectionTest::class)->shouldNotReceive('test');
        $mail = app(MailAvailabilityService::class);
        $this->assertSame('mail_not_configured', $mail->test()['reason']);
        config(['mail.explicit.host' => 'smtp.example.com']);
        $this->assertSame('mail_invalid_configuration', $mail->test()['reason']);
        $this
            ->artisan('mail:test-connection')
            ->expectsOutput('📧 Invalid or incomplete email configuration ❌')
            ->assertSuccessful();
    }

    public function test_previous_success_is_invalidated_before_probe_and_errors_are_sanitized(): void
    {
        $this->configure();
        $mock = $this->mock(SmtpConnectionTest::class);
        $mock->shouldReceive('test')->once();
        $mail = app(MailAvailabilityService::class);
        $mail->test();
        $mock
            ->shouldReceive('test')
            ->once()
            ->andReturnUsing(function () use ($mail): void {
                $this->assertFalse($mail->status()['available']);
                throw new RuntimeException('SMTP authentication secret-user secret-password AUTH encoded-private-data');
            });
        $result = $mail->test();
        $this->assertFalse($result['available']);
        $this->assertSame('SMTP authentication failed.', $result['diagnostic']);
        $this->assertFalse($mail->status()['available']);
    }

    public function test_readonly_primary_status_does_not_leave_previous_success_active(): void
    {
        $this->configure();
        $directory = $this->statusPath.'-directory';
        mkdir($directory, 0o700);
        config(['mail.runtime_status_path' => $directory.'/status.json']);
        $this->mock(SmtpConnectionTest::class)->shouldReceive('test')->once();
        $mail = app(MailAvailabilityService::class);
        $mail->test();
        $success = File::get($directory.'/status.json');
        chmod($directory, 0o500);
        try {
            $this
                ->artisan('mail:test-connection')
                ->expectsOutput('📧 Invalid or incomplete email configuration ❌')
                ->assertSuccessful();
            $this->assertSame($success, File::get($directory.'/status.json'));
            $this->assertFalse(app(MailAvailabilityService::class)->status()['available']);
        } finally {
            chmod($directory, 0o700);
            unlink($directory.'/status.json');
            rmdir($directory);
        }
    }

    public function test_timeout_diagnostic_is_safe(): void
    {
        $this->configure();
        $this
            ->mock(SmtpConnectionTest::class)
            ->shouldReceive('test')
            ->andThrow(new RuntimeException('Connection timed out secret-user secret-password AUTH private-data'));
        $result = app(MailAvailabilityService::class)->test();
        $this->assertSame('SMTP connection timed out.', $result['diagnostic']);
        $this->assertFalse($result['available']);
    }

    public function test_mail_probe_precedes_theme_resolution_in_startup(): void
    {
        $script = File::get(base_path('docker/entrypoint.sh'));
        $this->assertLessThan(
            strpos($script, 'php artisan mail:test-connection'),
            strpos($script, 'php artisan config:clear'),
        );
        $this->assertLessThan(
            strpos($script, 'php artisan themes:scan'),
            strpos($script, 'php artisan mail:test-connection'),
        );
        $this->assertFalse(app()->resolved(ThemeRegistry::class));
    }
}
