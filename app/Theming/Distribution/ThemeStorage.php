<?php

declare(strict_types=1);

namespace App\Theming\Distribution;

use Closure;
use JsonException;
use RuntimeException;

final class ThemeStorage
{
    public const float TIMEOUT = 120;

    /** @var array<string, array{handle: resource, shared: bool}> Active locks are released after their outermost operation. */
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

    /**
     * Shared holders only read; an exclusive holder may change packages. A shared request inside
     * either mode runs; an exclusive request inside a shared one throws, because upgrading would
     * deadlock two readers that both try it.
     *
     * A waiting writer holds the gate exclusively, so new readers queue behind it instead of
     * starving it. Readers hold the gate only until they own the main lock.
     *
     * @template T
     *
     * @param  Closure(): T  $operation
     * @return T
     */
    public function locked(
        Closure $operation,
        string $name = 'mutation',
        float $timeout = self::TIMEOUT,
        bool $shared = false,
    ): mixed {
        $path = $this->internal().'/'.$name.'.lock';
        if (isset(self::$locks[$path])) {
            if (! $shared && self::$locks[$path]['shared']) {
                throw new RuntimeException('An exclusive theme lock cannot be taken inside a shared one.');
            }

            return $operation();
        }
        $deadline = microtime(true) + $timeout;
        $wait = fn ($lock) => $this->acquire($lock, $shared ? LOCK_SH : LOCK_EX, $deadline, $timeout, $name);
        $gate = $this->open($this->internal().'/'.$name.'.gate');
        $lock = null;
        try {
            $wait($gate);
            $lock = $this->open($path);
            $wait($lock);
            if ($shared) {
                $this->release($gate);
                $gate = null;
            }

            self::$locks[$path] = ['handle' => $lock, 'shared' => $shared];
            if ($name === 'mutation' && ! $shared) {
                (new ThemeUpdateRecovery($this))->recover();
            }

            return $operation();
        } finally {
            unset(self::$locks[$path]);
            if ($lock !== null) {
                $this->release($lock);
            }
            if ($gate !== null) {
                $this->release($gate);
            }
        }
    }

    public function holds(string $name = 'mutation'): bool
    {
        return isset(self::$locks[$this->internal().'/'.$name.'.lock']);
    }

    public function holdsShared(string $name = 'mutation'): bool
    {
        return self::$locks[$this->internal().'/'.$name.'.lock']['shared'] ?? false;
    }

    /** @return resource */
    private function open(string $path)
    {
        if (is_link($path) || file_exists($path) && ! is_file($path)) {
            throw new RuntimeException('Unsafe theme lock.');
        }
        $lock = fopen($path, 'c');
        if ($lock === false) {
            throw new RuntimeException('Cannot open theme lock.');
        }

        return $lock;
    }

    /** @param resource $lock */
    private function acquire($lock, int $mode, float $deadline, float $timeout, string $name): void
    {
        while (! flock($lock, $mode | LOCK_NB)) {
            if (microtime(true) >= $deadline) {
                throw new RuntimeException(
                    $timeout <= 0
                        ? 'Another theme operation is in progress. Retry when it finishes.'
                        : 'Timed out waiting for another theme operation.',
                );
            }
            usleep($name === 'mutation' ? 1000 : 100_000);
        }
    }

    /** @param resource $lock */
    private function release($lock): void
    {
        flock($lock, LOCK_UN);
        fclose($lock);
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

        return \is_string($generation['value'] ?? null) ? $generation['value'] : null;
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
                file_put_contents($temporary, $bytes) !== \strlen($bytes)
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

            return \is_array($value) ? $value : null;
        } catch (JsonException) {
            return null;
        }
    }
}
