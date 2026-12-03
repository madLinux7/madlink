<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Theming\Catalog\ThemeCatalog;
use App\Theming\CoreThemes;
use App\Theming\Distribution\CommitClient;
use App\Theming\Manifest\TomlManifest;
use Devium\Toml\Toml;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

trait ThemePackages
{
    private function packageFiles(string $slug, int $version = 1): array
    {
        return [
            'theme.toml' => TomlManifest::encode([
                'slug' => $slug,
                'name' => ucfirst($slug),
                'contract_version' => 1,
                'theme_version' => $version,
                'madlink_min_version' => '0.1.0',
                'repository_url' => 'https://github.com/'.(CoreThemes::REPOSITORIES[$slug] ?? 'example/'.$slug),
                'preview_gradient' => 'brand-default',
                'link_type' => 'link_button',
                'avatar_customizable' => false,
                'default_config' => (object) [],
                'license' => 'MIT',
                'author' => 'Fixture author',
            ]),
            'theme.blade.php' => '<main class="madlink-page madlink-'.$slug.'">{{ $page->title }}</main>',
            'css.blade.php' => '.madlink-'.$slug.' { color: red; }',
            'LICENSE' => 'MIT license fixture',
        ];
    }

    private function putPackage(string $root, string $slug, ?array $files = null): void
    {
        File::ensureDirectoryExists($root.'/'.$slug);
        foreach ($files ?? $this->packageFiles($slug) as $path => $contents) {
            File::ensureDirectoryExists(dirname($root.'/'.$slug.'/'.$path));
            file_put_contents($root.'/'.$slug.'/'.$path, $contents);
        }
    }

    private function archive(string $slug, array $files, string $type = '0'): string
    {
        $tar = '';
        foreach ($files as $path => $contents) {
            $name = $slug.'/'.$path;
            $prefix = '';
            if (strlen($name) > 100) {
                $prefix = dirname($name);
                $name = basename($name);
            }
            $header =
                str_pad($name, 100, "\0")
                .sprintf('%07o', 0o644)
                ."\0"
                .str_repeat("0000000\0", 2)
                .sprintf('%011o', strlen($contents))
                ."\0"
                .sprintf('%011o', 0)
                ."\0"
                .'        '
                .$type
                .str_repeat("\0", 100)
                ."ustar\00000"
                .str_repeat("\0", 80)
                .str_pad($prefix, 155, "\0")
                .str_repeat("\0", 12);
            $sum = array_sum(unpack('C*', $header));
            $header = substr_replace($header, sprintf('%06o', $sum)."\0 ", 148, 8);
            $tar .= $header.$contents.str_repeat("\0", (512 - (strlen($contents) % 512)) % 512);
        }

        return gzencode($tar.str_repeat("\0", 1024));
    }

    private function entry(string $slug, int $version = 1): array
    {
        $files = $this->packageFiles($slug, $version);

        return [
            'slug' => $slug,
            'name' => ucfirst($slug),
            'theme_version' => $version,
            'repository_url' => TomlManifest::toArray(TomlManifest::decode($files['theme.toml']))['repository_url'],
            'origin' => isset(CoreThemes::REPOSITORIES[$slug]) ? 'official' : 'community',
            'commit' => sha1($slug.':'.$version),
            'files' => CommitClient::hashes($files),
        ];
    }

    private function catalogResponses(array $entries): array
    {
        foreach (CoreThemes::REPOSITORIES as $slug => $repository) {
            if (array_any($entries, fn (array $entry): bool => $entry['slug'] === $slug)) {
                continue;
            }

            $entries[] = $this->entry($slug);
        }
        $documents = ['builtin' => ['schema_version' => 1], 'community' => ['schema_version' => 1]];
        $responses = [];
        foreach ($entries as $entry) {
            $kind = $entry['origin'] === 'official' ? 'builtin' : 'community';
            $slug = $entry['slug'];
            $documents[$kind][$slug]['name'] = $entry['name'];
            $documents[$kind][$slug]['repo_url'] = $entry['repository_url'];
            $documents[$kind][$slug]['versions'][] = [
                'theme_version' => $entry['theme_version'],
                'commit' => $entry['commit'],
            ];
            $repository = substr($entry['repository_url'], strlen('https://github.com/'));
            $files = $this->packageFiles($slug, $entry['theme_version']);
            $tree = [];
            foreach ($entry['files'] as $path => $hash) {
                $tree[] = [
                    'path' => $path,
                    'type' => 'blob',
                    'mode' => '100644',
                    'sha' => $hash,
                    'size' => strlen($files[$path]),
                ];
            }
            $responses['https://api.github.com/repos/'
                .$repository
                .'/git/trees/'
                .$entry['commit']
                .'?recursive=1'] = Http::response(['truncated' => false, 'tree' => $tree]);
            $responses['https://codeload.github.com/'
                .$repository
                .'/tar.gz/'
                .$entry['commit']] = Http::response($this->archive(basename($repository).'-'.$entry['commit'], $files));
        }
        $catalogRepository = ThemeCatalog::REPOSITORY;
        $responses['https://api.github.com/repos/'.$catalogRepository.'/git/ref/heads/main'] = Http::response([
            'ref' => 'refs/heads/main',
            'object' => ['type' => 'commit', 'sha' => str_repeat('a', 40)],
        ]);
        foreach ($documents as $kind => $document) {
            $responses['https://raw.githubusercontent.com/'
                .$catalogRepository
                .'/'
                .str_repeat('a', 40)
                .'/'
                .$kind
                .'.toml'] = Http::response(Toml::encode($document));
        }

        return $responses;
    }

    private function fakeCatalog(array $entries): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake($this->catalogResponses($entries));
    }
}
