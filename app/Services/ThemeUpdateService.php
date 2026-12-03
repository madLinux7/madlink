<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Theming\Assets\ThemePackageSnapshot;
use App\Theming\Catalog\ThemeCatalog;
use App\Theming\CoreThemes;
use App\Theming\Distribution\CommitClient;
use App\Theming\Distribution\CoreThemeBootstrap;
use App\Theming\Distribution\ThemeInstaller;
use App\Theming\Distribution\ThemeStorage;
use App\Theming\Distribution\ThemeUpdateState;
use App\Theming\ThemeValidator;
use Illuminate\Auth\Access\AuthorizationException;
use RuntimeException;
use Throwable;

final readonly class ThemeUpdateService
{
    public function __construct(private ThemeStorage $storage, private ThemeCatalog $catalog, private ThemeUpdateState $state, private ThemeInstaller $installer) {}

    public function configuration(): array
    {
        $mode = config('theming.update_apply_mode');
        if (! \in_array($mode, ['manual', 'auto'], true)) {
            throw new RuntimeException('Invalid theme update configuration.');
        }

        return ['mode' => $mode];
    }

    public function status(): array
    {
        return $this->storage->locked(fn (): array => [...$this->configuration(), 'state' => $this->state->read(), 'candidates' => $this->candidates()]);
    }

    private function candidates(): array
    {
        $catalog = $this->catalog->read();
        $result = [];
        foreach (glob($this->storage->root().'/*', GLOB_ONLYDIR) ?: [] as $path) {
            $slug = basename($path);
            if (\strlen($slug) > 64 || preg_match(ThemeValidator::SLUG_PATTERN, $slug) !== 1) {
                continue;
            }
            $installed = $this->storage->readJson('installed-'.$slug);
            if ($installed === null && isset(CoreThemes::REPOSITORIES[$slug])) {
                $theme = app(ThemeValidator::class)->validate($path);
                $installed = ['repository_url' => 'https://github.com/'.CoreThemes::REPOSITORIES[$slug], 'theme_version' => $theme->themeVersion];
            }
            $repository = $installed['repository_url'] ?? null;
            if (! \is_string($repository) || ! \is_int($installed['theme_version'] ?? null) || isset(CoreThemes::REPOSITORIES[$slug]) && $repository !== 'https://github.com/'.CoreThemes::REPOSITORIES[$slug]) {
                continue;
            }
            $entries = array_values(array_filter($catalog['catalog']['entries'] ?? [], fn (array $entry): bool => $entry['slug'] === $slug && $entry['repository_url'] === $repository && $entry['theme_version'] > $installed['theme_version']));
            if ($entries === []) {
                continue;
            }
            usort($entries, fn (array $a, array $b): int => $b['theme_version'] <=> $a['theme_version']);
            $entry = $entries[0];
            $snapshot = ThemePackageSnapshot::capture($this->storage->root().'/'.$slug);
            $known = \is_array($installed['files'] ?? null);
            $modified = $known && CommitClient::hashes($snapshot->files) != $installed['files'];
            $reason = $this->blockedReason($catalog, $entry, $snapshot, $known, $modified);
            $result[] = ['slug' => $slug, 'installed_version' => $installed['theme_version'], 'target_version' => $entry['theme_version'], 'catalog_revision' => $catalog['source_commit'], 'fingerprint' => $snapshot->revision, 'locally_modified' => $modified, 'can_apply' => \in_array($reason, [null, 'local_changes', 'integrity_unknown'], true), 'reason' => $reason];
        }

        return $result;
    }

    private function blockedReason(array $catalog, array $entry, ThemePackageSnapshot $snapshot, bool $known, bool $modified): ?string
    {
        if ($catalog['historical'] || $catalog['last_error'] !== null) {
            return 'catalog_unavailable';
        }
        if (! \is_array($entry['files'] ?? null) || ! \is_array($entry['metadata'] ?? null) || isset($entry['download_error'])) {
            return 'metadata_unavailable';
        }
        if (! ThemeCatalog::compatible($entry)) {
            return 'incompatible';
        }
        if ($snapshot->faults !== []) {
            return 'snapshot_changed';
        }
        if (! $known) {
            return 'integrity_unknown';
        }

        return $modified ? 'local_changes' : null;
    }

    public function search(string $trigger = 'manual', bool $startup = false, ?User $actor = null): array
    {
        return $this->storage->locked(function () use ($trigger, $startup, $actor): array {
            $this->storage->locked(static fn () => null);
            $configuration = $this->configuration();
            $run = bin2hex(random_bytes(12));
            $this->state->begin($run, $trigger);
            try {
                $this->catalog->refresh();
                if ($startup) {
                    app(CoreThemeBootstrap::class)->ensure();
                }
                $results = $configuration['mode'] === 'auto' ? $this->applyCandidates($this->status()['candidates'], $actor, false) : [];
                $this->state->finish($run, true, $this->catalog->read()['source_commit'], $results);
            } catch (Throwable $exception) {
                $this->state->finish($run, false, null, [...$this->state->read()['results'], ['slug' => null, 'status' => 'failed', 'code' => 'search_failed']]);
                throw $exception;
            }

            return $this->status();
        }, 'update-run', 0);
    }

    public function apply(array $targets, User $actor, bool $overwrite = false): array
    {
        return $this->storage->locked(function () use ($targets, $actor, $overwrite): array {
            $this->storage->locked(static fn () => null);
            abort_unless(User::query()->where('is_active', true)->find($actor->id)?->isSuperadmin(), 403);
            $run = bin2hex(random_bytes(12));
            $this->state->begin($run, 'manual');
            try {
                $this->catalog->refresh();
                $results = $this->applyCandidates($targets, $actor, $overwrite);
                $this->state->finish($run, true, $this->catalog->read()['source_commit'], $results);
            } catch (Throwable $exception) {
                $this->state->finish($run, false, null, [...$this->state->read()['results'], ['slug' => null, 'status' => 'failed', 'code' => 'search_failed']]);
                throw $exception;
            }

            return $this->status();
        }, 'update-run', 0);
    }

    private function applyCandidates(array $targets, ?User $actor, bool $overwrite): array
    {
        $results = [];
        foreach ($targets as $target) {
            $slug = $target['slug'];
            $version = (int) ($target['theme_version'] ?? $target['target_version'] ?? 0);
            if (! \is_string($slug) || \strlen($slug) > 64 || preg_match(ThemeValidator::SLUG_PATTERN, $slug) !== 1) {
                throw new RuntimeException('target_changed');
            }
            try {
                $candidate = array_find($this->status()['candidates'], fn (array $c): bool => $c['slug'] === $slug);
                if ($candidate === null) {
                    $installed = $this->storage->readJson('installed-'.$slug);
                    $reached = \is_int($installed['theme_version'] ?? null) && $installed['theme_version'] === $version;
                    $results[] = ['slug' => $slug, 'status' => $reached ? 'skipped' : 'failed', 'code' => $reached ? 'already_current' : 'target_changed'];

                    continue;
                }
                if ($candidate['target_version'] !== $version || $candidate['catalog_revision'] !== $target['catalog_revision'] || $candidate['fingerprint'] !== $target['fingerprint']) {
                    $results[] = ['slug' => $slug, 'status' => 'failed', 'code' => 'target_changed'];

                    continue;
                }
                $reason = $candidate['reason'];
                if (! $candidate['can_apply'] || ! $overwrite && $reason !== null) {
                    $results[] = ['slug' => $slug, 'status' => 'skipped', 'code' => $reason];

                    continue;
                }
                try {
                    $this->installer->update($slug, $version, $target['catalog_revision'], $target['fingerprint'], $overwrite, $actor);
                    $results[] = ['slug' => $slug, 'status' => 'updated', 'code' => 'updated'];
                } catch (AuthorizationException $exception) {
                    throw $exception;
                } catch (Throwable $exception) {
                    $code = \in_array($exception->getMessage(), ['snapshot_changed', 'target_changed', 'local_changes', 'already_current'], true) ? $exception->getMessage() : 'update_failed';
                    $results[] = ['slug' => $slug, 'status' => 'failed', 'code' => $code];
                    if ($this->catalog->read()['historical']) {
                        break;
                    }
                }
            } finally {
                $this->state->progress($results);
            }
        }

        return $results;
    }
}
