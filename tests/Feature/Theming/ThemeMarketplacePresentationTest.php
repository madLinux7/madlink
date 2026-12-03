<?php

declare(strict_types=1);

namespace Tests\Feature\Theming;

use App\Models\User;
use App\Theming\Catalog\ThemeCatalog;
use App\Theming\Distribution\ThemeStorage;
use App\Theming\Manifest\TomlManifest;
use App\Theming\Presentation\ThemeMediaCache;
use App\Theming\Presentation\ThemePresentationCache;
use App\Theming\ThemeRegistry;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\RefreshDatabase;
use Tests\Concerns\ThemePackages;
use Tests\TestCase;

final class ThemeMarketplacePresentationTest extends TestCase
{
    use RefreshDatabase;
    use ThemePackages;

    private string $root;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->root = storage_path('framework/testing/marketplace-presentation-'.bin2hex(random_bytes(8)));
        config(['theming.path' => $this->root]);
        $this->app->instance(ThemeRegistry::class, new ThemeRegistry($this->root, watch: false));
        $this->fakeCatalog([
            $this->entry('example'),
            $this->entry('example', 2),
            $this->entry('remote'),
            $this->entry('remote', 2),
        ]);
        app(ThemeCatalog::class)->refresh();
        $state = app(ThemeStorage::class)->readJson('catalog');
        foreach ($state['catalog']['entries'] as &$entry) {
            if (! in_array($entry['slug'], ['example', 'remote'], true)) {
                continue;
            }
            $files = $this->presentationFiles(
                $entry['slug'],
                $entry['theme_version'],
                'Catalog '.$entry['slug'].' '.$entry['theme_version'],
                ['Modern'],
            );
            $presentation = app(ThemePresentationCache::class)->storeCatalog(
                $entry,
                $files,
                TomlManifest::decode($files['theme.toml']),
            );
            $entry['metadata']['summary'] = $presentation['summary'];
            $entry['metadata']['tags'] = $presentation['tags'];
        }
        unset($entry);
        app(ThemeStorage::class)->writeJson('catalog', $state);
        $this->putPackage(
            $this->root,
            'example',
            $this->presentationFiles('example', 1, 'Installed README', ['Simple']),
        );
        $this->putPackage($this->root, 'local', $this->presentationFiles('local', 1, 'Local README', ['Modern']));
        app(ThemeStorage::class)->signal();
        $this->assertTrue(
            app(ThemeRegistry::class)->withFaulty()['example']?->valid,
            json_encode(app(ThemeRegistry::class)->withFaulty()['example']),
        );
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake();
        $this->actingAs(User::factory()->owner()->withGlobalPermissions(['theme_install' => false, 'theme_uninstall' => false])->create());
    }

    #[\Override]
    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_filters_use_installed_cards_for_both_groups_and_keep_stable_facets(): void
    {
        $all = $this->getJson('/api/v1/themes/marketplace?locale=de')->assertOk();
        $facets = $all->json('data.facets.tags');
        $this->assertEqualsCanonicalizing(['modern', 'simple'], array_column($facets, 'id'));
        $this
            ->getJson('/api/v1/themes/marketplace?tag=MODERN&catalog_origin=official&locale=de')
            ->assertOk()
            ->assertJsonPath('data.facets.tags', $facets)
            ->assertJsonCount(0, 'data.groups.community')
            ->assertJsonCount(1, 'data.groups.local')
            ->assertJsonPath('data.groups.local.0.slug', 'local');
        $this
            ->getJson('/api/v1/themes/marketplace?q=Installed&tag=simple&catalog_origin=community')
            ->assertOk()
            ->assertJsonCount(0, 'data.groups.community')
            ->assertJsonCount(1, 'data.groups.local')
            ->assertJsonPath('data.groups.local.0.card.summary', 'Installed README')
            ->assertJsonMissingPath('data.groups.local.0.card.gallery')
            ->assertJsonMissingPath('data.groups.local.0.card.readme_html')
            ->assertJsonMissingPath('data.groups.local.0.installed.default_config');
        $this
            ->getJson('/api/v1/themes/marketplace?q=Catalog%20remote&tag=modern&catalog_origin=community')
            ->assertOk()
            ->assertJsonPath('data.facets.tags', $facets)
            ->assertJsonCount(1, 'data.groups.community')
            ->assertJsonPath('data.groups.community.0.slug', 'remote')
            ->assertJsonPath('data.groups.community.0.card.summary', 'Catalog remote 2')
            ->assertJsonPath('data.groups.community.0.card.repository.stars', null)
            ->assertJsonMissingPath('data.groups.community.0.gallery')
            ->assertJsonMissingPath('data.groups.community.0.readme_html');
        $this
            ->getJson('/api/v1/themes/marketplace?tag=Unknown')
            ->assertOk()
            ->assertJsonPath('data.facets.tags', $facets)
            ->assertJsonCount(0, 'data.groups.local')
            ->assertJsonCount(0, 'data.groups.community')
            ->assertJsonCount(0, 'data.groups.official');
        Http::assertNothingSent();
    }

    public function test_exact_sources_keep_same_version_readmes_separate_and_use_english_fallback(): void
    {
        $this
            ->getJson('/api/v1/themes/marketplace/example')
            ->assertOk()
            ->assertJsonPath('data.installed.summary.en', 'Installed README')
            ->assertJsonPath('data.installed.tags', ['Simple'])
            ->assertJsonPath('data.installed.screenshots', []);
        $installed = $this
            ->getJson('/api/v1/themes/marketplace/example/presentation?source=installed&locale=de')
            ->assertOk()
            ->assertJsonPath('data.identity.source', 'installed')
            ->assertJsonPath('data.identity.theme_version', 1)
            ->assertJsonPath('data.readme_language', 'en')
            ->assertJsonPath('data.summary', 'Installed README');
        $this->assertStringContainsString('Installed README', $installed->json('data.readme_html'));
        $catalog = $this
            ->getJson('/api/v1/themes/marketplace/example/presentation?source=catalog&theme_version=1&locale=de')
            ->assertOk()
            ->assertJsonPath('data.identity.source', 'catalog')
            ->assertJsonPath('data.identity.theme_version', 1)
            ->assertJsonPath('data.readme_language', 'en')
            ->assertJsonPath('data.summary', 'Catalog example 1');
        $this->assertStringContainsString('Catalog example 1', $catalog->json('data.readme_html'));
        $this
            ->getJson('/api/v1/themes/marketplace/example/presentation?source=catalog&theme_version=2&locale=en')
            ->assertOk()
            ->assertJsonPath('data.summary', 'Catalog example 2');
        $this->getJson(
            '/api/v1/themes/marketplace/example/presentation?source=catalog&theme_version=999&locale=en',
        )->assertNotFound();
        $this->getJson('/api/v1/themes/marketplace/missing/presentation?source=installed&locale=en')->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_validation_rejects_ambiguous_selection_and_invalid_filters(): void
    {
        foreach ([
            'source=catalog&locale=en',
            'source=installed&theme_version=1&locale=en',
            'source=other&locale=en',
            'source=installed&locale=fr',
            'source=installed&locale[]=en',
        ] as $query) {
            $this->getJson('/api/v1/themes/marketplace/example/presentation?'.$query)->assertUnprocessable();
        }
        foreach (['q[]=x', 'tag[]=Modern', 'tag=bad%20tag', 'catalog_origin=local', 'locale=fr'] as $query) {
            $this->getJson('/api/v1/themes/marketplace?'.$query)->assertUnprocessable();
        }
    }

    public function test_missing_presentation_returns_empty_selected_identity_without_another_version_fallback(): void
    {
        $state = app(ThemeStorage::class)->readJson('catalog');
        foreach ($state['catalog']['entries'] as &$entry) {
            if (! ($entry['slug'] === 'example' && $entry['theme_version'] === 1)) {
                continue;
            }

            $entry['commit'] = str_repeat('f', 40);
        }
        unset($entry);
        app(ThemeStorage::class)->writeJson('catalog', $state);
        $this
            ->getJson('/api/v1/themes/marketplace/example/presentation?source=catalog&theme_version=1&locale=en')
            ->assertOk()
            ->assertJsonPath('data.identity.commit', str_repeat('f', 40))
            ->assertJsonPath('data.readme_html', null)
            ->assertJsonPath('data.gallery', []);
        Http::assertNothingSent();
    }

    public function test_repository_owner_and_cached_stars_are_separate_from_manifest_author(): void
    {
        app(ThemeMediaCache::class)->publish('repository:https://github.com/example/remote', static fn (): array => [
            'owner' => 'example',
            'stars' => 12,
            'checked_at' => '2026-11-01T10:00:00+00:00',
        ]);
        $this
            ->getJson('/api/v1/themes/marketplace?q=remote')
            ->assertOk()
            ->assertJsonPath('data.groups.community.0.card.author', 'Fixture author')
            ->assertJsonPath('data.groups.community.0.card.repository.owner', 'example')
            ->assertJsonPath('data.groups.community.0.card.repository.stars', 12)
            ->assertJsonPath('data.groups.community.0.card.repository.avatar_url', null)
            ->assertJsonPath('data.groups.community.0.card.repository.checked_at', '2026-11-01T10:00:00+00:00');
        Http::assertNothingSent();
    }

    private function presentationFiles(string $slug, int $version, string $text, array $tags): array
    {
        $files = $this->packageFiles($slug, $version);
        $manifest = TomlManifest::toArray(TomlManifest::decode($files['theme.toml']));
        $manifest['default_config'] = (object) [];
        $manifest['summary'] = (object) ['en' => $text];
        $manifest['tags'] = $tags;
        $files['theme.toml'] = TomlManifest::encode($manifest);
        $files['README.md'] = '# '.$text;

        return $files;
    }
}
