<?php

declare(strict_types=1);

namespace Tests\Feature\Theming;

use App\Theming\Catalog\ThemeCatalog;
use App\Theming\Distribution\PublicHostResolver;
use App\Theming\Distribution\RepositoryHttpClient;
use App\Theming\Distribution\ThemeRepository;
use App\Theming\Presentation\RepositoryMetadata;
use GuzzleHttp\Handler\CurlHandler;
use GuzzleHttp\Promise\FulfilledPromise;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\RequestInterface;
use RuntimeException;
use Tests\Concerns\ThemePackages;
use Tests\TestCase;

final class RepositoryMetadataTest extends TestCase
{
    use ThemePackages;

    private string $root;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->root = storage_path('framework/testing/repository-metadata-'.bin2hex(random_bytes(8)));
        config(['theming.path' => $this->root]);
        Http::preventStrayRequests();
        $this->app->instance(
            PublicHostResolver::class,
            Mockery::mock(PublicHostResolver::class)->shouldNotReceive('resolve')->getMock(),
        );
    }

    #[\Override]
    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public static function providers(): iterable
    {
        yield 'GitHub' => [
            'github.com',
            'https://api.github.com/repos/author/theme',
            'stargazers_count',
            'https://avatars.githubusercontent.com/u/12?v=4',
        ];
        yield 'Codeberg' => [
            'codeberg.org',
            'https://codeberg.org/api/v1/repos/author/theme',
            'stars_count',
            'https://codeberg.org/avatars/abc',
        ];
    }

    #[DataProvider('providers')]
    public function test_provider_data_is_shared_by_repository_and_avatar_is_local(
        string $host,
        string $api,
        string $starsField,
        string $avatar,
    ): void {
        $url = 'https://'.$host.'/author/theme';
        Http::fake([
            $api => Http::response($this->repository($starsField, $avatar), 200, [
                'ETag' => '"repo-1"',
                'Last-Modified' => 'Mon, 02 Nov 2026 10:00:00 GMT',
            ]),
            $avatar => Http::response($this->png(), 200, ['Content-Type' => 'image/png', 'ETag' => '"avatar-1"']),
        ]);
        $metadata = app(RepositoryMetadata::class);
        $metadata->refresh([$url, $url]);
        $record = $metadata->read($url);
        $this->assertSame(12, $record['stars']);
        $this->assertSame('author', $record['owner']);
        $this->assertNotNull($record['checked_at']);
        $this->assertStringStartsWith('/theme-presentation-media/', $record['avatar_url']);
        $this->assertStringNotContainsString($avatar, json_encode($record));
        $this
            ->get($record['avatar_url'])
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertContent($this->png());
        Http::assertSentCount(2);
        Http::swap(new Factory);
        Http::preventStrayRequests();
        $this->assertSame($record, $metadata->read($url));
        Http::assertNothingSent();
    }

    public function test_unknown_stars_stay_null_and_zero_is_a_known_successful_count(): void
    {
        $metadata = app(RepositoryMetadata::class);
        $url = 'https://github.com/author/theme';
        $this->assertSame(
            ['stars' => null, 'owner' => null, 'avatar_url' => null, 'checked_at' => null],
            $metadata->read($url),
        );
        Http::fake(['https://api.github.com/repos/author/theme' => Http::response([], 503)]);
        $metadata->refresh([$url]);
        $this->assertNull($metadata->read($url)['stars']);
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['https://api.github.com/repos/author/theme' => Http::response($this->repository(
            'stargazers_count',
            null,
            0,
        ))]);
        $metadata->refresh([$url]);
        $this->assertSame(0, $metadata->read($url)['stars']);
        $this->assertNull($metadata->read($url)['avatar_url']);
    }

    public function test_conditional_requests_and_not_modified_preserve_values_and_advance_check_time(): void
    {
        $this->seedRepository();
        $metadata = app(RepositoryMetadata::class);
        $before = $metadata->read('https://github.com/author/theme');
        $this->travel(1)->hours();
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.github.com/repos/author/theme' => Http::response('', 304),
            'https://avatars.githubusercontent.com/u/12?v=4' => Http::response('', 304),
        ]);
        $metadata->refresh(['https://github.com/author/theme']);
        $after = $metadata->read('https://github.com/author/theme');
        $this->assertSame(12, $after['stars']);
        $this->assertSame($before['avatar_url'], $after['avatar_url']);
        $this->assertNotSame($before['checked_at'], $after['checked_at']);
        Http::assertSent(
            fn (Request $request): bool => (
                $request->url() === 'https://api.github.com/repos/author/theme'
                && $request->hasHeader('If-None-Match', '"repo-1"')
                && $request->hasHeader('If-Modified-Since', 'Mon, 02 Nov 2026 10:00:00 GMT')
            ),
        );
        Http::assertSent(
            fn (Request $request): bool => (
                str_contains($request->url(), '/u/12') && $request->hasHeader('If-None-Match', '"avatar-1"')
            ),
        );
    }

    public static function unusableRepositoryResponses(): iterable
    {
        yield 'missing stars' => [['full_name' => 'author/theme', 'owner' => ['login' => 'author']], 200];
        yield 'string stars' => [
            ['full_name' => 'author/theme', 'stargazers_count' => '12', 'owner' => ['login' => 'author']],
            200,
        ];
        yield 'negative stars' => [
            ['full_name' => 'author/theme', 'stargazers_count' => -1, 'owner' => ['login' => 'author']],
            200,
        ];
        yield 'missing owner' => [['full_name' => 'author/theme', 'stargazers_count' => 12], 200];
        yield 'renamed repository' => [
            ['full_name' => 'author/renamed', 'stargazers_count' => 12, 'owner' => ['login' => 'author']],
            200,
        ];
        yield 'redirect' => [[], 301];
        yield 'rate limit' => [[], 429];
    }

    #[DataProvider('unusableRepositoryResponses')]
    public function test_failed_metadata_refresh_preserves_last_success(array $response, int $status): void
    {
        $this->seedRepository();
        $metadata = app(RepositoryMetadata::class);
        $before = $metadata->read('https://github.com/author/theme');
        $this->travel(1)->hours();
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['https://api.github.com/repos/author/theme' => Http::response($response, $status)]);
        $metadata->refresh(['https://github.com/author/theme']);
        $this->assertSame($before, $metadata->read('https://github.com/author/theme'));
    }

    public function test_timeout_preserves_last_success(): void
    {
        $this->seedRepository();
        $metadata = app(RepositoryMetadata::class);
        $before = $metadata->read('https://github.com/author/theme');
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['https://api.github.com/repos/author/theme' => Http::failedConnection()]);
        $metadata->refresh(['https://github.com/author/theme']);
        $this->assertSame($before, $metadata->read('https://github.com/author/theme'));
    }

    public static function unusableAvatars(): iterable
    {
        yield 'redirect' => ['', 302, ['Location' => 'https://evil.test/avatar.png']];
        yield 'oversized' => [str_repeat('x', (1024 * 1024) + 1), 200, ['Content-Type' => 'image/png']];
        yield 'wrong MIME' => ['<svg xmlns="http://www.w3.org/2000/svg"></svg>', 200, ['Content-Type' => 'image/png']];
        yield 'wrong header' => [null, 200, ['Content-Type' => 'text/html']];
    }

    #[DataProvider('unusableAvatars')]
    public function test_avatar_failure_keeps_usable_old_avatar_while_valid_star_data_updates(
        ?string $bytes,
        int $status,
        array $headers,
    ): void {
        $this->seedRepository();
        $metadata = app(RepositoryMetadata::class);
        $before = $metadata->read('https://github.com/author/theme');
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.github.com/repos/author/theme' => Http::response($this->repository(
                'stargazers_count',
                'https://avatars.githubusercontent.com/u/12?v=4',
                15,
            )),
            'https://avatars.githubusercontent.com/u/12?v=4' => Http::response(
                $bytes ?? $this->png(),
                $status,
                $headers,
            ),
        ]);
        $metadata->refresh(['https://github.com/author/theme']);
        $after = $metadata->read('https://github.com/author/theme');
        $this->assertSame(15, $after['stars']);
        $this->assertSame($before['avatar_url'], $after['avatar_url']);
        $this->get($after['avatar_url'])->assertOk()->assertContent($this->png());
    }

    public function test_unapproved_avatar_host_is_never_requested(): void
    {
        Http::fake(['https://api.github.com/repos/author/theme' => Http::response($this->repository(
            'stargazers_count',
            'https://evil.test/avatar.png',
        ))]);
        $metadata = app(RepositoryMetadata::class);
        $metadata->refresh(['https://github.com/author/theme']);
        $this->assertSame(12, $metadata->read('https://github.com/author/theme')['stars']);
        $this->assertNull($metadata->read('https://github.com/author/theme')['avatar_url']);
        Http::assertSentCount(1);
    }

    public function test_avatar_larger_than_dimension_limit_is_not_published(): void
    {
        $image = imagecreatetruecolor(1025, 1);
        ob_start();
        imagepng($image);
        $bytes = ob_get_clean();
        Http::fake([
            'https://api.github.com/repos/author/theme' => Http::response($this->repository()),
            'https://avatars.githubusercontent.com/u/12?v=4' => Http::response($bytes, 200, [
                'Content-Type' => 'image/png',
            ]),
        ]);
        app(RepositoryMetadata::class)->refresh(['https://github.com/author/theme']);
        $this->assertSame(12, app(RepositoryMetadata::class)->read('https://github.com/author/theme')['stars']);
        $this->assertNull(app(RepositoryMetadata::class)->read('https://github.com/author/theme')['avatar_url']);
    }

    public function test_public_dns_answers_are_accepted_but_a_mixed_private_answer_is_not(): void
    {
        $resolver = new class extends PublicHostResolver {
            public array $answers = ['8.8.8.8', '2606:4700:4700::1111'];

            #[\Override]
            protected function lookup(string $host): array
            {
                return $this->answers;
            }
        };
        $this->assertSame('8.8.8.8', $resolver->resolve('api.github.com'));
        $resolver->answers[] = '127.0.0.1';
        $this->expectException(RuntimeException::class);
        $resolver->resolve('api.github.com');
    }

    public function test_catalog_refresh_includes_installed_local_repositories_and_reads_never_refresh(): void
    {
        $this->putPackage($this->root, 'local');
        $responses = $this->catalogResponses([$this->entry('example'), $this->entry('example', 2)]);
        $responses['https://api.github.com/repos/example/local'] = Http::response([
            'full_name' => 'example/local',
            'stargazers_count' => 7,
            'owner' => ['login' => 'example'],
        ]);
        $responses['https://api.github.com/repos/example/example'] = Http::response([
            'full_name' => 'example/example',
            'stargazers_count' => 9,
            'owner' => ['login' => 'example'],
        ]);
        Http::fake($responses);
        app(ThemeCatalog::class)->refresh();
        $this->assertSame(7, app(RepositoryMetadata::class)->read('https://github.com/example/local')['stars']);
        $this->assertSame(9, app(RepositoryMetadata::class)->read('https://github.com/example/example')['stars']);
        $this->assertCount(
            1,
            Http::recorded(
                fn (Request $request): bool => $request->url() === 'https://api.github.com/repos/example/example',
            ),
        );
        Http::swap(new Factory);
        Http::preventStrayRequests();
        app(ThemeCatalog::class)->read();
        app(RepositoryMetadata::class)->read('https://github.com/example/local');
        Http::assertNothingSent();
    }

    public function test_real_transport_receives_only_a_pinned_public_address(): void
    {
        Http::swap(new Factory);
        Http::allowStrayRequests(['https://api.github.com/repos/author/theme']);
        $resolver = Mockery::mock(PublicHostResolver::class);
        $resolver->shouldReceive('resolve')->once()->with('api.github.com')->andReturn('8.8.8.8');
        $transport = Mockery::mock(CurlHandler::class);
        $transport
            ->shouldReceive('__invoke')
            ->once()
            ->withArgs(function (RequestInterface $request, array $options): bool {
                $this->assertSame('api.github.com', $request->getUri()->getHost());
                $this->assertSame(['api.github.com:443:8.8.8.8'], $options['curl'][CURLOPT_RESOLVE]);
                $this->assertSame('', $options['proxy']);
                $this->assertFalse($options['allow_redirects']);

                return true;
            })
            ->andReturn(new FulfilledPromise(new Response(200, [], '{}')));
        $client = new RepositoryHttpClient($resolver, $transport);
        $this->assertSame(
            200,
            $client->repository(ThemeRepository::parse('https://github.com/author/theme'))->status(),
        );
    }

    public static function rejectedAddresses(): iterable
    {
        foreach ([
            '127.0.0.1',
            '10.0.0.1',
            '169.254.169.254',
            '192.168.1.1',
            '0.0.0.0',
            '::1',
            'fc00::1',
            '::ffff:127.0.0.1',
            '2001:db8::1',
        ] as $address) {
            yield $address => [$address];
        }
    }

    #[DataProvider('rejectedAddresses')]
    public function test_non_public_dns_answers_are_rejected(string $address): void
    {
        $resolver = new class($address) extends PublicHostResolver {
            public function __construct(
                private string $answer,
            ) {}

            #[\Override]
            protected function lookup(string $host): array
            {
                return [$this->answer];
            }
        };
        $this->expectException(RuntimeException::class);
        $resolver->resolve('api.github.com');
    }

    private function seedRepository(): void
    {
        Http::fake([
            'https://api.github.com/repos/author/theme' => Http::response($this->repository(), 200, [
                'ETag' => '"repo-1"',
                'Last-Modified' => 'Mon, 02 Nov 2026 10:00:00 GMT',
            ]),
            'https://avatars.githubusercontent.com/u/12?v=4' => Http::response($this->png(), 200, [
                'Content-Type' => 'image/png',
                'ETag' => '"avatar-1"',
            ]),
        ]);
        app(RepositoryMetadata::class)->refresh(['https://github.com/author/theme']);
    }

    private function repository(
        string $starsField = 'stargazers_count',
        ?string $avatar = 'https://avatars.githubusercontent.com/u/12?v=4',
        int $stars = 12,
    ): array {
        return [
            'full_name' => 'author/theme',
            $starsField => $stars,
            'owner' => ['login' => 'author', 'avatar_url' => $avatar],
        ];
    }

    private function png(): string
    {
        return base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/i9sAAAAASUVORK5CYII=',
        );
    }
}
