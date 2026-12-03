<?php

declare(strict_types=1);

namespace App\Theming\Presentation;

use App\Theming\Assets\ThemeAssetPolicy;
use App\Theming\Assets\ThemePackageSnapshot;
use App\Theming\Distribution\CommitClient;
use App\Theming\Distribution\ThemeStorage;
use App\Theming\Manifest\TomlManifest;
use App\Theming\Theme;
use Closure;
use stdClass;
use Throwable;

/**
 * @phpstan-type Presentation array{revision:int,identity:array<string,string|int|null>,summary:array{en?:string,de?:string},tags:list<array{id:string,label:string}>,gallery:list<array{path:string,url:string,thumbnail:bool}>,readmes:array{en:?string,de:?string}}
 * @phpstan-type CatalogIdentity array{repository_url:string,slug:string,theme_version:int,commit:string}
 */
final readonly class ThemePresentationCache
{
    public function __construct(
        private ThemeStorage $storage,
        private ThemeMediaCache $media,
        private ThemePresentation $presentations,
    ) {}

    /** @param CatalogIdentity $entry */
    public function catalogOwner(array $entry): string
    {
        return 'catalog:'
        .hash('sha256', json_encode([
            $entry['repository_url'],
            $entry['slug'],
            $entry['theme_version'],
            $entry['commit'],
            ThemePresentation::REVISION,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * @param  CatalogIdentity  $entry
     * @return Presentation|null
     */
    public function catalog(array $entry, bool $currentRevisionOnly = false): ?array
    {
        $record = $this->media->record($this->catalogOwner($entry));

        if (($record['revision'] ?? null) === ThemePresentation::REVISION) {
            return $record;
        }

        return $currentRevisionOnly ? null : $this->previousCatalog($entry)['record'] ?? null;
    }

    /** @param CatalogIdentity $entry
     * @return array{owner:string,record:array}|null
     */
    private function previousCatalog(array $entry): ?array
    {
        $identity = $this->catalogIdentity($entry);
        $previous = null;
        foreach ($this->media->owners('catalog:') as $owner) {
            $record = $this->media->record($owner);
            if (
                ($record['identity'] ?? null) === $identity
                && is_int($record['revision'] ?? null)
                && $record['revision'] >= 0
                && $record['revision'] < ThemePresentation::REVISION
                && (
                    $previous === null
                    || $record['revision'] > $previous['record']['revision']
                )
            ) {
                $previous = ['owner' => $owner, 'record' => $record];
            }
        }

        return $previous;
    }

    /** @param CatalogIdentity $entry */
    private function catalogIdentity(array $entry): array
    {
        return [
            'source' => 'catalog',
            'repository_url' => $entry['repository_url'],
            'slug' => $entry['slug'],
            'theme_version' => $entry['theme_version'],
            'commit' => $entry['commit'],
        ];
    }

    /**
     * @param  CatalogIdentity  $entry
     * @param  array<string,string>  $files
     * @return Presentation
     */
    public function storeCatalog(array $entry, array $files, stdClass $manifest): array
    {
        $identity = $this->catalogIdentity($entry);

        return $this->media->publish(
            $this->catalogOwner($entry),
            fn (Closure $url): array => $this->presentations->extract(
                $files,
                $manifest,
                $identity,
                $entry['repository_url'],
                $entry['commit'],
                $url,
            ),
        );
    }

    /** @return Presentation|null */
    public function installed(Theme $theme): ?array
    {
        return $this->storage->locked(function () use ($theme): ?array {
            if (! $theme->valid) {
                return null;
            }
            $snapshot = ThemePackageSnapshot::capture($theme->path);
            if (
                $snapshot->faults !== []
                || $snapshot->revision !== $theme->revision
                || new ThemeAssetPolicy()->validate($snapshot->files) !== []
            ) {
                return null;
            }
            $identity = [
                'source' => 'installed',
                'repository_url' => $theme->repositoryUrl,
                'slug' => $theme->slug,
                'theme_version' => $theme->themeVersion,
                'snapshot' => $snapshot->revision,
            ];
            $owner = 'installed:'.$theme->slug;
            $cached = $this->media->record($owner);
            if (
                ($cached['identity'] ?? null) === $identity
                && ($cached['revision'] ?? null) === ThemePresentation::REVISION
            ) {
                return $cached;
            }
            $installed = $this->storage->readJson('installed-'.$theme->slug);
            $commit = ($installed['repository_url'] ?? null) === $theme->repositoryUrl
            && ($installed['theme_version'] ?? null) === $theme->themeVersion
            && ($installed['files'] ?? null) == CommitClient::hashes($snapshot->files)
            && is_string($installed['commit'] ?? null)
                ? $installed['commit']
                : null;
            try {
                return $this->media->publish($owner, fn (Closure $url): array => $this->presentations->extract(
                    $snapshot->files,
                    TomlManifest::decode($snapshot->files['theme.toml']),
                    $identity,
                    $theme->repositoryUrl,
                    $commit,
                    $url,
                ));
            } catch (Throwable) {
                return ($cached['identity'] ?? null) === $identity ? $cached : null;
            }
        });
    }

    /** @param list<CatalogIdentity> $entries */
    public function retainCatalog(array $entries): void
    {
        $this->storage->locked(function () use ($entries): void {
            $this->storage->locked(function () use ($entries): void {
                $owners = array_map($this->catalogOwner(...), $entries);
                foreach ($entries as $entry) {
                    if ($this->catalog($entry, currentRevisionOnly: true) !== null) {
                        continue;
                    }

                    $previous = $this->previousCatalog($entry);
                    if ($previous !== null) {
                        $owners[] = $previous['owner'];
                    }
                }
                $this->media->forgetExcept('catalog:', $owners);
                $installed = [];
                foreach ($this->media->owners('installed:') as $owner) {
                    $slug = substr($owner, strlen('installed:'));
                    if (preg_match('/\A[a-z][a-z0-9]*(?:-[a-z0-9]+)*\z/', $slug) !== 1 || strlen($slug) > 64) {
                        continue;
                    }
                    $record = $this->media->record($owner);
                    $snapshot = ThemePackageSnapshot::capture($this->storage->root().'/'.$slug);
                    if ($snapshot->faults === [] && ($record['identity']['snapshot'] ?? null) === $snapshot->revision) {
                        $installed[] = $owner;
                    }
                }
                $this->media->forgetExcept('installed:', $installed);
            }, 'presentation');
        });
    }
}
