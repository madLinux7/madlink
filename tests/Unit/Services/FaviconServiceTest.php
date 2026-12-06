<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\FaviconService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class FaviconServiceTest extends TestCase
{
    public function test_a_valid_url_yields_its_lowercase_hostname(): void
    {
        $this->assertSame('example.com', FaviconService::hostFor('https://Example.COM/pfad'));
    }

    /** @return array<string, array{string}> */
    public static function invalidUrls(): array
    {
        return [
            'injected query' => ['https://attacker.example&domain=x\\..\\github.com/'],
            'double dot' => ['https://a..example.com/'],
            'slash in host' => ['https://example.com%2Fevil.com/'],
            'percent encoding' => ['https://exa%6dple.com/'],
            'whitespace' => ['https://exa mple.com/'],
            'trailing dot' => ['https://example.com./'],
            'localhost' => ['http://localhost/'],
            'ipv4' => ['http://127.0.0.1/'],
            'non-ascii' => ['https://bücher.example/'],
            'no host' => ['/relative/path'],
        ];
    }

    #[DataProvider('invalidUrls')]
    public function test_an_invalid_host_yields_nothing(string $url): void
    {
        $this->assertNull(FaviconService::hostFor($url));
    }

    public function test_fetch_batch_only_fetches_valid_hosts(): void
    {
        Storage::fake('public');
        Http::fake(['https://www.google.com/s2/favicons*' => Http::response('icon', 200)]);

        $result = (new FaviconService)->fetchBatch([
            'https://Example.COM/a',
            'https://attacker.example&domain=x\\..\\github.com/',
            'http://localhost/',
        ]);

        $this->assertSame('uploads/favicons/example.com.ico', $result['https://Example.COM/a']);
        $this->assertNull($result['https://attacker.example&domain=x\\..\\github.com/']);
        $this->assertNull($result['http://localhost/']);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->url() === 'https://www.google.com/s2/favicons?domain=example.com&sz=64');
        $this->assertSame(['uploads/favicons/example.com.ico'], Storage::disk('public')->allFiles());
    }

    public function test_fetch_and_cache_skips_an_invalid_host(): void
    {
        Storage::fake('public');
        Http::fake();

        $this->assertNull((new FaviconService)->fetchAndCache('https://attacker.example&domain=x\\..\\github.com/'));
        Http::assertNothingSent();
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_a_failed_write_keeps_the_expired_icon_of_the_host(): void
    {
        Storage::fake('public');
        Http::fake(['https://www.google.com/s2/favicons*' => Http::response('new', 200)]);
        $path = 'uploads/favicons/example.com.ico';
        $real = Storage::disk('public');
        $real->put($path, 'old');
        touch($real->path($path), time() - 366 * 86_400);

        // A full volume: the write leaves an empty file behind and reports failure.
        $failing = Mockery::mock($real);
        $failing->shouldReceive('put')->andReturnUsing(function (string $target) use ($real): bool {
            $real->put($target, '');

            return false;
        });
        Storage::set('public', $failing);

        $this->assertSame(['https://example.com/a' => null], (new FaviconService)->fetchBatch(['https://example.com/a']));
        $this->assertNull((new FaviconService)->fetchAndCache('https://example.com/a'));
        $this->assertSame('old', $real->get($path));
        $this->assertSame([$path], $real->allFiles());
    }
}
