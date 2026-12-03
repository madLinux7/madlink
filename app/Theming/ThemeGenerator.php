<?php

declare(strict_types=1);

namespace App\Theming;

use App\Enums\LinkType;
use App\Theming\Assets\ThemePackageSnapshot;
use App\Theming\Distribution\ThemeStorage;
use App\Theming\Manifest\ManifestSchema;
use App\Theming\Manifest\TomlManifest;
use Illuminate\Filesystem\Filesystem;
use RuntimeException;

final class ThemeGenerator
{
    public function __construct(
        private ThemeValidator $validator,
        private Filesystem $files,
    ) {}

    public function create(
        string $slug,
        string $name,
        LinkType $linkType,
        bool $avatarCustomizable,
    ): string {
        if (! app()->environment('local')) {
            throw new RuntimeException('Theme generation requires APP_ENV=local.');
        }
        if (
            strlen($slug) > 64
            || ! preg_match(ThemeValidator::SLUG_PATTERN, $slug)
            || isset(CoreThemes::REPOSITORIES[$slug])
        ) {
            throw new RuntimeException(
                'Invalid or reserved slug: use 1–64 lowercase letters/digits and single hyphens, starting with a letter.',
            );
        }
        $template = match ($linkType) {
            LinkType::LinkButton => 'humilis',
            LinkType::LinkTile => 'aviditas',
        };
        $source = rtrim((string) config('theming.path'), '/').'/'.$template;
        [$validated, $snapshot] = new ThemeStorage(dirname($source))->locked(function () use ($source): array {
            $validated = $this->validator->validate($source);
            if (! $validated->valid) {
                throw new RuntimeException('Invalid template: '.implode('; ', $validated->faults));
            }
            $snapshot = ThemePackageSnapshot::capture($source);
            if ($snapshot->faults !== [] || $snapshot->revision !== $validated->revision) {
                throw new RuntimeException('Template changed or is unreadable. Retry after the edit.');
            }

            return [$validated, $snapshot];
        }, timeout: 0);
        if (! isset($snapshot->files['LICENSE']) || trim($snapshot->files['LICENSE']) === '') {
            throw new RuntimeException('Invalid template: missing LICENSE.');
        }
        $manifest = TomlManifest::decode($snapshot->files['theme.toml']);
        $manifest->slug = $slug;
        $manifest->name = trim($name);
        $manifest->theme_version = 1;
        $manifest->contract_version = 1;
        unset($manifest->author, $manifest->repository_url, $manifest->summary);
        $manifest->tags = [];
        $manifest->screenshots = [];
        $manifest->avatar_customizable = $avatarCustomizable;
        $manifest->avatar_breakpoint_class = $avatarCustomizable
            ? $slug.($template === 'humilis' ? '-avatar' : '-hero')
            : null;
        if ($avatarCustomizable && $template === 'aviditas') {
            $manifest->default_config->avatar = (object) [
                'border-radius' => '0%',
                'breakpoints' => [(object) ['x' => 7680, 'max-width' => 566, 'max-height' => 566]],
            ];
        }
        if (! $avatarCustomizable) {
            unset($manifest->default_config->avatar);
        }
        $faults = new ManifestSchema()->faults($manifest, $slug, false, (string) config('madlink.version'));
        if ($faults !== []) {
            throw new RuntimeException(implode('; ', $faults));
        }

        $root = rtrim((string) config('theming.path'), '/');
        $this->assertDirectory($root);
        $storage = app(ThemeStorage::class);
        $parent = $storage->internal();

        return $storage->locked(function () use (
            $root,
            $slug,
            $manifest,
            $parent,
            $snapshot,
            $template,
            $avatarCustomizable,
            $validated,
            $storage,
        ): string {
            $staging = null;
            try {
                $this->assertAvailable($root, $slug, $manifest->name);
                $staging = $parent.'/.themes-create-'.bin2hex(random_bytes(16));
                if (! $this->files->makeDirectory($staging, 0o700)) {
                    $staging = null;
                    throw new RuntimeException('Cannot create staging directory.');
                }
                if (stat($staging)['dev'] !== stat($root)['dev']) {
                    throw new RuntimeException('Staging and theme directory must be on the same filesystem.');
                }
                $package = $staging.'/'.$slug;
                $this->files->makeDirectory($package, 0o755);
                foreach ($snapshot->files as $file => $contents) {
                    if (
                        in_array($file, ['README.md', 'README.de.md'], true)
                        || preg_match('/\A[^\/]+\.(?:png|jpe?g|webp|gif)\z/i', $file)
                        && ! str_starts_with($file, 'thumbnail.')
                    ) {
                        continue;
                    }
                    if ($file === 'theme.toml') {
                        $contents = TomlManifest::encode($manifest);
                    } elseif (
                        str_ends_with($file, '.blade.php')
                        || str_ends_with($file, '.css')
                        || str_ends_with($file, '.js')
                    ) {
                        $contents = $this->adapt(
                            $contents,
                            $template,
                            $validated->prefix(),
                            $slug,
                            $avatarCustomizable,
                            $file,
                        );
                    }
                    $this->files->ensureDirectoryExists(dirname($package.'/'.$file));
                    $this->write($package.'/'.$file, $contents);
                }
                $this->write(
                    $package.'/README.md',
                    '# '
                    .$manifest->name
                    ."\n\nA madlink theme with the slug `"
                    .$slug
                    .'` and `'
                    .$manifest->link_type
                    ."` links.\n\nEdit theme.toml, theme.blade.php and css.blade.php to customize this package.\n\nSee LICENSE and NOTICE for licensing and source attribution.\n",
                );
                $this->write(
                    $package.'/NOTICE',
                    ($snapshot->files['NOTICE'] ?? '')
                    ."\n"
                    .'Derived from madlink '
                    .$template
                    .' '
                    .$validated->themeVersion
                    .".\nOriginal author: "
                    .($validated->author ?? 'See source notices')
                    .".\nSource: themes/"
                    .$template
                    ."\nLicense: AGPL-3.0-or-later; see LICENSE. Original notices are retained.\n",
                );
                $generated = $this->validator->validate($package);
                if (! $generated->valid) {
                    throw new RuntimeException('Generated package is invalid: '.implode('; ', $generated->faults));
                }
                $this->assertDirectory($root);
                $this->assertAvailable($root, $slug, $manifest->name);
                if (! $this->files->moveDirectory($package, $root.'/'.$slug)) {
                    throw new RuntimeException('Cannot publish theme.');
                }

                try {
                    $storage->signal();
                } catch (\Throwable $exception) {
                    $this->files->moveDirectory($root.'/'.$slug, $package);
                    throw $exception;
                }

                return $root.'/'.$slug;
            } finally {
                if ($staging !== null) {
                    $this->files->deleteDirectory($staging);
                }
            }
        }, timeout: 0);
    }

    private function assertDirectory(string $path): void
    {
        if (! is_dir($path) || realpath($path) !== $path || ! is_writable($path)) {
            throw new RuntimeException(
                'Theme directory must be an existing writable directory without symlinks or traversal.',
            );
        }
    }

    private function assertAvailable(string $root, string $slug, string $name): void
    {
        clearstatcache();
        if (file_exists($root.'/'.$slug) || is_link($root.'/'.$slug)) {
            throw new RuntimeException('Theme slug already exists: '.$slug);
        }
        foreach ([$root] as $directory) {
            foreach (new ThemeRegistry($directory, $this->validator, false)->withFaulty() as $theme) {
                if (mb_strtolower(trim($theme->name)) === mb_strtolower($name)) {
                    throw new RuntimeException('Theme name already exists: '.$name);
                }
            }
        }
    }

    private function write(string $path, string $contents): void
    {
        if ($this->files->put($path, $contents) !== strlen($contents)) {
            throw new RuntimeException('Cannot write theme file: '.basename($path));
        }
    }

    private function adapt(
        string $contents,
        string $template,
        string $oldPrefix,
        string $slug,
        bool $customizable,
        string $file,
    ): string {
        $old = preg_quote($oldPrefix, '/');
        $contents = str_replace('madlink-'.$template, 'madlink-'.$slug, $contents);
        $contents = preg_replace('/(?<![a-zA-Z0-9_-])'.$old.'-(?=[a-z])/', $slug.'-', $contents);
        // JS identifiers cannot contain the hyphens permitted in a theme slug.
        $oldIdentifier = preg_quote(str_replace('-', '_', $oldPrefix), '/');
        $contents = preg_replace('/\b'.$oldIdentifier.'_(?=[A-Za-z])/', str_replace('-', '_', $slug).'_', $contents);
        if ($template === 'humilis' && ! $customizable && $file === 'css.blade.php') {
            $contents .= "\n.madlink-{$slug} .{$slug}-avatar { width: 168px; height: 168px; max-width: 100%; border-radius: 50%; }\n";
        }
        if ($template === 'aviditas' && $customizable) {
            if ($file === 'theme.blade.php') {
                $contents = str_replace(
                    'class="'.$slug.'-hero"',
                    'class="'.$slug.'-hero" data-preview-profile-wrapper',
                    $contents,
                );
            } elseif ($file === 'css.blade.php') {
                $contents .= "\n.madlink-{$slug} .{$slug}-hero { margin-inline: auto; overflow: hidden; border-radius: var(--avatar-border-radius, 0%); }\n.madlink-{$slug} .{$slug}-hero-img { height: 100%; }\n.madlink-{$slug} .{$slug}-hero-info { max-height: 100%; overflow-y: auto; }\n";
            }
        }

        return $contents;
    }
}
