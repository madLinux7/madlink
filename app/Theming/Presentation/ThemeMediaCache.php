<?php

declare(strict_types=1);

namespace App\Theming\Presentation;

use App\Theming\Distribution\ThemeStorage;
use Closure;
use Illuminate\Http\Response;
use RuntimeException;

final readonly class ThemeMediaCache
{
    public function __construct(
        private ThemeStorage $storage,
    ) {}

    /** @return array<string, mixed>|null */
    public function record(string $owner): ?array
    {
        return $this->storage->locked(function () use ($owner): ?array {
            $record = $this->records()[$owner] ?? null;
            if (! is_array($record) || ! is_array($record['value'] ?? null) || ! is_array($record['media'] ?? null)) {
                return null;
            }
            $directory = $this->directory();
            foreach ($record['media'] as $filename) {
                if (
                    ! is_string($filename)
                    || ! $this->isFilename($filename)
                    || ! is_file($directory.'/'.$filename)
                    || is_link($directory.'/'.$filename)
                ) {
                    return null;
                }
                if (
                    filesize($directory.'/'.$filename) > PresentationImage::MAX_BYTES
                    || ! hash_equals(substr($filename, 0, 64), hash_file('sha256', $directory.'/'.$filename))
                ) {
                    return null;
                }
            }

            return $record['value'];
        }, 'presentation');
    }

    /**
     * @param  Closure(Closure(string,string,string):string):array<string,mixed>  $build
     * @return array<string,mixed>
     */
    public function publish(string $owner, Closure $build): array
    {
        return $this->storage->locked(function () use ($owner, $build): array {
            $records = $this->records();
            $directory = $this->directory();
            $this->collect($records, $directory);
            $pending = [];
            $value = $build(function (string $path, string $bytes, string $mime) use (&$pending): string {
                $extension = match ($mime) {
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                    'image/gif' => 'gif',
                    default => throw new RuntimeException('Unsupported presentation media type.'),
                };
                if (PresentationImage::mime('image.'.$extension, $bytes) !== $mime) {
                    throw new RuntimeException('Invalid presentation media bytes.');
                }
                $filename = hash('sha256', $bytes).'.'.$extension;
                $pending[$filename] = $bytes;

                return route('theme-presentation-media.show', ['filename' => $filename], false);
            });
            $used = 0;
            foreach (glob($directory.'/*') ?: [] as $path) {
                if (! is_file($path) || is_link($path)) {
                    throw new RuntimeException('Unsafe presentation cache entry.');
                }
                $used += filesize($path);
            }
            foreach ($pending as $filename => $bytes) {
                $used += strlen($bytes) - (is_file($directory.'/'.$filename) ? filesize($directory.'/'.$filename) : 0);
            }
            if ($used > (int) config('theming.presentation_media_max_bytes', 512 * 1024 * 1024)) {
                throw new RuntimeException('Presentation media budget exceeded.');
            }
            $created = [];
            $temporary = null;
            $published = false;
            try {
                foreach ($pending as $filename => $bytes) {
                    $target = $directory.'/'.$filename;
                    if (
                        is_file($target)
                        && ! is_link($target)
                        && hash_file('sha256', $target) === hash('sha256', $bytes)
                    ) {
                        continue;
                    }
                    if (is_link($target) || file_exists($target) && ! is_file($target)) {
                        throw new RuntimeException('Unsafe existing presentation media.');
                    }
                    $replacing = is_file($target);
                    $temporary = $directory.'/write-'.bin2hex(random_bytes(12));
                    if (file_put_contents($temporary, $bytes) !== strlen($bytes) || ! rename($temporary, $target)) {
                        throw new RuntimeException('Cannot publish presentation media.');
                    }
                    $temporary = null;
                    if (! $replacing) {
                        $created[] = $target;
                    }
                }
                $records[$owner] = ['value' => $value, 'media' => array_keys($pending)];
                $this->storage->writeJson('presentation-cache', ['records' => $records]);
                $published = true;
                $this->collect($records, $directory);

                return $value;
            } finally {
                if ($temporary !== null && is_file($temporary)) {
                    unlink($temporary);
                }
                if (! $published) {
                    foreach ($created as $path) {
                        unlink($path);
                    }
                }
            }
        }, 'presentation');
    }

    /** @return list<string> */
    public function owners(string $namespace): array
    {
        return $this->storage->locked(fn (): array => array_values(array_filter(
            array_keys($this->records()),
            static fn (string $owner): bool => str_starts_with($owner, $namespace),
        )), 'presentation');
    }

    /** @param list<string> $owners */
    public function forgetExcept(string $namespace, array $owners): void
    {
        $this->storage->locked(function () use ($namespace, $owners): void {
            $records = array_filter(
                $this->records(),
                static fn (string $owner): bool => (
                    ! str_starts_with($owner, $namespace) || in_array($owner, $owners, true)
                ),
                ARRAY_FILTER_USE_KEY,
            );
            $this->storage->writeJson('presentation-cache', ['records' => $records]);
            $this->collect($records, $this->directory());
        }, 'presentation');
    }

    public function response(string $filename): Response
    {
        return $this->storage->locked(function () use ($filename): Response {
            abort_unless($this->isFilename($filename), 404);
            $referenced = array_any($this->records(), static fn (array $record): bool => in_array(
                $filename,
                $record['media'] ?? [],
                true,
            ));
            abort_unless($referenced, 404);
            $path = $this->directory().'/'.$filename;
            abort_if(! is_file($path) || is_link($path), 404);
            $bytes = file_get_contents($path);
            $mime = is_string($bytes) ? PresentationImage::mime($filename, $bytes) : null;
            abort_if($mime === null || ! hash_equals(substr($filename, 0, 64), hash('sha256', $bytes)), 404);

            return response($bytes, 200, [
                'Content-Type' => $mime,
                'Content-Length' => (string) strlen($bytes),
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'public, max-age=31536000, immutable',
                'ETag' => '"'.substr($filename, 0, 64).'"',
                'Cross-Origin-Resource-Policy' => 'same-origin',
                'Content-Security-Policy' => "default-src 'none'; sandbox",
            ]);
        }, 'presentation');
    }

    /** @return array<string,array{value:array<string,mixed>,media:list<string>}> */
    private function records(): array
    {
        $state = $this->storage->readJson('presentation-cache');

        return is_array($state['records'] ?? null) ? $state['records'] : [];
    }

    private function directory(): string
    {
        $directory = $this->storage->internal().'/presentation-media';
        if (
            is_link($directory)
            || ! is_dir($directory)
            && ! @mkdir($directory, 0o700)
            && ! is_dir($directory)
            || realpath($directory) !== $directory
        ) {
            throw new RuntimeException('Unsafe or unavailable presentation media directory.');
        }

        return $directory;
    }

    private function isFilename(string $filename): bool
    {
        return preg_match('/\A[a-f0-9]{64}\.(?:jpg|png|webp|gif)\z/', $filename) === 1;
    }

    /** @param array<string,array{value:array<string,mixed>,media:list<string>}> $records */
    private function collect(array $records, string $directory): void
    {
        $referenced = [];
        foreach ($records as $record) {
            foreach ($record['media'] ?? [] as $filename) {
                $referenced[$filename] = true;
            }
        }
        foreach (glob($directory.'/*') ?: [] as $path) {
            if (! (! isset($referenced[basename($path)]) && (is_file($path) || is_link($path)))) {
                continue;
            }

            unlink($path);
        }
    }
}
