<?php

declare(strict_types=1);

namespace Tests\Unit\Theming;

use App\Theming\Distribution\ThemeRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ThemeRepositoryTest extends TestCase
{
    public static function repositories(): iterable
    {
        $commit = str_repeat('a', 40);
        yield [
            'https://github.com/author/theme',
            'https://api.github.com/repos/author/theme/git/trees/'.$commit.'?recursive=1',
            'https://codeload.github.com/author/theme/tar.gz/'.$commit,
            'theme-'.$commit,
        ];
        yield [
            'https://codeberg.org/author/Theme',
            'https://codeberg.org/api/v1/repos/author/Theme/git/trees/'.$commit.'?recursive=true&per_page=100&page=1',
            'https://codeberg.org/api/v1/repos/author/Theme/archive/'.$commit.'.tar.gz',
            'theme',
        ];
    }

    #[DataProvider('repositories')]
    public function test_supported_repositories_have_commit_bound_endpoints(
        string $url,
        string $tree,
        string $archive,
        string $root,
    ): void {
        $repository = ThemeRepository::parse($url);
        $this->assertNotNull($repository);
        $this->assertSame($tree, $repository->inventoryUrl(str_repeat('a', 40), 1));
        $this->assertSame($archive, $repository->archiveUrl(str_repeat('a', 40)));
        $this->assertSame($root, $repository->archiveRoot(str_repeat('a', 40)));
    }

    public static function unsafeRepositories(): iterable
    {
        foreach (['github.com', 'codeberg.org', 'gitlab.com'] as $host) {
            foreach ([
                'http://'.$host.'/a/b',
                'https://user@'.$host.'/a/b',
                'https://'.$host.':443/a/b',
                'https://'.$host.'/a/b.git',
                'https://'.$host.'/a/b/',
                'https://'.$host.'/a/b?x=1',
                'https://'.$host.'/a/b#readme',
                'https://'.$host.'/a/%2e%2e/b',
                'https://'.$host.'/a/../b',
                'https://'.$host.'/a//b',
                'https://'.$host.'.evil.test/a/b',
            ] as $url) {
                yield [$url];
            }
        }
        yield ['https://gitlab.com/group/theme'];
        yield ['https://gitlab.com/group/subgroup/theme'];
        yield ['https://gitlab.example.com/group/theme'];
        yield ['https://github.com/group/subgroup/theme'];
        yield ['https://codeberg.org/group/subgroup/theme'];
        yield [null];
    }

    #[DataProvider('unsafeRepositories')]
    public function test_noncanonical_and_unsupported_urls_are_rejected(mixed $url): void
    {
        $this->assertNull(ThemeRepository::parse($url));
    }
}
