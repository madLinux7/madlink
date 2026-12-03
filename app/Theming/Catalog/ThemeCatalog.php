<?php

declare(strict_types=1);

namespace App\Theming\Catalog;

use App\Theming\Assets\ThemeAssetPolicy;
use App\Theming\CoreThemes;
use App\Theming\Distribution\CommitClient;
use App\Theming\Distribution\ThemeArchive;
use App\Theming\Distribution\ThemeRepository;
use App\Theming\Distribution\ThemeStorage;
use App\Theming\Manifest\ManifestSchema;
use App\Theming\Manifest\SemVersion;
use App\Theming\Manifest\TomlManifest;
use App\Theming\Presentation\RepositoryMetadata;
use App\Theming\Presentation\ThemePresentation;
use App\Theming\Presentation\ThemePresentationCache;
use App\Theming\ThemeRegistry;
use RuntimeException;
use Throwable;

final readonly class ThemeCatalog
{
    public const string REPOSITORY = 'madLinux7/madlink-themes';

    public function __construct(
        private ThemeStorage $storage,
        private CatalogSource $source,
        private CatalogSchema $schema,
        private CommitClient $commits,
        private ThemePresentationCache $presentations,
        private RepositoryMetadata $repositories,
    ) {}

    public function read(): array
    {
        $state = $this->storage->readJson('catalog');
        if ($state !== null) {
            try {
                $this->schema->validate($state['catalog'] ?? null);
                if (! is_string($state['checked_at'] ?? null) || strtotime($state['checked_at']) === false) {
                    $state = null;
                }
                if (
                    isset($state['source_commit'])
                    && (
                        ! is_string($state['source_commit'])
                        || preg_match('/\A[a-f0-9]{40}\z/', $state['source_commit']) !== 1
                    )
                ) {
                    $state = null;
                }
            } catch (RuntimeException) {
                $state = null;
            }
        }
        $attempt = $this->storage->readJson('catalog-attempt');

        return [
            'catalog' => $state['catalog'] ?? null,
            'source_commit' => $state['source_commit'] ?? null,
            'checked_at' => $state['checked_at'] ?? null,
            'historical' =>
                $state !== null
                    && (
                        ($attempt['successful'] ?? false) !== true
                        || ($attempt['checked_at'] ?? null) !== $state['checked_at']
                        || now()->diffInHours($state['checked_at'], true) >= 24
                    ),
            'last_attempt_at' => $attempt['attempted_at'] ?? null,
            'last_error' => $attempt['error'] ?? null,
        ];
    }

    public function refresh(): array
    {
        return $this->storage->locked(function (): array {
            try {
                $source = $this->source->fetch();
                $previous = $this->read()['catalog'];
                $catalog = $this->schema->validate(
                    $this->schema->parse($source['builtin'], $source['community']),
                    $previous,
                );
                foreach ($catalog['entries'] as &$entry) {
                    $old = array_find(
                        $previous['entries'] ?? [],
                        fn (array $candidate): bool => (
                            $candidate['slug'] === $entry['slug']
                            && $candidate['theme_version'] === $entry['theme_version']
                            && $candidate['commit'] === $entry['commit']
                            && $candidate['repository_url'] === $entry['repository_url']
                        ),
                    );
                    try {
                        $entry['files'] = $old['files'] ?? $this->commits->inventory(
                            $entry['repository_url'],
                            $entry['commit'],
                        );
                        $entry['metadata'] =
                            isset($old['metadata']['structurally_valid'])
                            && ($old['metadata']['presentation_revision'] ?? null) === ThemePresentation::REVISION
                            && (
                                $old['metadata']['structurally_valid'] === false
                                || $this->presentations->catalog($entry, currentRevisionOnly: true) !== null
                            )
                                ? $old['metadata']
                                : $this->metadata($entry);
                    } catch (Throwable) {
                        $entry['files'] ??= null;
                        $entry['metadata'] = $old['metadata'] ?? null;
                        $entry['download_error'] = 'Commit inventory unavailable; download cannot be verified.';
                    }
                }
                unset($entry);
                $checkedAt = now()->toIso8601String();
                $this->storage->locked(function () use ($catalog, $source, $checkedAt): void {
                    $this->storage->writeJson('catalog', [
                        'catalog' => $catalog,
                        'source_commit' => $source['source_commit'],
                        'checked_at' => $checkedAt,
                    ]);
                    $this->storage->writeJson('catalog-attempt', [
                        'successful' => true,
                        'checked_at' => $checkedAt,
                        'attempted_at' => $checkedAt,
                        'error' => null,
                    ]);
                });
                $this->presentations->retainCatalog($catalog['entries']);
                $repositoryUrls = array_column($catalog['entries'], 'repository_url');
                $installed = new ThemeRegistry($this->storage->root());
                $installed->scan();
                foreach ($installed->withFaulty() as $theme) {
                    if (ThemeRepository::parse($theme->repositoryUrl) === null) {
                        continue;
                    }

                    $repositoryUrls[] = $theme->repositoryUrl;
                }
                $this->repositories->refresh($repositoryUrls);
            } catch (Throwable $exception) {
                $this->storage->writeJson('catalog-attempt', [
                    'successful' => false,
                    'attempted_at' => now()->toIso8601String(),
                    'error' => 'Latest catalog refresh failed; the last successful catalog is retained.',
                ]);
                throw new RuntimeException(
                    'Theme catalog refresh failed: '.$exception->getMessage(),
                    previous: $exception,
                );
            }

            return $this->read();
        }, 'catalog');
    }

    public static function compatible(array $entry): bool
    {
        $metadata = $entry['metadata'] ?? [];

        $minimum = SemVersion::parse($metadata['madlink_min_version'] ?? null);
        $running = SemVersion::parse((string) config('madlink.version'));

        return (
            ($metadata['structurally_valid'] ?? false)
            && $minimum !== null
            && $running !== null
            && $running->compare($minimum) >= 0
        );
    }

    private function metadata(array $entry): array
    {
        $bytes = $this->commits->archive($entry['repository_url'], $entry['commit']);
        $files = new ThemeArchive()->files($bytes, CommitClient::archiveRoot(
            $entry['repository_url'],
            $entry['commit'],
        ));
        if (CommitClient::hashes($files) != $entry['files']) {
            throw new RuntimeException('Metadata archive differs from commit inventory.');
        }
        $manifest = TomlManifest::decode($files['theme.toml']);
        if (
            ($manifest->slug ?? null) !== $entry['slug']
            || ($manifest->theme_version ?? null) !== $entry['theme_version']
            || ($manifest->repository_url ?? null) !== $entry['repository_url']
        ) {
            throw new RuntimeException('Catalog metadata does not match its package.');
        }
        $faults = new ManifestSchema()->faults(
            $manifest,
            $entry['slug'],
            isset(CoreThemes::REPOSITORIES[$entry['slug']]),
            (string) config('madlink.version'),
        );
        $assets = new ThemeAssetPolicy;
        $assetFaults = $assets->validate($files);
        $structurallyValid =
            array_values(array_diff($faults, ['madlink_min_version exceeds the running application version'])) === []
            && $assetFaults === [];
        $presentation = $structurallyValid ? $this->presentations->storeCatalog($entry, $files, $manifest) : null;
        $preview = ($manifest->preview_thumbnail ?? false) === true ? $presentation['gallery'][0]['url'] ?? null : null;

        return [
            'license' => $manifest->license ?? null,
            'author' => $manifest->author ?? null,
            'madlink_min_version' => $manifest->madlink_min_version ?? null,
            'compatible' => $faults === [] && $assetFaults === [],
            'structurally_valid' => $structurallyValid,
            'presentation_revision' => ThemePresentation::REVISION,
            'summary' => $presentation['summary'] ?? [],
            'tags' => $presentation['tags'] ?? [],
            'preview_gradient' => $faults === [] ? $manifest->preview_gradient ?? null : null,
            'preview_image_url' => $preview,
        ];
    }
}
