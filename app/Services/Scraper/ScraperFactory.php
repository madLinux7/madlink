<?php

declare(strict_types=1);

namespace App\Services\Scraper;

use App\Enums\ScrapePlatform;
use InvalidArgumentException;

class ScraperFactory
{
    public function resolve(string $url): ScraperInterface
    {
        $platform = ScrapePlatform::fromUrl($url);

        if (! $platform) {
            throw new InvalidArgumentException('Unsupported platform for URL.');
        }

        return match ($platform) {
            ScrapePlatform::Linktree => app(LinktreeScraper::class),
            ScrapePlatform::Beacons => app(BeaconsScraper::class),
        };
    }
}
