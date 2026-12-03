<?php

declare(strict_types=1);

namespace Tests\Unit\Theming;

use App\Theming\Catalog\CatalogSchema;
use App\Theming\CoreThemes;
use Devium\Toml\Toml;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CatalogSchemaTest extends TestCase
{
    private function builtin(): string
    {
        $data = ['schema_version' => 1];
        foreach (CoreThemes::REPOSITORIES as $slug => $repository) {
            $data[$slug] = [
                'name' => ucfirst($slug),
                'repo_url' => 'https://github.com/'.$repository,
                'versions' => [['theme_version' => 1, 'commit' => str_repeat('a', 40)]],
            ];
        }

        return Toml::encode($data);
    }

    public function test_real_toml_preserves_integer_versions_and_array_order_does_not_matter(): void
    {
        $toml =
            'schema_version = 1'
            ."\n"
            .'[example]'
            ."\n"
            .'name = "Example # literal"'
            ."\n"
            .'repo_url = "https://github.com/example/theme"'
            ."\n"
            .'versions = [{theme_version = 2, commit = "'
            .str_repeat('b', 40)
            .'"}, {theme_version = 1, commit = "'
            .str_repeat('a', 40)
            .'"}]';
        $catalog = new CatalogSchema()->parse($this->builtin(), $toml);
        $this->assertSame([1, 1, 1, 2, 1], array_column($catalog['entries'], 'theme_version'));
        $this->assertSame('Example # literal', $catalog['entries'][3]['name']);
    }

    public function test_community_sources_support_codeberg_projects(): void
    {
        foreach (['https://codeberg.org/author/theme'] as $url) {
            $toml = Toml::encode([
                'schema_version' => 1,
                'example' => [
                    'name' => 'Example',
                    'repo_url' => $url,
                    'versions' => [['theme_version' => 1, 'commit' => str_repeat('a', 40)]],
                ],
            ]);
            $catalog = new CatalogSchema()->parse($this->builtin(), $toml);
            $this->assertSame($url, $catalog['entries'][3]['repository_url']);
            $this->assertSame('community', $catalog['entries'][3]['origin']);
        }
    }

    public function test_gitlab_catalog_sources_are_rejected(): void
    {
        foreach (['https://gitlab.com/group/theme', 'https://gitlab.com/group/subgroup/theme'] as $url) {
            $toml = Toml::encode([
                'schema_version' => 1,
                'example' => [
                    'name' => 'Example',
                    'repo_url' => $url,
                    'versions' => [['theme_version' => 1, 'commit' => str_repeat('a', 40)]],
                ],
            ]);
            try {
                new CatalogSchema()->parse($this->builtin(), $toml);
                $this->fail('GitLab catalog source was accepted.');
            } catch (RuntimeException $exception) {
                $this->assertNotEmpty($exception->getMessage());
            }
        }
    }

    public static function invalidVersions(): iterable
    {
        foreach (['"1"', '1.0', '0', '-1', 'true'] as $value) {
            yield [$value];
        }
    }

    #[DataProvider('invalidVersions')]
    public function test_non_positive_or_non_integer_versions_are_rejected(string $version): void
    {
        $this->expectException(RuntimeException::class);
        new CatalogSchema()->parse(
            str_replace('theme_version = 1', 'theme_version = '.$version, $this->builtin()),
            'schema_version = 1',
        );
    }

    public function test_duplicate_versions_are_rejected(): void
    {
        $schema = new CatalogSchema;
        $catalog = $schema->parse($this->builtin(), 'schema_version = 1');
        $catalog['entries'][] = $catalog['entries'][0];
        $this->expectException(RuntimeException::class);
        $schema->validate($catalog);
    }

    public function test_reserved_slug_in_community_is_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        new CatalogSchema()->parse($this->builtin(), $this->builtin());
    }

    public function test_removed_versions_are_allowed_but_changed_commit_is_not(): void
    {
        $schema = new CatalogSchema;
        $catalog = $schema->parse($this->builtin(), 'schema_version = 1');
        $this->assertSame(
            ['schema_version' => 1, 'entries' => []],
            $schema->validate(['schema_version' => 1, 'entries' => []], $catalog),
        );
        $changed = $catalog;
        $changed['entries'][0]['commit'] = str_repeat('b', 40);
        $this->expectException(RuntimeException::class);
        $schema->validate($changed, $catalog);
    }
}
