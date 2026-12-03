<?php

declare(strict_types=1);

namespace App\Theming\Assets;

/** A single read of package bytes; never reopen a file to send its response. */
final readonly class ThemePackageSnapshot
{
    private const MAX_FILE_BYTES = 5 * 1024 * 1024;

    private const MAX_PACKAGE_BYTES = 25 * 1024 * 1024;

    /**
     * @param  array<string, string>  $files
     * @param  list<string>  $faults
     */
    private function __construct(
        public array $files,
        public string $revision,
        public array $faults,
    ) {}

    public static function capture(string $path): self
    {
        clearstatcache(true);
        $root = realpath($path);
        if ($root === false || ! is_dir($root) || ! self::hasNoLinkedParents($path)) {
            return self::result([], ['package: unavailable or linked directory.']);
        }

        $files = [];
        $faults = [];
        $inventory = [];
        $bytes = 0;
        self::walk($root, '', $files, $inventory, $faults, $bytes);
        clearstatcache(true);

        foreach ($inventory as $relative => $stat) {
            $current = @lstat($root.($relative === '' ? '' : '/'.$relative));
            if ($current === false || self::identity($current) !== self::identity($stat)) {
                $faults[] = 'package: files changed while reading; retry after the edit.';
                break;
            }
        }

        if (realpath($path) !== $root || ! self::hasNoLinkedParents($path)) {
            $faults[] = 'package: directory changed while reading.';
        }

        return self::result($files, $faults);
    }

    /**
     * @param  array<string, string>  $files
     * @param  array<string, array<string|int, int>>  $inventory
     * @param  list<string>  $faults
     */
    private static function walk(
        string $root,
        string $relative,
        array &$files,
        array &$inventory,
        array &$faults,
        int &$bytes,
    ): void {
        if (count($inventory) > 1024 || substr_count($relative, '/') > 32) {
            $faults[] = 'package: directory tree exceeds safe read limits.';

            return;
        }

        $absolute = $root.($relative === '' ? '' : '/'.$relative);
        clearstatcache(true, $absolute);
        $stat = @lstat($absolute);
        if ($stat === false || realpath($absolute) !== $absolute) {
            $faults[] = ($relative ?: 'package').': unreadable or linked path.';

            return;
        }

        $inventory[$relative] = $stat;
        $type = $stat['mode'] & 0o170_000;
        if ($type === 0o040_000) {
            $entries = @scandir($absolute);
            if ($entries === false) {
                $faults[] = ($relative ?: 'package').': unreadable directory.';

                return;
            }
            foreach ($entries as $entry) {
                if (! ($entry !== '.' && $entry !== '..')) {
                    continue;
                }

                self::walk(
                    $root,
                    $relative === '' ? $entry : $relative.'/'.$entry,
                    $files,
                    $inventory,
                    $faults,
                    $bytes,
                );
            }

            return;
        }

        if ($type !== 0o100_000 || $stat['nlink'] !== 1) {
            $faults[] = $relative.': only regular, non-linked files are allowed.';

            return;
        }

        if (
            count($files) >= 256
            || $stat['size'] > self::MAX_FILE_BYTES
            || ($bytes + $stat['size']) > self::MAX_PACKAGE_BYTES
        ) {
            $faults[] = 'package: files exceed safe read limits.';

            return;
        }

        $stream = @fopen($absolute, 'rb');
        if ($stream === false) {
            $faults[] = $relative.': unreadable file.';

            return;
        }

        try {
            $opened = fstat($stream);
            $contents =
                $opened !== false && self::identity($opened) === self::identity($stat)
                    ? stream_get_contents($stream, self::MAX_FILE_BYTES + 1)
                    : false;
            $after = fstat($stream);
        } finally {
            fclose($stream);
        }

        if (
            $contents === false
            || $after === false
            || self::identity($after) !== self::identity($stat)
            || strlen($contents) !== $stat['size']
        ) {
            $faults[] = $relative.': file changed or could not be read safely.';

            return;
        }

        $files[$relative] = $contents;
        $bytes += strlen($contents);
    }

    private static function hasNoLinkedParents(string $path): bool
    {
        $path = rtrim($path, '/');
        if ($path === '' || str_contains($path, "\0") || str_contains($path, '://')) {
            return false;
        }
        if (! str_starts_with($path, '/')) {
            $path = getcwd().'/'.$path;
        }
        foreach (explode('/', $path) as $component) {
            if ($component === '.' || $component === '..') {
                return false;
            }
        }
        do {
            clearstatcache(true, $path);
            if (is_link($path)) {
                return false;
            }
            $parent = dirname($path);
            if ($parent === $path) {
                break;
            }
            $path = $parent;
        } while (true);

        return true;
    }

    /**
     * @param  array<string|int, int>  $stat
     * @return list<int>
     */
    private static function identity(array $stat): array
    {
        return [
            $stat['dev'],
            $stat['ino'],
            $stat['mode'],
            $stat['nlink'],
            $stat['size'],
            $stat['mtime'],
            $stat['ctime'],
        ];
    }

    /**
     * @param  array<string, string>  $files
     * @param  list<string>  $faults
     */
    private static function result(array $files, array $faults): self
    {
        ksort($files, SORT_STRING);
        $fingerprint = hash_init('sha256');
        hash_update($fingerprint, "madlink-theme-package-v1\0");
        foreach ($files as $relative => $contents) {
            hash_update(
                $fingerprint,
                strlen($relative).':'.$relative.':'.strlen($contents).':'.hash('sha256', $contents)."\n",
            );
        }
        $faults = array_values(array_unique($faults));
        sort($faults, SORT_STRING);
        foreach ($faults as $fault) {
            hash_update($fingerprint, "invalid\0".$fault."\0");
        }

        return new self($files, hash_final($fingerprint), $faults);
    }
}
