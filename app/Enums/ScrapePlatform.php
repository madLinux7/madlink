<?php

declare(strict_types=1);

namespace App\Enums;

enum ScrapePlatform: string
{
    case Linktree = 'linktree';
    case Beacons = 'beacons';

    public function baseUrl(): string
    {
        return match ($this) {
            self::Linktree => 'https://linktr.ee',
            self::Beacons => 'https://beacons.ai',
        };
    }

    public function displayName(): string
    {
        return match ($this) {
            self::Linktree => 'Linktree',
            self::Beacons => 'Beacons',
        };
    }

    public static function fromUrl(string $url): ?self
    {
        $parts = parse_url($url);
        if (
            $parts === false
            || filter_var($url, FILTER_VALIDATE_URL) === false
            || strtolower($parts['scheme'] ?? '') !== 'https'
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['port'])
            && $parts['port'] !== 443
        ) {
            return null;
        }

        foreach (self::cases() as $platform) {
            if (strtolower($parts['host'] ?? '') === parse_url($platform->baseUrl(), PHP_URL_HOST)) {
                return $platform;
            }
        }

        return null;
    }
}
