<?php

declare(strict_types=1);

namespace App\Theming\Distribution;

use App\Theming\ThemeValidator;
use Illuminate\Support\Facades\File;
use RuntimeException;

final readonly class ThemeUpdateRecovery
{
    public function __construct(private ThemeStorage $storage) {}

    public function recover(): void
    {
        foreach (glob($this->storage->internal().'/update-journal-*.json') ?: [] as $file) {
            if (is_link($file)) {
                throw new RuntimeException('Unsafe update journal.');
            }
            $journal = json_decode((string) file_get_contents($file), true, 64, JSON_THROW_ON_ERROR);
            $id = $journal['id'] ?? '';
            $slug = $journal['slug'] ?? '';
            if (! is_string($id) || preg_match('/\A[a-f0-9]{24}\z/', $id) !== 1 || basename($file) !== 'update-journal-'.$id.'.json' || ! is_string($slug) || preg_match(ThemeValidator::SLUG_PATTERN, $slug) !== 1 || strlen($slug) > 64 || ! array_key_exists('previous', $journal) || ($journal['previous'] !== null && ! is_array($journal['previous']))) {
                throw new RuntimeException('Invalid update journal.');
            }
            $backup = $this->storage->internal().'/backup-'.$id;
            $target = $this->storage->root().'/'.$slug;
            if (is_link($backup) || is_link($target)) {
                throw new RuntimeException('Unsafe update recovery.');
            }
            if (($journal['committed'] ?? false) !== true) {
                if (is_dir($backup)) {
                    if (is_dir($target) && ! File::deleteDirectory($target)) {
                        throw new RuntimeException('Cannot remove interrupted update.');
                    }
                    if (! rename($backup, $target)) {
                        throw new RuntimeException('Cannot restore theme backup.');
                    }
                }
                if (! is_dir($target)) {
                    throw new RuntimeException('Theme backup unavailable.');
                }
                if ($journal['previous'] !== null) {
                    $this->storage->writeJson('installed-'.$slug, $journal['previous']);
                } else {
                    $metadata = $this->storage->internal().'/installed-'.$slug.'.json';
                    if (is_link($metadata) || is_file($metadata) && ! unlink($metadata)) {
                        throw new RuntimeException('Cannot restore metadata.');
                    }
                }
                $this->storage->signal();
            } elseif (is_dir($backup) && ! File::deleteDirectory($backup)) {
                throw new RuntimeException('Cannot clean theme backup.');
            }
            if (! unlink($file)) {
                throw new RuntimeException('Cannot clean update journal.');
            }
        }
    }
}
