<?php

declare(strict_types=1);

namespace App\Theming\Distribution;

use App\Models\User;
use App\Theming\Assets\ThemePackageSnapshot;
use App\Theming\Catalog\ThemeCatalog;
use App\Theming\CoreThemes;
use App\Theming\Theme;
use App\Theming\ThemeValidator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\File;
use RuntimeException;

final readonly class ThemeInstaller
{
    public function __construct(
        private ThemeStorage $storage,
        private CommitClient $commits,
        private ThemeCatalog $catalog,
        private ThemeArchive $archives,
        private ThemeValidator $validator,
    ) {}

    public function install(
        string $slug,
        int $version,
        string $catalogRevision,
        ?User $actor = null,
        bool $bootstrap = false,
    ): Theme {
        $this->authorize($actor);
        $target = $this->storage->root().'/'.$slug;
        if ($bootstrap && isset(CoreThemes::REPOSITORIES[$slug]) && (file_exists($target) || is_link($target))) {
            return $this->storage->locked(fn (): Theme => $this->existingTarget(
                $target,
                'https://github.com/'.CoreThemes::REPOSITORIES[$slug],
                true,
            ));
        }
        $entry = $this->entry($slug, $version, $catalogRevision);
        if (! $bootstrap && (! is_array($entry['files'] ?? null) || ! ThemeCatalog::compatible($entry))) {
            throw new RuntimeException(
                'This version has no verified compatible catalog metadata. Refresh the catalog.',
            );
        }
        if (file_exists($target) || is_link($target)) {
            return $this->storage->locked(fn (): Theme => $this->existingTarget(
                $target,
                $entry['repository_url'],
                $bootstrap,
            ));
        }
        $stage = $this->storage->internal().'/stage-'.bin2hex(random_bytes(12));
        File::makeDirectory($stage, 0o700);
        try {
            [$theme, $inventory] = $this->prepare($slug, $version, $entry, $stage);

            return $this->storage->locked(function () use (
                $slug,
                $version,
                $catalogRevision,
                $actor,
                $bootstrap,
                $entry,
                $inventory,
                $theme,
                $stage,
                $target,
            ): Theme {
                $this->authorize($actor);
                if (
                    $bootstrap
                    && isset(CoreThemes::REPOSITORIES[$slug])
                    && (
                        file_exists($target)
                        || is_link($target)
                    )
                ) {
                    return $this->existingTarget($target, 'https://github.com/'.CoreThemes::REPOSITORIES[$slug], true);
                }
                $current = $this->entry($slug, $version, $catalogRevision);
                if ($current !== $entry) {
                    throw new RuntimeException('Catalog changed during installation. Refresh the marketplace.');
                }
                if (file_exists($target) || is_link($target)) {
                    return $this->existingTarget($target, $entry['repository_url'], $bootstrap);
                }
                $metadataPath = $this->storage->internal().'/installed-'.$slug.'.json';
                $previous = is_file($metadataPath) ? file_get_contents($metadataPath) : null;
                if (! rename($stage.'/'.$slug, $target)) {
                    throw new RuntimeException('Cannot atomically publish theme.');
                }
                try {
                    $this->storage->writeJson('installed-'.$slug, [
                        'repository_url' => $theme->repositoryUrl,
                        'theme_version' => $version,
                        'commit' => $entry['commit'],
                        'files' => $inventory,
                        'revision' => $theme->revision,
                        'installed_at' => now()->toIso8601String(),
                    ]);
                    $this->storage->signal();
                } catch (\Throwable $exception) {
                    rename($target, $stage.'/'.$slug);
                    if ($previous !== null) {
                        file_put_contents($metadataPath, $previous);
                    } elseif (is_file($metadataPath)) {
                        unlink($metadataPath);
                    }
                    throw $exception;
                }

                return $this->validator->validate($target);
            });
        } finally {
            File::deleteDirectory($stage);
        }
    }

    private function prepare(string $slug, int $version, array $entry, string $stage): array
    {
        $inventory = $entry['files'] ?? $this->commits->inventory($entry['repository_url'], $entry['commit']);
        $bytes = $this->commits->archive($entry['repository_url'], $entry['commit']);
        $root = CommitClient::archiveRoot($entry['repository_url'], $entry['commit']);
        if (CommitClient::hashes($this->archives->files($bytes, $root)) != $inventory) {
            throw new RuntimeException('Archive differs from commit file inventory.');
        }
        $this->archives->extract($bytes, $root, $stage.'/'.$slug);
        $theme = $this->validator->validate($stage.'/'.$slug);
        if (
            ! $theme->valid
            || $theme->themeVersion !== $version
            || $theme->repositoryUrl !== $entry['repository_url']
            || trim((string) @file_get_contents($stage.'/'.$slug.'/LICENSE')) === ''
        ) {
            throw new RuntimeException('Invalid or incompatible theme package: '.implode('; ', $theme->faults));
        }

        return [$theme, $inventory];
    }

    public function update(string $slug, int $version, string $catalogRevision, string $fingerprint, bool $overwrite, ?User $actor = null): Theme
    {
        $this->authorizeUpdate($actor);
        if (strlen($slug) > 64 || preg_match(ThemeValidator::SLUG_PATTERN, $slug) !== 1) {
            throw new RuntimeException('target_changed');
        }
        $entry = $this->updateEntry($slug, $version, $catalogRevision);
        if (! ThemeCatalog::compatible($entry) || ! is_array($entry['files'] ?? null) || isset($entry['download_error'])) {
            throw new RuntimeException('metadata_unavailable');
        }
        $stage = $this->storage->internal().'/stage-'.bin2hex(random_bytes(12));
        File::makeDirectory($stage, 0700);
        try {
            [$theme,$inventory] = $this->prepare($slug, $version, $entry, $stage);

            return $this->storage->locked(function () use ($slug, $version, $catalogRevision, $fingerprint, $overwrite, $actor, $entry, $stage, $theme, $inventory): Theme {
                $this->authorizeUpdate($actor);
                if ($this->updateEntry($slug, $version, $catalogRevision) !== $entry) {
                    throw new RuntimeException('target_changed');
                }
                $target = $this->storage->root().'/'.$slug;
                $previous = $this->storage->readJson('installed-'.$slug);
                $previousMetadata = $previous;
                if ($previous === null && isset(CoreThemes::REPOSITORIES[$slug])) {
                    $currentTheme = $this->validator->validate($target);
                    $previous = ['repository_url' => 'https://github.com/'.CoreThemes::REPOSITORIES[$slug], 'theme_version' => $currentTheme->themeVersion];
                }
                $snapshot = ThemePackageSnapshot::capture($target);
                if ($snapshot->faults !== [] || $snapshot->revision !== $fingerprint) {
                    throw new RuntimeException('snapshot_changed');
                }
                $repository = $previous['repository_url'] ?? null;
                if ($repository !== $entry['repository_url'] || isset(CoreThemes::REPOSITORIES[$slug]) && $repository !== 'https://github.com/'.CoreThemes::REPOSITORIES[$slug]) {
                    throw new RuntimeException('target_changed');
                }
                if ($version <= ($previous['theme_version'] ?? PHP_INT_MAX)) {
                    throw new RuntimeException('already_current');
                }
                if (! $overwrite && (! is_array($previous['files'] ?? null) || CommitClient::hashes($snapshot->files) != $previous['files'])) {
                    throw new RuntimeException('local_changes');
                }
                $id = bin2hex(random_bytes(12));
                $journal = ['id' => $id, 'slug' => $slug, 'previous' => $previousMetadata, 'next' => ['theme_version' => $version, 'commit' => $entry['commit']], 'committed' => false];
                $this->storage->writeJson('update-journal-'.$id, $journal);
                try {
                    if (! rename($target, $this->storage->internal().'/backup-'.$id) || ! rename($stage.'/'.$slug, $target)) {
                        throw new RuntimeException('update_failed');
                    }
                    $this->storage->writeJson('installed-'.$slug, ['repository_url' => $entry['repository_url'], 'theme_version' => $version, 'commit' => $entry['commit'], 'files' => $inventory, 'revision' => $theme->revision, 'installed_at' => now()->toIso8601String()]);
                    $this->storage->signal();
                    $this->storage->writeJson('update-journal-'.$id, [...$journal, 'committed' => true]);
                } catch (\Throwable $exception) {
                    (new ThemeUpdateRecovery($this->storage))->recover();
                    throw $exception;
                }
                (new ThemeUpdateRecovery($this->storage))->recover();

                return $this->validator->validate($target);
            });
        } finally {
            File::deleteDirectory($stage);
        }
    }

    private function updateEntry(string $slug, int $version, string $catalogRevision): array
    {
        try {
            return $this->entry($slug, $version, $catalogRevision);
        } catch (RuntimeException $exception) {
            throw new RuntimeException('target_changed', previous: $exception);
        }
    }

    private function authorizeUpdate(?User $actor): void
    {
        if ($actor !== null && ! User::query()->where('is_active', true)->find($actor->id)?->isSuperadmin()) {
            throw new AuthorizationException;
        }
    }

    private function existingTarget(string $target, string $repository, bool $bootstrap): Theme
    {
        if ($bootstrap) {
            $installed = $this->validator->validate($target);
            if (
                $installed->valid
                && $installed->repositoryUrl === $repository
                && trim((string) @file_get_contents($target.'/LICENSE')) !== ''
            ) {
                return $installed;
            }
        }

        throw new RuntimeException('Theme is already installed; existing files are preserved.');
    }

    private function authorize(?User $actor): void
    {
        if ($actor !== null && ! User::query()->where('is_active', true)->find($actor->id)?->canInstallThemes()) {
            throw new AuthorizationException;
        }
    }

    private function entry(string $slug, int $version, string $revision): array
    {
        $state = $this->catalog->read();
        if ($state['catalog'] === null || $state['historical'] || $state['last_error'] !== null) {
            throw new RuntimeException('Installation requires a successfully refreshed catalog.');
        }
        if ($state['source_commit'] !== $revision) {
            throw new RuntimeException('Catalog changed. Refresh the marketplace before installing.');
        }

        return
            array_find(
                $state['catalog']['entries'],
                fn (array $entry): bool => $entry['slug'] === $slug && $entry['theme_version'] === $version,
            ) ?? throw new RuntimeException('This theme version is no longer listed in the catalog.');
    }
}
