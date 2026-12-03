<?php

declare(strict_types=1);

namespace App\Theming\Distribution;

use Closure;
use RuntimeException;

final class ThemeStorage
{
    /** @var array<string, resource> Active locks are released after their outermost operation. */
    private static array $locks = [];

    public function __construct(
        private readonly ?string $basePath = null,
    ) {}

    public function root(): string
    {
        return rtrim($this->basePath ?? (string) config('theming.path'), '/');
    }

    public function internal(): string
    {
        $root = $this->root();
        $this->ensureDirectory($root, 0o755);
        $path = $root.'/.madlink';
        if (realpath($root) !== $root || is_link($path)) {
            throw new RuntimeException('Theme storage must not contain linked paths.');
        }
        $this->ensureDirectory($path, 0o700);
        if (is_link($path)) {
            throw new RuntimeException('Theme storage must not contain linked paths.');
        }

        return $path;
    }

    private function ensureDirectory(string $path, int $mode): void
    {
        if (! is_dir($path) && ! @mkdir($path, $mode, true) && ! is_dir($path)) {
            throw new RuntimeException('Cannot create theme storage directory.');
        }
    }

    public function locked(Closure $operation, string $name = 'mutation', float $timeout = 120): mixed
    {
        $path = $this->internal().'/'.$name.'.lock';
        if (is_link($path) || file_exists($path) && ! is_file($path)) {
            throw new RuntimeException('Unsafe theme lock.');
        }
        if (isset(self::$locks[$path])) {
            return $operation();
        }
        $lock = fopen($path, 'c');
        if ($lock === false) {
            throw new RuntimeException('Cannot open theme lock.');
        }
        $deadline = microtime(true) + $timeout;
        try {
            while (! flock($lock, LOCK_EX | LOCK_NB)) {
                if (microtime(true) >= $deadline) {
                    throw new RuntimeException(
                        $timeout <= 0
                            ? 'Another theme operation is in progress. Retry when it finishes.'
                            : 'Timed out waiting for another theme operation.',
                    );
                }
                usleep($name === 'mutation' ? 1000 : 100_000);
            }

            self::$locks[$path] = $lock;
            if ($name === 'mutation') {
                (new ThemeUpdateRecovery($this))->recover();
            }

            return $operation();
        } finally {
            unset(self::$locks[$path]);
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function busy(string $name): bool
    {
        $path = $this->internal().'/'.$name.'.lock';
        if (isset(self::$locks[$path])) {
            return true;
        }
        if (is_link($path)) {
            throw new RuntimeException('Unsafe theme lock.');
        }
        $lock = fopen($path, 'c');
        if ($lock === false) {
            throw new RuntimeException('Cannot open theme lock.');
        }
        try {
            $available = flock($lock, LOCK_EX | LOCK_NB);
            if ($available) {
                flock($lock, LOCK_UN);
            }

return ! $available;
        } finally {
            fclose($lock);
        }
    }

    public function generation(): ?string
    {
        $generation = $this->readJson('generation');

        return is_string($generation['value'] ?? null) ? $generation['value'] : null;
    }

    public function signal(): void
    {
        $this->writeJson('generation', ['value' => bin2hex(random_bytes(16))]);
    }

    public function writeJson(string $name, array $value): void
    {
        $directory = $this->internal();
        $temporary = $directory.'/write-'.bin2hex(random_bytes(12));
        try {
            $bytes = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
            if (
                file_put_contents($temporary, $bytes) !== strlen($bytes)
                || ! rename($temporary, $directory.'/'.$name.'.json')
            ) {
                throw new RuntimeException('Cannot persist theme metadata.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    public function readJson(string $name): ?array
    {
        $path = $this->root().'/.madlink/'.$name.'.json';
        if (! is_file($path) || is_link($path)) {
            return null;
        }
        try {
            $value = json_decode(file_get_contents($path), true, 64, JSON_THROW_ON_ERROR);

            return is_array($value) ? $value : null;
        } catch (\JsonException) {
            return null;
        }
    }
}
