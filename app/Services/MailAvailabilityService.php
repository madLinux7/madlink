<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

class MailAvailabilityService
{
    public function __construct(
        private readonly SmtpConnectionTest $smtp,
    ) {}

    public function fingerprint(): string
    {
        return hash_hmac(
            'sha256',
            json_encode([
                $this->runtimeIdentity(),
                config('mail.explicit'),
                config('mail.default'),
                config('mail.mailers.smtp'),
                config('mail.from'),
            ], JSON_THROW_ON_ERROR),
            (string) config('app.key'),
        );
    }

    /** @return array{available: bool, reason: string|null} */
    public function status(): array
    {
        try {
            clearstatcache(true, $this->guardPath());
            clearstatcache(true, $this->path());
            if (is_file($this->guardPath())) {
                return ['available' => false, 'reason' => 'mail_not_verified'];
            }
            $state = json_decode(File::get($this->path()), true, 8, JSON_THROW_ON_ERROR);
            if (! is_array($state) || ($state['fingerprint'] ?? null) !== $this->fingerprint()) {
                return ['available' => false, 'reason' => 'mail_not_verified'];
            }
            if (($state['available'] ?? null) === true) {
                return ['available' => true, 'reason' => null];
            }
            $reason = $state['reason'] ?? null;

            return [
                'available' => false,
                'reason' => in_array(
                    $reason,
                    ['mail_not_configured', 'mail_invalid_configuration', 'mail_connection_failed'],
                    true,
                )
                    ? $reason
                    : 'mail_not_verified',
            ];
        } catch (Throwable) {
            return ['available' => false, 'reason' => 'mail_not_verified'];
        }
    }

    /** @return array{available: bool, reason: string|null, diagnostic: string|null} */
    public function test(): array
    {
        $guard = $this->guardPath();
        $lock = fopen($guard.'.lock', 'c');
        if ($lock === false || ! flock($lock, LOCK_EX)) {
            $this->block($guard);
            throw new RuntimeException('Unable to lock mail availability test.');
        }
        chmod($guard.'.lock', 0o600);
        try {
            $this->block($guard);
            $result = $this->probe();
            if (! unlink($guard)) {
                throw new RuntimeException('Unable to publish mail availability status.');
            }

            return $result;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @return array{available: bool, reason: string|null, diagnostic: string|null} */
    private function probe(): array
    {
        $fingerprint = $this->fingerprint();
        if (is_file($this->path()) && ! unlink($this->path())) {
            throw new RuntimeException('Unable to invalidate mail availability status.');
        }
        $this->store(false, 'mail_not_verified', $fingerprint);
        $explicit = config('mail.explicit', []);
        $reason = 'mail_not_configured';
        $diagnostic = null;
        $available = false;
        if (collect($explicit)->contains(fn ($value): bool => $value !== null && $value !== '')) {
            $reason = 'mail_invalid_configuration';
            if ($this->validConfiguration()) {
                try {
                    $this->smtp->test(config('mail.mailers.smtp'), config('mail.from.address'));
                    $available = true;
                    $reason = null;
                } catch (Throwable $exception) {
                    $reason = 'mail_connection_failed';
                    $diagnostic = $this->diagnostic($exception);
                }
            }
        }
        $this->store($available, $reason, $fingerprint);

        return compact('available', 'reason', 'diagnostic');
    }

    private function validConfiguration(): bool
    {
        $explicit = config('mail.explicit', []);
        foreach (['host', 'port', 'username', 'password', 'from_address'] as $key) {
            if (! is_scalar($explicit[$key] ?? null) || trim((string) $explicit[$key]) === '') {
                return false;
            }
        }
        $smtp = config('mail.mailers.smtp');
        $port = filter_var($smtp['port'], FILTER_VALIDATE_INT);

        return (
            config('mail.default') === 'smtp'
            && empty($smtp['url'])
            && in_array($smtp['scheme'], ['smtp', 'smtps'], true)
            && $port !== false
            && $port > 0
            && $port <= 65_535
            && preg_match('/^[a-zA-Z0-9.-]+$/D', $smtp['host']) === 1
            && filter_var(config('mail.from.address'), FILTER_VALIDATE_EMAIL) !== false
            && ! preg_match('/[\r\n]/', config('mail.from.address'))
            && ($smtp['require_tls'] ?? false) === true
            && ($smtp['verify_peer'] ?? true) === true
            && ($smtp['verify_peer_name'] ?? true) === true
            && $smtp['username'] !== '0'
            && preg_match('/^[a-zA-Z0-9.\[\]:-]+$/D', $smtp['local_domain'] ?: 'localhost') === 1
        );
    }

    private function diagnostic(Throwable $exception): string
    {
        $message = strtolower($exception->getMessage());

        return match (true) {
            str_contains($message, 'timed out'), str_contains($message, 'timeout') => 'SMTP connection timed out.',
            str_contains($message, 'certificate') => 'SMTP TLS certificate verification failed.',
            str_contains($message, 'authenticat') => 'SMTP authentication failed.',
            str_contains($message, 'starttls'), str_contains($message, 'tls') => 'SMTP secure connection failed.',
            str_contains($message, 'expected response code') => 'SMTP command rejected.',
            default => 'SMTP connection failed.',
        };
    }

    private function runtimeIdentity(): string
    {
        $stat = @file_get_contents('/proc/1/stat');
        $boot = @file_get_contents('/proc/sys/kernel/random/boot_id');
        if ($stat === false || $boot === false) {
            return 'portable';
        }
        $fields = explode(' ', substr($stat, strrpos($stat, ')') + 2));

        return trim($boot).':'.($fields[19] ?? 'unknown');
    }

    private function guardPath(): string
    {
        return (string) config(
            'mail.runtime_guard_path',
            sys_get_temp_dir()
            .'/madlink-mail-'
            .hash_hmac('sha256', $this->path(), (string) config('app.key'))
            .'.blocked',
        );
    }

    private function block(string $guard): void
    {
        $temporary = tempnam(dirname($guard), '.mail-guard-');
        if ($temporary === false) {
            throw new RuntimeException('Unable to invalidate mail availability status.');
        }
        try {
            chmod($temporary, 0o600);
            File::put($temporary, 'blocked');
            if (! rename($temporary, $guard)) {
                throw new RuntimeException('Unable to invalidate mail availability status.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    private function path(): string
    {
        return (string) config('mail.runtime_status_path');
    }

    private function store(bool $available, ?string $reason, string $fingerprint): void
    {
        File::ensureDirectoryExists(dirname($this->path()), 0o700);
        $temporary = tempnam(dirname($this->path()), '.mail-status-');
        if ($temporary === false) {
            throw new RuntimeException('Unable to write mail availability status.');
        }
        try {
            chmod($temporary, 0o600);
            File::put($temporary, json_encode(compact('available', 'reason', 'fingerprint'), JSON_THROW_ON_ERROR));
            if (! rename($temporary, $this->path())) {
                throw new RuntimeException('Unable to publish mail availability status.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }
}
