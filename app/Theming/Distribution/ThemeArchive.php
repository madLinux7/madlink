<?php

declare(strict_types=1);

namespace App\Theming\Distribution;

use Illuminate\Support\Facades\File;
use RuntimeException;

/** Strict ustar reader: accepts Git global commit metadata, rejects path extensions and duplicate paths and every link before writing. */
final class ThemeArchive
{
    /** @return array<string, string> */
    public function files(string $gzip, string $slug): array
    {
        if (strlen($gzip) > CommitClient::MAX_BYTES) {
            throw new RuntimeException('Compressed theme exceeds limit.');
        }
        set_error_handler(static function (): never {
            throw new RuntimeException('Invalid gzip stream.');
        });
        try {
            $tar = gzdecode($gzip, 27 * 1024 * 1024);
        } finally {
            restore_error_handler();
        }
        if ($tar === false || strlen($tar) > (27 * 1024 * 1024) || (strlen($tar) % 512) !== 0) {
            throw new RuntimeException('Invalid or oversized gzip/tar package.');
        }
        $files = [];
        $seen = [];
        $bytes = 0;
        for ($offset = 0; ($offset + 512) <= strlen($tar);) {
            $header = substr($tar, $offset, 512);
            $offset += 512;
            if ($header === str_repeat("\0", 512)) {
                if ((strlen($tar) - $offset) < 512 || trim(substr($tar, $offset), "\0") !== '') {
                    throw new RuntimeException('Invalid archive end marker.');
                }

                return $files;
            }
            $checksum = $this->octal(substr($header, 148, 8));
            $checked = substr_replace($header, str_repeat(' ', 8), 148, 8);
            if (array_sum(unpack('C*', $checked)) !== $checksum || substr($header, 257, 6) !== "ustar\0") {
                throw new RuntimeException('Archive header checksum or format is invalid.');
            }
            $name = rtrim(substr($header, 0, 100), "\0");
            $prefix = rtrim(substr($header, 345, 155), "\0");
            $name = ($prefix === '' ? '' : $prefix.'/').$name;
            $type = $header[156];
            $size = $this->octal(substr($header, 124, 12));
            if (
                $type === 'g'
                && $offset === 512
                && $name === 'pax_global_header'
                && $size === 52
                && preg_match('/\A52 comment=[a-f0-9]{40}\n\z/', substr($tar, $offset, $size)) === 1
                && trim(substr($header, 157, 100), "\0") === ''
            ) {
                $offset += 512;
                continue;
            }
            if (
                isset($seen[$name])
                || count($seen) >= 1024
                || preg_match('/\A[a-zA-Z0-9_-][a-zA-Z0-9_.-]*(?:\/[a-zA-Z0-9_-][a-zA-Z0-9_.-]*)*\/?\z/', $name) !== 1
                || substr_count($name, '/') > 32
                || $name !== $slug.'/'
                && ! str_starts_with($name, $slug.'/')
                || ! in_array($type, ["\0", '0', '5'], true)
                || trim(substr($header, 157, 100), "\0") !== ''
            ) {
                throw new RuntimeException('Unsafe, linked or duplicate archive entry: '.$name);
            }
            $seen[$name] = true;
            if ($type === '5') {
                if ($size !== 0) {
                    throw new RuntimeException('Directory has archive contents.');
                }
                continue;
            }
            $relative = substr($name, strlen($slug) + 1);
            if (
                $relative === ''
                || str_ends_with($relative, '/')
                || $size > (5 * 1024 * 1024)
                || ($bytes + $size) > (25 * 1024 * 1024)
                || count($files) >= 256
                || ($offset + $size) > strlen($tar)
            ) {
                throw new RuntimeException('Invalid file or expanded theme exceeds limits.');
            }
            $files[$relative] = substr($tar, $offset, $size);
            $bytes += $size;
            $offset += (int) (ceil($size / 512) * 512);
        }
        throw new RuntimeException('Truncated theme archive.');
    }

    public function extract(string $gzip, string $slug, string $target): void
    {
        $files = $this->files($gzip, $slug);
        foreach ($files as $relative => $contents) {
            foreach (array_keys($files) as $other) {
                if (str_starts_with($other, $relative.'/')) {
                    throw new RuntimeException('Archive file/directory collision.');
                }
            }
        }
        if (file_exists($target) || is_link($target)) {
            throw new RuntimeException('Archive target already exists.');
        }
        File::makeDirectory($target, 0o755);
        foreach ($files as $relative => $contents) {
            File::ensureDirectoryExists(dirname($target.'/'.$relative));
            if (file_put_contents($target.'/'.$relative, $contents) !== strlen($contents)) {
                throw new RuntimeException('Cannot write staged theme.');
            }
        }
    }

    private function octal(string $field): int
    {
        $value = trim($field, "\0 ");
        if ($value === '' || preg_match('/\A[0-7]+\z/', $value) !== 1) {
            throw new RuntimeException('Invalid numeric tar field.');
        }

        return intval($value, 8);
    }
}
