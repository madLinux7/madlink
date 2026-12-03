<?php

declare(strict_types=1);

namespace Tests\Feature\Theming;

use App\Theming\Distribution\CommitClient;
use App\Theming\Distribution\ThemeArchive;
use App\Theming\Distribution\ThemeRepository;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\ThemePackages;
use Tests\TestCase;

final class CommitClientTest extends TestCase
{
    use ThemePackages;

    public function test_inventory_is_bound_to_full_commit_and_hashes_exact_git_bytes(): void
    {
        $entry = $this->entry('example');
        $this->fakeCatalog([$entry]);
        $this->assertEquals($entry['files'], app(CommitClient::class)->inventory(
            $entry['repository_url'],
            $entry['commit'],
        ));
        Http::assertSentCount(1);
        $this->assertSame(
            'ce013625030ba8dba906f756967f9e9ca394464a',
            CommitClient::hashes(['hello' => "hello\n"])['hello'],
        );
    }

    public function test_gitlab_sources_are_rejected_before_any_request(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        $client = app(CommitClient::class);
        foreach (['https://gitlab.com/group/theme', 'https://gitlab.com/group/subgroup/theme'] as $url) {
            foreach (['inventory', 'archive', 'archiveRoot'] as $method) {
                try {
                    $client->{$method}($url, str_repeat('a', 40));
                    $this->fail('GitLab source was accepted for '.$method);
                } catch (RuntimeException $exception) {
                    $this->assertSame('Invalid commit download source.', $exception->getMessage());
                }
            }
        }
        Http::assertNothingSent();
    }

    public static function additionalSources(): iterable
    {
        yield ['https://codeberg.org/author/Theme'];
    }

    #[DataProvider('additionalSources')]
    public function test_paginated_provider_inventory_and_archive_match_exact_bytes(string $url): void
    {
        Http::preventStrayRequests();
        $commit = str_repeat('a', 40);
        $repository = ThemeRepository::parse($url);
        $files = $this->packageFiles('example');
        $tree = [];
        foreach (CommitClient::hashes($files) as $path => $hash) {
            $tree[] = [
                'path' => $path,
                'mode' => '100644',
                'type' => 'blob',
                'sha' => $hash,
                'size' => strlen($files[$path]),
            ];
        }
        $responses = [];
        foreach ([array_slice($tree, 0, 2), array_slice($tree, 2), []] as $index => $entries) {
            $responses[$repository->inventoryUrl($commit, $index + 1)] = Http::response(
                [
                    'truncated' => $index < 2,
                    'page' => $index + 1,
                    'total_count' => count($tree),
                    'tree' => $entries === [] ? null : $entries,
                ],
            );
        }
        $root = CommitClient::archiveRoot($url, $commit);
        $responses[$repository->archiveUrl($commit)] = Http::response($this->archive($root, $files));
        Http::fake($responses);
        $client = app(CommitClient::class);
        $this->assertEquals(CommitClient::hashes($files), $client->inventory($url, $commit));
        $contents = new ThemeArchive()->files($client->archive($url, $commit), $root);
        $this->assertSame($files, $contents);
        Http::assertSentCount(4);
    }

    #[DataProvider('additionalSources')]
    public function test_maximum_inventory_can_include_a_final_empty_twelfth_page(string $url): void
    {
        Http::preventStrayRequests();
        $tree = [];
        for ($index = 0; $index < 1020; $index++) {
            $tree[] = ['path' => 'directory'.$index, 'type' => 'tree', 'mode' => '040000'];
        }
        foreach (['theme.toml', 'theme.blade.php', 'css.blade.php', 'LICENSE'] as $path) {
            $tree[] = [
                'path' => $path,
                'mode' => '100644',
                'type' => 'blob',
                'sha' => str_repeat('a', 40),
                'size' => 1,
            ];
        }
        Http::fake(function (Request $request) use ($tree): PromiseInterface {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $page = (int) $query['page'];
            $entries = array_slice($tree, ($page - 1) * 100, 100);

            return Http::response(
                [
                    'tree' => $entries === [] ? null : $entries,
                    'page' => $page,
                    'total_count' => 1024,
                    'truncated' => $entries !== [],
                ],
            );
        });
        $this->assertCount(4, app(CommitClient::class)->inventory($url, str_repeat('a', 40)));
        Http::assertSentCount(12);
    }

    public static function brokenAdditionalInventories(): iterable
    {
        foreach (['https://codeberg.org/author/theme'] as $url) {
            foreach ([
                'symlink',
                'submodule',
                'path',
                'duplicate',
                'hash',
                'missing',
                'endless',
                'oversized',
                'malformed',
                'failure',
            ] as $failure) {
                yield [$url, $failure];
            }
        }
        yield ['https://codeberg.org/author/theme', 'incomplete'];
        yield ['https://codeberg.org/author/theme', 'page'];
    }

    #[DataProvider('brokenAdditionalInventories')]
    public function test_broken_provider_inventories_fail_closed(string $url, string $failure): void
    {
        Http::preventStrayRequests();
        $tree = [];
        foreach (['theme.toml', 'theme.blade.php', 'css.blade.php', 'LICENSE'] as $path) {
            $tree[] = [
                'path' => $path,
                'mode' => '100644',
                'type' => 'blob',
                'sha' => str_repeat('a', 40),
                'size' => 1,
            ];
        }
        match ($failure) {
            'symlink' => $tree[0]['mode'] = '120000',
            'submodule' => $tree[0]['type'] = 'commit',
            'path' => $tree[0]['path'] = '../escape',
            'duplicate' => $tree[] = $tree[0],
            'hash' => $tree[0]['sha'] = 'short',
            'missing' => $tree = [],
            'oversized' => $tree = array_fill(0, 1025, $tree[0]),
            'malformed' => $tree = ['unexpected' => true],
            default => null,
        };
        Http::fake(function (Request $request) use ($tree, $failure): PromiseInterface {
            if ($failure === 'failure') {
                return Http::response([], 404);
            }

            return Http::response([
                'truncated' => $failure === 'endless',
                'page' => $failure === 'page' ? 9 : 1,
                'total_count' => count($tree) + ($failure === 'incomplete' ? 1 : 0),
                'tree' => $tree,
            ]);
        });
        $this->expectException($failure === 'failure' ? RequestException::class : RuntimeException::class);
        app(CommitClient::class)->inventory($url, str_repeat('a', 40));
    }

    #[DataProvider('additionalSources')]
    public function test_additional_sources_reject_redirected_archives(string $url): void
    {
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response('', 302, ['Location' => 'https://example.invalid'])]);
        $this->expectException(RuntimeException::class);
        app(CommitClient::class)->archive($url, str_repeat('a', 40));
    }

    public static function unsafeInventories(): iterable
    {
        yield [['truncated' => true, 'tree' => []]];
        foreach ([
            ['mode' => '120000'],
            ['mode' => '160000', 'type' => 'commit'],
            ['path' => '../escape'],
            ['size' => 6 * 1024 * 1024],
            ['sha' => 'short'],
        ] as $override) {
            yield [[
                'truncated' => false,
                'tree' => [array_merge([
                    'path' => 'theme.toml',
                    'mode' => '100644',
                    'type' => 'blob',
                    'size' => 1,
                    'sha' => str_repeat('a', 40),
                ], $override)],
            ]];
        }
        yield [['truncated' => false, 'tree' => []]];
    }

    #[DataProvider('unsafeInventories')]
    public function test_incomplete_linked_or_unsafe_inventory_is_rejected(array $tree): void
    {
        Http::fake(['*' => Http::response($tree)]);
        $this->expectException(RuntimeException::class);
        app(CommitClient::class)->inventory('https://github.com/example/theme', str_repeat('a', 40));
    }

    public function test_redirect_is_not_a_successful_commit_download(): void
    {
        Http::fake(['*' => Http::response('', 302, ['Location' => 'https://example.invalid'])]);
        $this->expectException(RuntimeException::class);
        app(CommitClient::class)->archive('https://github.com/example/theme', str_repeat('a', 40));
    }
}
