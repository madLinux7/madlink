<?php

declare(strict_types=1);

namespace App\Rules;

use App\Services\WalletAddress;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;
use Override;

class SupportLinkValue implements DataAwareRule, ValidationRule
{
    public const array DONATION_PLATFORMS = ['kofi', 'paypal', 'patreon', 'buymeacoffee'];

    public const array CRYPTO_PLATFORMS = [
        'bitcoin',
        'ethereum',
        'litecoin',
        'dogecoin',
        'tron',
        'solana',
        'monero',
        'xrp',
        'xlm',
        'cardano',
        'polkadot',
        'polygon',
    ];

    public const array PLATFORMS = [...self::DONATION_PLATFORMS, ...self::CRYPTO_PLATFORMS];

    /** @var array<string, mixed> */
    protected array $data = [];

    /** @param bool $checkAddress false for showing saved entries, so that one saved before this check does not vanish */
    public function __construct(private readonly bool $checkAddress = true) {}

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
        $valid = \is_string($value) && $value !== '' && ! preg_match('/[\x00-\x1F\x7F]/', $value);
        if (\in_array($platform, self::CRYPTO_PLATFORMS, true)) {
            if (! $valid || ($this->checkAddress ? ! WalletAddress::isValid($platform, $value) : mb_strlen($value) > 512)) {
                $fail("The :attribute is not a valid {$platform} address. Check it for typing errors.");
            }

            return;
        }

        if (! $valid || ! preg_match('/^https?:\/\/[^\s]+$/i', $value)) {
            $fail('The :attribute is not a valid support URL.');
        }
    }
}
