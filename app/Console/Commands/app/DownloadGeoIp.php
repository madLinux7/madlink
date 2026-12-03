<?php

declare(strict_types=1);

namespace App\Console\Commands\app;

use App\Services\GeoIpService;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use MaxMind\Db\Reader;
use PharData;
use Throwable;

/**
 * Installs or refreshes the GeoIP country database.
 *
 * Output and log entries name the provider, the result and the HTTP status or error class only:
 * the MaxMind URL carries the license key, and HTTP client errors append that URL to their message.
 */
class DownloadGeoIp extends Command
{
    protected $signature = 'app:download-geoip
                            {--provider= : GeoIP provider: "dbip" or "maxmind" (default: GEOIP_PROVIDER, else "maxmind" when MAXMIND_LICENSE_KEY is set, else "dbip")}
                            {--license-key= : MaxMind license key (only for maxmind provider)}
                            {--force : Download even when the installed database is up-to-date}';

    protected $description = 'Download a newer GeoIP country database when the provider has one (DB-IP Lite by default)';

    public function handle(GeoIpService $geoIp): int
    {
        $licenseKey = $this->option('license-key') ?: env('MAXMIND_LICENSE_KEY');
        $provider = $this->option('provider') ?: env('GEOIP_PROVIDER') ?: ($licenseKey ? 'maxmind' : 'dbip');
        $targetPath = $geoIp->getDatabasePath();

        if ($provider === 'dbip') {
            $this->line('License: CC-BY-4.0 — https://db-ip.com/db/lite.php');
            $url = 'https://download.db-ip.com/free/dbip-country-lite-'.now()->format('Y-m').'.mmdb.gz';

            return $this->update('DB-IP', $url, $this->extractDbIp(...), $targetPath);
        }

        if ($provider !== 'maxmind') {
            $this->error("Unknown GeoIP provider: {$provider}");
            $this->line('Supported providers: dbip (default), maxmind');

            return self::FAILURE;
        }

        if (! $licenseKey) {
            $this->error('No MaxMind license key provided.');
            $this->line('');
            $this->line('Get a free license key at: https://www.maxmind.com/en/geolite2/signup');
            $this->line('');
            $this->line('Then run:');
            $this->line('  php artisan app:download-geoip --provider=maxmind --license-key=YOUR_KEY');
            $this->line('');
            $this->line('Or set GEOIP_PROVIDER=maxmind and MAXMIND_LICENSE_KEY in your .env.');

            return self::FAILURE;
        }

        $url =
            'https://download.maxmind.com/app/geoip_download?'
            .http_build_query([
                'edition_id' => 'GeoLite2-Country',
                'license_key' => $licenseKey,
                'suffix' => 'tar.gz',
            ]);

        return $this->update('MaxMind', $url, $this->extractMaxMind(...), $targetPath);
    }

    /**
     * Downloads when nothing is installed, the source is newer, or --force is given, then swaps the file atomically.
     *
     * @param  Closure(string, string): bool  $extract  writes the database from the archive body to the given path
     */
    private function update(string $provider, string $url, Closure $extract, string $targetPath): int
    {
        if (! $this->option('force') && is_file($targetPath)) {
            try {
                $check = $this->http()->timeout(30)->head($url);
            } catch (Throwable $e) {
                return $this->report('error', $provider, 'check failed ('.class_basename($e).')');
            }

            if ($check->status() === 404) {
                return $this->report('info', $provider, 'no database published for this month yet, kept installed database');
            }
            if (! $check->successful()) {
                return $this->report('error', $provider, "check failed (HTTP {$check->status()})");
            }
            if ($this->isCurrent($check->header('Last-Modified'), $targetPath)) {
                return $this->report('info', $provider, 'installed database is up-to-date');
            }
        }

        try {
            $response = $this->http()->timeout(120)->get($url);
        } catch (Throwable $e) {
            return $this->report('error', $provider, 'download failed ('.class_basename($e).')');
        }

        if ($response->status() === 404) {
            return $this->report('info', $provider, 'no database published for this month yet');
        }
        if (! $response->successful()) {
            return $this->report('error', $provider, "download failed (HTTP {$response->status()})");
        }

        $temporaryPath = '';
        try {
            $directory = \dirname($targetPath);
            if (! is_dir($directory)) {
                mkdir($directory, 0o755, true);
            }
            // Same directory keeps the rename atomic; readers holding the old file keep their handle.
            $temporaryPath = (string) tempnam($directory, 'country.mmdb.');
            if (! $extract($response->body(), $temporaryPath)) {
                return $this->report('error', $provider, 'downloaded archive contains no database');
            }
            new Reader($temporaryPath)->close();
            chmod($temporaryPath, 0o644);
            rename($temporaryPath, $targetPath);
        } catch (Throwable $e) {
            return $this->report('error', $provider, 'downloaded database is invalid ('.class_basename($e).')');
        } finally {
            if ($temporaryPath !== '' && is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
        }

        return $this->report('info', $provider, 'installed new database');
    }

    private function http(): PendingRequest
    {
        return Http::connectTimeout(5);
    }

    /**
     * Compares the source's Last-Modified with the installed file's mtime; without that header, the build month decides.
     */
    private function isCurrent(string $lastModified, string $targetPath): bool
    {
        $published = $lastModified === '' ? false : strtotime($lastModified);
        if ($published !== false) {
            return $published <= (int) filemtime($targetPath);
        }

        try {
            $reader = new Reader($targetPath);
            $buildEpoch = $reader->metadata()->buildEpoch;
            $reader->close();
        } catch (Throwable) {
            return false;
        }

        return gmdate('Y-m', $buildEpoch) === gmdate('Y-m', now()->getTimestamp());
    }

    /**
     * Writes to the console and the log, because the scheduler and container start discard console output.
     *
     * @param  'info'|'error'  $level
     */
    private function report(string $level, string $provider, string $result): int
    {
        $message = "GeoIP update ({$provider}): {$result}";
        Log::log($level, $message);

        if ($level === 'info') {
            $this->info($message);

            return self::SUCCESS;
        }

        $this->error($message);

        return self::FAILURE;
    }

    private function extractDbIp(string $archive, string $targetPath): bool
    {
        $database = gzdecode($archive);

        return $database !== false && file_put_contents($targetPath, $database) !== false;
    }

    private function extractMaxMind(string $archive, string $targetPath): bool
    {
        $archivePath = $targetPath.'.tar.gz';
        $extractDir = $targetPath.'.d';

        try {
            file_put_contents($archivePath, $archive);
            new PharData($archivePath)->extractTo($extractDir);
            $database = (glob($extractDir.'/*/*.mmdb') ?: [])[0] ?? null;

            return $database !== null && rename($database, $targetPath);
        } finally {
            File::delete($archivePath);
            File::deleteDirectory($extractDir);
        }
    }
}
