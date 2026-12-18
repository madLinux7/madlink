<?php

declare(strict_types=1);

namespace App\Theming;

use App\Theming\Assets\ThemePackage;
use App\Theming\Distribution\ThemeStorage;
use Closure;
use FilesystemIterator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\ValidationException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use UnexpectedValueException;

final class ThemeRegistry
{
    /** @var array<string, Theme> */
    private array $themes = [];

    /** @var array<string, string> */
    private array $revisions = [];

    /** @var array<string, list<string>> */
    private array $bladePaths = [];

    private bool $scanned = false;

    private ?string $generation = null;

    public function __construct(
        private readonly string $basePath,
        private readonly ThemeValidator $validator = new ThemeValidator,
        private readonly bool $watch = true,
    ) {}

    /**
     * Keep package selection, presentation preparation and response bytes in one generation.
     *
     * @template T
     *
     * @param  Closure(): T  $operation
     * @return T
     */
    public function locked(Closure $operation, bool $shared = false): mixed
    {
        $storage = new ThemeStorage($this->basePath);
        if (! $shared || $storage->heldMode() !== null) {
            return $storage->locked($operation, shared: $shared);
        }

        // Only the outermost read decides whether to scan; scanning needs the exclusive lock.
        $deadline = microtime(true) + 120;
        while (true) {
            [$fresh, $result] = $storage->locked(
                fn (): array => $this->stale($storage) ? [false, null] : [true, $operation()],
                timeout: max(0, $deadline - microtime(true)),
                shared: true,
            );
            if ($fresh) {
                return $result;
            }
            if (microtime(true) >= $deadline) {
                throw new RuntimeException('Timed out waiting for another theme operation.');
            }
            $storage->locked($this->refresh(...), timeout: max(0, $deadline - microtime(true)));
        }
    }

    /**
     * Rescan under the exclusive lock, then run the operation under the shared one, so a save
     * blocks package removal without pausing public pages for longer than the rescan.
     *
     * @template T
     *
     * @param  Closure(): T  $operation
     * @return T
     */
    public function lockedAfterRescan(Closure $operation): mixed
    {
        $this->scan();

        return $this->locked($operation, shared: true);
    }

    public function scan(): void
    {
        $storage = new ThemeStorage($this->basePath);
        $storage->locked(function () use ($storage): void {
            $this->scanPackages();
            $this->generation = $storage->generation();
        });
    }

    private function scanPackages(): void
    {
        View::replaceNamespace('themes', $this->basePath);
        $revisions = $this->snapshot();
        $themes = [];
        $bladePaths = [];
        foreach ($revisions as $slug => $revision) {
            $path = $this->basePath.'/'.$slug;
            $themes[$slug] = $this->validator->validate($path);
            $bladePaths[$slug] = $this->viewsIn($path);
            if (($this->revisions[$slug] ?? null) !== $revision) {
                $this->invalidateViews([...($this->bladePaths[$slug] ?? []), ...$bladePaths[$slug]]);
            }
        }
        foreach (array_diff_key($this->bladePaths, $bladePaths) as $paths) {
            $this->invalidateViews($paths);
        }

        $this->themes = $themes;
        $this->revisions = $revisions;
        $this->bladePaths = $bladePaths;
        $this->scanned = true;
    }

    /** @return array<string, Theme> */
    public function all(): array
    {
        return $this->locked(function (): array {
            $this->refresh();

            return array_filter($this->themes, static fn (Theme $theme): bool => $theme->valid);
        }, shared: true);
    }

    /** @return array<string, Theme> */
    public function withFaulty(): array
    {
        return $this->locked(function (): array {
            $this->refresh();

            return $this->themes;
        }, shared: true);
    }

    public function get(string $slug): ?Theme
    {
        return $this->locked(function () use ($slug): ?Theme {
            $this->refresh();
            $theme = $this->themes[$slug] ?? null;

            return $theme?->valid ? $theme : null;
        }, shared: true);
    }

    public function requireAvailable(string $slug, string $field = 'theme', ?string $locale = null): Theme
    {
        // Under the shared lock the outermost read has already rescanned what changed.
        if (new ThemeStorage($this->basePath)->heldMode() !== 'shared') {
            $this->scan();
        }
        $theme = $this->get($slug);
        if ($theme === null) {
            throw ValidationException::withMessages([
                $field => [__('messages.theme_unavailable', [], $locale)],
            ]);
        }

        return $theme;
    }

    public function isValid(string $slug): bool
    {
        return $this->get($slug) !== null;
    }

    /** @return list<string> */
    public function validSlugs(): array
    {
        return array_keys($this->all());
    }

    private function refresh(): void
    {
        $storage = new ThemeStorage($this->basePath);
        if ($storage->heldMode() !== 'shared' && $this->stale($storage)) {
            $this->scan();
        }
    }

    /** A leftover update journal is stale too: only the exclusive lock recovers it. */
    private function stale(ThemeStorage $storage): bool
    {
        return ! $this->scanned
            || $storage->generation() !== $this->generation
            || glob($storage->internal().'/update-journal-*.json') !== []
            || $this->watch
            && $this->snapshot() !== $this->revisions;
    }

    /** @return array<string, string> */
    private function snapshot(): array
    {
        clearstatcache();
        $revisions = [];
        if (! is_dir($this->basePath) || ! is_readable($this->basePath)) {
            return [];
        }
        $package = new ThemePackage;
        foreach (@scandir($this->basePath) ?: [] as $entry) {
            if (
                ! (
                    ! str_starts_with($entry, '.')
                    && (
                        is_dir($this->basePath.'/'.$entry)
                        || is_link($this->basePath.'/'.$entry)
                    )
                )
            ) {
                continue;
            }

            $revisions[$entry] = $package->revision($this->basePath.'/'.$entry);
        }

        return $revisions;
    }

    /** @return list<string> */
    private function viewsIn(string $path): array
    {
        if (! is_dir($path) || ! is_readable($path) || is_link($path)) {
            return [];
        }
        $paths = [];
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
                flags: RecursiveIteratorIterator::CATCH_GET_CHILD,
            );
        } catch (UnexpectedValueException) {
            return [];
        }
        foreach ($iterator as $file) {
            if (! ($file->isFile() && ! $file->isLink() && str_ends_with($file->getFilename(), '.blade.php'))) {
                continue;
            }

            $paths[] = $file->getPathname();
        }

        return $paths;
    }

    /** @param list<string> $paths */
    private function invalidateViews(array $paths): void
    {
        foreach (array_unique($paths) as $path) {
            $compiled = Blade::getCompiledPath($path);
            if (is_file($compiled)) {
                if (\function_exists('opcache_invalidate')) {
                    opcache_invalidate($compiled, true);
                }
                @unlink($compiled);
            }
        }
        View::getEngineResolver()->resolve('blade')->forgetCompiledOrNotExpired();
        View::getFinder()->flush();
    }
}
