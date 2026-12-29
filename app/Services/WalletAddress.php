<?php

declare(strict_types=1);

namespace App\Services;

use phpseclib4\Crypt\Hash;

/** Checks crypto addresses offline, including the checksum of every format that has one. */
final class WalletAddress
{
    private const string BASE58 = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';

    private const string BASE58_XRP = 'rpshnaf39wBUDNEGHJKLM4PQRST7VWXYZ2bcdeCg65jkm8oFqi1tuvAxyz';

    private const string BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const string BECH32 = 'qpzry9x8gf2tvdw0s3jn54khce6mua7l';

    private const int BECH32_CHECKSUM = 1;

    private const int BECH32M_CHECKSUM = 0x2BC830A3;

    public static function isValid(string $platform, string $address): bool
    {
        return match ($platform) {
            'bitcoin' => self::isSegwit($address, 'bc') || self::isBase58Check($address, ["\x00", "\x05"]),
            'litecoin' => self::isSegwit($address, 'ltc')
                || self::isBase58Check($address, ["\x30", "\x32", "\x05"])
                || self::isLitecoinMweb($address),
            'dogecoin' => self::isBase58Check($address, ["\x1E", "\x16"]),
            'tron' => self::isBase58Check($address, ["\x41"]),
            'xrp' => self::isXrp($address),
            'ethereum', 'polygon' => self::isEthereum($address),
            // Solana addresses have no checksum.
            'solana' => \strlen(self::base58($address)) === 32,
            'monero' => self::isMonero($address),
            'xlm' => self::isStellar($address),
            'cardano' => self::isCardano($address),
            'polkadot' => self::isPolkadot($address),
            default => false,
        };
    }

    /** @param list<string> $prefixes */
    private static function isBase58Check(string $address, array $prefixes, int $payloadLength = 20): bool
    {
        $bytes = self::base58($address);
        $body = substr($bytes, 0, -4);

        return array_any(
            $prefixes,
            static fn (string $prefix): bool => str_starts_with($body, $prefix) && \strlen($body) === \strlen($prefix) + $payloadLength,
        ) && substr(hash('sha256', hash('sha256', $body, true), true), 0, 4) === substr($bytes, -4);
    }

    private static function isSegwit(string $address, string $network): bool
    {
        [$prefix, $values, $checksum] = self::bech32($address);
        $version = array_shift($values);
        $length = \strlen(self::bytes($values));

        return $prefix === $network && match ($version) {
            0 => $checksum === self::BECH32_CHECKSUM && ($length === 20 || $length === 32),
            1 => $checksum === self::BECH32M_CHECKSUM && $length === 32,
            default => false,
        };
    }

    private static function isLitecoinMweb(string $address): bool
    {
        [$prefix, $values, $checksum] = self::bech32($address);

        return $prefix === 'ltcmweb'
            && $checksum === self::BECH32_CHECKSUM
            && array_shift($values) === 0
            && \strlen(self::bytes($values)) === 66;
    }

    private static function isXrp(string $address): bool
    {
        $address = strtr($address, self::BASE58_XRP, self::BASE58);

        // The second form is the X-address: the account, a flag and the destination tag.
        return self::isBase58Check($address, ["\x00"]) || self::isBase58Check($address, ["\x05\x44"], 29);
    }

    private static function isEthereum(string $address): bool
    {
        if (preg_match('/^0x([0-9a-fA-F]{40})$/D', $address, $match) !== 1) {
            return false;
        }

        $lower = strtolower($match[1]);
        // Only the mixed case form of EIP-55 carries a checksum.
        if ($match[1] === $lower || $match[1] === strtoupper($match[1])) {
            return true;
        }

        $hash = bin2hex(self::keccak256($lower));
        foreach (str_split($lower) as $index => $character) {
            if ($match[1][$index] !== (hexdec($hash[$index]) >= 8 ? strtoupper($character) : $character)) {
                return false;
            }
        }

        return true;
    }

    private static function isMonero(string $address): bool
    {
        // Monero encodes blocks of 8 bytes on their own, the last block has 5 bytes.
        $bytes = '';
        foreach (str_split($address, 11) as $block) {
            $size = \strlen($block) === 11 ? 8 : 5;
            $bytes .= str_pad(ltrim(self::base58($block), "\x00"), $size, "\x00", STR_PAD_LEFT);
        }

        $length = match (substr($bytes, 0, 1)) {
            "\x12", "\x2A" => 69,
            "\x13" => 77,
            default => null,
        };

        return \strlen($bytes) === $length
            && \strlen($address) === intdiv($length, 8) * 11 + 7
            && substr(self::keccak256(substr($bytes, 0, -4)), 0, 4) === substr($bytes, -4);
    }

    private static function isStellar(string $address): bool
    {
        $bytes = self::bytes(self::values($address, self::BASE32));
        $length = match (substr($bytes, 0, 1)) {
            "\x30" => 35,
            "\x60" => 43,
            default => null,
        };
        if (\strlen($bytes) !== $length) {
            return false;
        }

        $crc = 0;
        foreach (str_split(substr($bytes, 0, -2)) as $byte) {
            $crc ^= \ord($byte) << 8;
            for ($bit = 0; $bit < 8; $bit++) {
                $crc = (($crc << 1) ^ (($crc & 0x8000) === 0 ? 0 : 0x1021)) & 0xFFFF;
            }
        }

        return pack('v', $crc) === substr($bytes, -2);
    }

    private static function isCardano(string $address): bool
    {
        [$prefix, $values, $checksum] = self::bech32($address);
        if ($prefix === 'addr' && $checksum === self::BECH32_CHECKSUM) {
            $bytes = self::bytes($values);
            $header = \ord(substr($bytes, 0, 1));
            $length = \strlen($bytes);

            return ($header & 0x0F) === 1 && match ($header >> 4) {
                0, 1, 2, 3 => $length === 57,
                4, 5 => $length > 29,
                6, 7 => $length === 29,
                default => false,
            };
        }

        // Byron era: a CBOR list of the tagged payload and its CRC32.
        return preg_match('/^\x82\xD8\x18\x58(.)(.+)\x1A(.{4})$/sD', self::base58($address), $match) === 1
            && \strlen($match[2]) === \ord($match[1])
            && pack('N', crc32($match[2])) === $match[3];
    }

    private static function isPolkadot(string $address): bool
    {
        $bytes = self::base58($address);

        // 0 is Polkadot, 42 the form that is valid on every Substrate network.
        return \strlen($bytes) === 35
            && \in_array(\ord($bytes[0]), [0, 42], true)
            && str_starts_with(sodium_crypto_generichash('SS58PRE'.substr($bytes, 0, 33), '', 64), substr($bytes, 33));
    }

    private static function keccak256(string $data): string
    {
        return new Hash('keccak256')->hash($data);
    }

    /** Returns an empty string for input that is not Base58. */
    private static function base58(string $text): string
    {
        // The longest address is a Byron address of a little more than 100 characters.
        if (\strlen($text) > 150) {
            return '';
        }

        $values = self::values($text, self::BASE58);
        $bytes = [];
        foreach ($values as $carry) {
            foreach ($bytes as $index => $byte) {
                $carry += $byte * 58;
                $bytes[$index] = $carry & 0xFF;
                $carry >>= 8;
            }
            if ($carry > 0) {
                $bytes[] = $carry;
            }
        }

        return $values === [] ? '' : str_repeat("\x00", strspn($text, '1')).strrev(pack('C*', ...$bytes));
    }

    /** @return array{string, list<int>, int} the prefix, the values without the checksum, and the checksum type */
    private static function bech32(string $address): array
    {
        $lower = strtolower($address);
        $separator = strrpos($lower, '1');
        if ($separator === false || \strlen($address) > 150 || ($address !== $lower && $address !== strtoupper($address))) {
            return ['', [], 0];
        }

        $prefix = substr($lower, 0, $separator);
        $values = self::values(substr($lower, $separator + 1), self::BECH32);
        $characters = array_map(\ord(...), str_split($prefix));
        $checksum = 1;
        foreach ([
            ...array_map(static fn (int $character): int => $character >> 5, $characters),
            0,
            ...array_map(static fn (int $character): int => $character & 31, $characters),
            ...$values,
        ] as $value) {
            $top = $checksum >> 25;
            $checksum = (($checksum & 0x1FFFFFF) << 5) ^ $value;
            foreach ([0x3B6A57B2, 0x26508E6D, 0x1EA119FA, 0x3D4233DD, 0x2A1462B3] as $bit => $generator) {
                $checksum ^= (($top >> $bit) & 1) === 1 ? $generator : 0;
            }
        }

        return [$prefix, \array_slice($values, 0, -6), $checksum];
    }

    /** @return list<int> the positions in the alphabet, empty when a character is not part of it */
    private static function values(string $text, string $alphabet): array
    {
        if ($text === '' || strspn($text, $alphabet) !== \strlen($text)) {
            return [];
        }

        return array_map(static fn (string $character): int => (int) strpos($alphabet, $character), str_split($text));
    }

    /**
     * Joins values of 5 bits to bytes. Returns an empty string when unused bits at the end are set.
     *
     * @param  list<int>  $values
     */
    private static function bytes(array $values): string
    {
        $bits = implode('', array_map(static fn (int $value): string => \sprintf('%05b', $value), $values));
        $unused = \strlen($bits) % 8;
        if ($unused > 4 || ($unused > 0 && (int) substr($bits, -$unused) !== 0)) {
            return '';
        }

        return implode('', array_map(static fn (string $byte): string => \chr((int) bindec($byte)), str_split(substr($bits, 0, \strlen($bits) - $unused), 8)));
    }
}
