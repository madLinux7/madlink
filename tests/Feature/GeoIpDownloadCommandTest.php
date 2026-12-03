<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\GeoIpService;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use MaxMind\Db\Reader;
use Override;
use Phar;
use PharData;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class GeoIpDownloadCommandTest extends TestCase
{
    private const string NOW = '2026-12-02 12:00:00';

    private const string SOURCE_PUBLISHED = 'Tue, 01 Dec 2026 06:48:06 GMT';

    private const string LICENSE_KEY = 'test-license-key-7f3a9c';

    private string $directory;

    private string $databasePath;

    /** @var list<string> */
    private array $logged = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(self::NOW);
        $this->directory = sys_get_temp_dir().'/madlink-geoip-test-'.bin2hex(random_bytes(6));
        mkdir($this->directory);
        $this->databasePath = $this->directory.'/country.mmdb';
        $this->app->instance(GeoIpService::class, new class($this->databasePath) extends GeoIpService
        {
            public function __construct(private readonly string $path) {}

            #[Override]
            public function getDatabasePath(): string
            {
                return $this->path;
            }
        });
        Event::listen(MessageLogged::class, function (MessageLogged $event): void {
            $this->logged[] = $event->message.' '.json_encode($event->context);
        });
    }

    #[Override]
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        foreach (glob($this->directory.'/{,.}*', GLOB_BRACE) ?: [] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        rmdir($this->directory);
        parent::tearDown();
    }

    public function test_downloads_a_valid_database_when_none_is_installed(): void
    {
        $this->fakeSource(self::SOURCE_PUBLISHED, gzencode(self::database(strtotime('2026-12-01 12:00 UTC'))));

        $this->artisan('app:download-geoip', ['--provider' => 'dbip'])->assertSuccessful();

        $this->assertSame(strtotime('2026-12-01 12:00 UTC'), $this->installedBuildEpoch());
        $this->assertSame(['country.mmdb'], $this->directoryEntries());
        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && $request->url() === 'https://download.db-ip.com/free/dbip-country-lite-2026-12.mmdb.gz');
    }

    public function test_only_checks_when_installed_database_is_newer_than_source(): void
    {
        $installed = $this->install(strtotime('2026-12-01 12:00 UTC'), strtotime('2026-12-02 08:00:00'));
        $this->fakeSource(self::SOURCE_PUBLISHED, gzencode(self::database(strtotime('2026-12-02 12:00 UTC'))));

        $this->artisan('app:download-geoip', ['--provider' => 'dbip'])->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'HEAD');
        $this->assertSame($installed, file_get_contents($this->databasePath));
    }

    public function test_replaces_database_when_source_is_newer(): void
    {
        $this->install(strtotime('2026-11-01 12:00 UTC'), strtotime('2026-11-02 08:00:00'));
        $this->fakeSource(self::SOURCE_PUBLISHED, gzencode(self::database(strtotime('2026-12-01 12:00 UTC'))));

        $this->artisan('app:download-geoip', ['--provider' => 'dbip'])->assertSuccessful();

        $this->assertSame(strtotime('2026-12-01 12:00 UTC'), $this->installedBuildEpoch());
        $this->assertSame(['country.mmdb'], $this->directoryEntries());
    }

    public function test_keeps_database_when_month_file_is_not_published_yet(): void
    {
        $installed = $this->install(strtotime('2026-11-01 12:00 UTC'), strtotime('2026-11-02 08:00:00'));
        Http::fake(['*' => Http::response('', 404)]);

        $this->artisan('app:download-geoip', ['--provider' => 'dbip'])->assertSuccessful();

        $this->assertSame($installed, file_get_contents($this->databasePath));
    }

    public static function corruptDownloads(): iterable
    {
        yield 'not gzip' => ['not a gzip archive'];
        yield 'gzip without a database' => [gzencode('not a MaxMind database')];
    }

    #[DataProvider('corruptDownloads')]
    public function test_corrupt_download_leaves_installed_database_untouched(string $body): void
    {
        $installed = $this->install(strtotime('2026-11-01 12:00 UTC'), strtotime('2026-11-02 08:00:00'));
        $this->fakeSource(self::SOURCE_PUBLISHED, $body);

        $this->artisan('app:download-geoip', ['--provider' => 'dbip'])->assertFailed();

        $this->assertSame($installed, file_get_contents($this->databasePath));
        $this->assertSame(['country.mmdb'], $this->directoryEntries());
    }

    public static function failingRequests(): iterable
    {
        yield 'check' => ['HEAD'];
        yield 'download' => ['GET'];
    }

    #[DataProvider('failingRequests')]
    public function test_network_error_leaves_installed_database_untouched(string $failingMethod): void
    {
        $installed = $this->install(strtotime('2026-11-01 12:00 UTC'), strtotime('2026-11-02 08:00:00'));
        $this->fakeConnectionFailure($failingMethod);

        $this->artisan('app:download-geoip', ['--provider' => 'dbip'])->assertFailed();

        $this->assertSame($installed, file_get_contents($this->databasePath));
        $this->assertSame(['country.mmdb'], $this->directoryEntries());
    }

    public function test_force_downloads_regardless_of_comparison(): void
    {
        $this->install(strtotime('2026-12-01 12:00 UTC'), strtotime('2026-12-02 08:00:00'));
        $this->fakeSource(self::SOURCE_PUBLISHED, gzencode(self::database(strtotime('2026-12-02 12:00 UTC'))));

        $this->artisan('app:download-geoip', ['--provider' => 'dbip', '--force' => true])->assertSuccessful();

        $this->assertSame(strtotime('2026-12-02 12:00 UTC'), $this->installedBuildEpoch());
    }

    public function test_installs_database_from_maxmind_archive(): void
    {
        $archive = new PharData($this->directory.'/source.tar');
        $archive->addFromString('GeoLite2-Country_20261201/GeoLite2-Country.mmdb', self::database(strtotime('2026-12-01 12:00 UTC')));
        $archive->addFromString('GeoLite2-Country_20261201/LICENSE.txt', 'license');
        $archive->compress(Phar::GZ);
        $body = (string) file_get_contents($this->directory.'/source.tar.gz');
        unlink($this->directory.'/source.tar');
        unlink($this->directory.'/source.tar.gz');
        $this->fakeSource(self::SOURCE_PUBLISHED, $body);

        $this->artisan('app:download-geoip', ['--provider' => 'maxmind', '--license-key' => self::LICENSE_KEY])->assertSuccessful();

        $this->assertSame(strtotime('2026-12-01 12:00 UTC'), $this->installedBuildEpoch());
        $this->assertSame(['country.mmdb'], $this->directoryEntries());
    }

    public function test_maxmind_without_license_key_fails_without_changes(): void
    {
        $installed = $this->install(strtotime('2026-11-01 12:00 UTC'), strtotime('2026-11-02 08:00:00'));
        Http::fake();
        $repository = Env::getRepository();
        $originalKey = $repository->get('MAXMIND_LICENSE_KEY');
        $repository->clear('MAXMIND_LICENSE_KEY');
        try {
            $this->artisan('app:download-geoip', ['--provider' => 'maxmind'])->assertFailed();
        } finally {
            if ($originalKey !== null) {
                $repository->set('MAXMIND_LICENSE_KEY', $originalKey);
            }
        }

        Http::assertNothingSent();
        $this->assertSame($installed, file_get_contents($this->databasePath));
    }

    #[DataProvider('failingRequests')]
    public function test_maxmind_connection_error_does_not_reveal_license_key(string $failingMethod): void
    {
        $this->install(strtotime('2026-11-01 12:00 UTC'), strtotime('2026-11-02 08:00:00'));
        $this->fakeConnectionFailure($failingMethod);

        $exitCode = Artisan::call('app:download-geoip', ['--provider' => 'maxmind', '--license-key' => self::LICENSE_KEY]);
        $output = Artisan::output();

        $this->assertSame(1, $exitCode);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), self::LICENSE_KEY));
        $this->assertStringContainsString('MaxMind', $output);
        $this->assertStringContainsString('ConnectionException', $output);
        $this->assertStringNotContainsString(self::LICENSE_KEY, $output);
        $this->assertStringNotContainsString('download.maxmind.com', $output);
        $this->assertNotEmpty($this->logged);
        foreach ($this->logged as $entry) {
            $this->assertStringNotContainsString(self::LICENSE_KEY, $entry);
            $this->assertStringNotContainsString('download.maxmind.com', $entry);
        }
    }

    public static function buildMonths(): iterable
    {
        yield 'same month keeps database' => ['2026-12-01 12:00 UTC', false];
        yield 'older month downloads' => ['2026-11-15 12:00 UTC', true];
    }

    #[DataProvider('buildMonths')]
    public function test_build_month_decides_when_source_has_no_last_modified(string $builtAt, bool $downloads): void
    {
        $this->install(strtotime($builtAt), strtotime('2026-12-02 08:00:00'));
        $this->fakeSource(null, gzencode(self::database(strtotime('2026-12-02 12:00 UTC'))));

        $this->artisan('app:download-geoip', ['--provider' => 'dbip'])->assertSuccessful();

        $this->assertSame($downloads ? strtotime('2026-12-02 12:00 UTC') : strtotime($builtAt), $this->installedBuildEpoch());
        Http::assertSentCount($downloads ? 2 : 1);
    }

    private function fakeSource(?string $lastModified, string $body): void
    {
        Http::fake(fn (Request $request) => $request->method() === 'HEAD'
            ? Http::response('', 200, $lastModified === null ? [] : ['Last-Modified' => $lastModified])
            : Http::response($body));
    }

    private function fakeConnectionFailure(string $failingMethod): void
    {
        Http::fake(fn (Request $request) => $request->method() === $failingMethod
            ? Http::failedConnection()($request)
            : Http::response('', 200, ['Last-Modified' => self::SOURCE_PUBLISHED]));
    }

    /** Installs a test database built at $buildEpoch whose file was last written at $modifiedAt. */
    private function install(int $buildEpoch, int $modifiedAt): string
    {
        $contents = self::database($buildEpoch);
        file_put_contents($this->databasePath, $contents);
        touch($this->databasePath, $modifiedAt);

        return $contents;
    }

    private function installedBuildEpoch(): int
    {
        $reader = new Reader($this->databasePath);
        $buildEpoch = $reader->metadata()->buildEpoch;
        $reader->close();

        return $buildEpoch;
    }

    /** @return list<string> */
    private function directoryEntries(): array
    {
        return array_values(array_diff(scandir($this->directory) ?: [], ['.', '..']));
    }

    /**
     * Builds the smallest valid IPv4 MaxMind DB: a single search-tree node without data records.
     */
    private static function database(int $buildEpoch): string
    {
        $metadata = self::encodeMap([
            'binary_format_major_version' => self::encodeUnsigned(5, 2),
            'binary_format_minor_version' => self::encodeUnsigned(5, 0),
            'build_epoch' => self::encodeUnsigned(9, $buildEpoch),
            'database_type' => self::encodeString('GeoLite2-Country'),
            'description' => self::encodeMap(['en' => self::encodeString('madlink test database')]),
            'ip_version' => self::encodeUnsigned(5, 4),
            'languages' => self::encodeArray([self::encodeString('en')]),
            'node_count' => self::encodeUnsigned(6, 1),
            'record_size' => self::encodeUnsigned(5, 24),
        ]);

        return "\x00\x00\x01\x00\x00\x01".str_repeat("\x00", 16)."\xAB\xCD\xEFMaxMind.com".$metadata;
    }

    private static function encodeControl(int $type, int $size): string
    {
        return $type <= 7 ? \chr(($type << 5) | $size) : \chr($size).\chr($type - 7);
    }

    private static function encodeString(string $value): string
    {
        return self::encodeControl(2, \strlen($value)).$value;
    }

    private static function encodeUnsigned(int $type, int $value): string
    {
        $bytes = ltrim(pack('J', $value), "\0");

        return self::encodeControl($type, \strlen($bytes)).$bytes;
    }

    /** @param array<string, string> $entries */
    private static function encodeMap(array $entries): string
    {
        $encoded = self::encodeControl(7, \count($entries));
        foreach ($entries as $key => $value) {
            $encoded .= self::encodeString($key).$value;
        }

        return $encoded;
    }

    /** @param list<string> $items */
    private static function encodeArray(array $items): string
    {
        return self::encodeControl(11, \count($items)).implode('', $items);
    }
}
