<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;
use Override;

class SocialLinkUrl implements DataAwareRule, ValidationRule
{
    private const string HTTP_URL_PATTERN = '/^https?:\/\/(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}(?::[0-9]{1,5})?(?:[\/?#][^\s]*)?$/i';

    /** @var array<string, list<string>> */
    public const array PLATFORM_HOSTS = [
        'facebook' => ['facebook.com'],
        'twitter' => ['twitter.com', 'x.com'],
        'instagram' => ['instagram.com'],
        'tiktok' => ['tiktok.com'],
        'snapchat' => ['snapchat.com'],
        'spotify' => ['spotify.com'],
        'tidal' => ['tidal.com'],
        'deezer' => ['deezer.com'],
        'applemusic' => ['music.apple.com'],
        'amazonmusic' => ['music.amazon.com'],
        'pandora' => ['pandora.com'],
        'youtube' => ['youtube.com', 'youtu.be'],
        'twitch' => ['twitch.tv'],
        'linkedin' => ['linkedin.com', 'linked.in'],
        'github' => ['github.com'],
    ];

    public const array PLATFORMS = [
        'facebook',
        'twitter',
        'instagram',
        'tiktok',
        'snapchat',
        'spotify',
        'tidal',
        'deezer',
        'applemusic',
        'amazonmusic',
        'pandora',
        'youtube',
        'twitch',
        'linkedin',
        'github',
        'website',
        'email',
    ];

    /** @var array<string, mixed> */
    protected array $data = [];

    #[Override]
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    #[Override]
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $platform = data_get($this->data, Str::beforeLast($attribute, '.').'.platform');
        $valid =
            \is_string($value)
            && (
                $platform === 'email'
                    ? preg_match('/^mailto:[^\s@]+@[^\s@]+\.[^\s@]+$/i', $value) === 1
                    : preg_match(self::HTTP_URL_PATTERN, $value) === 1
                    && self::matchesPlatformHost($platform, $value)
            );

        if (! $valid) {
            $fail('The :attribute must use mailto for email or http(s) for social links.');
        }
    }

    private static function matchesPlatformHost(mixed $platform, string $value): bool
    {
        if ($platform === 'website') {
            return true;
        }

        $host = parse_url($value, PHP_URL_HOST);
        if (! \is_string($host) || ! isset(self::PLATFORM_HOSTS[$platform])) {
            return false;
        }

        $host = strtolower($host);

        return array_any(
            self::PLATFORM_HOSTS[$platform],
            fn ($allowedHost) => $host === $allowedHost || str_ends_with($host, '.'.$allowedHost),
        );
    }
}
