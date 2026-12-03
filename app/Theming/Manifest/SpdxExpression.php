<?php

declare(strict_types=1);

namespace App\Theming\Manifest;

final class SpdxExpression
{
    /** SPDX license-list-data v3.27.0, https://github.com/spdx/license-list-data (CC0-1.0). */
    public static function isValid(mixed $value): bool
    {
        if (! is_string($value) || $value === '' || strlen($value) > 1024) {
            return false;
        }
        preg_match_all('/[A-Za-z0-9.+:-]+|[()]|\S/', $value, $matches);
        $catalog = json_decode(
            (string) file_get_contents(__DIR__.'/spdx-identifiers.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $offset = 0;

        return self::expression($matches[0], $offset, $catalog, 0) && $offset === count($matches[0]);
    }

    /** @param list<string> $tokens @param array{licenses:list<string>, exceptions:list<string>} $catalog */
    private static function expression(array $tokens, int &$offset, array $catalog, int $depth): bool
    {
        if ($depth > 32 || ! self::term($tokens, $offset, $catalog, $depth)) {
            return false;
        }
        while (in_array($tokens[$offset] ?? null, ['AND', 'OR'], true)) {
            $offset++;
            if (! self::term($tokens, $offset, $catalog, $depth)) {
                return false;
            }
        }

        return true;
    }

    /** @param list<string> $tokens @param array{licenses:list<string>, exceptions:list<string>} $catalog */
    private static function term(array $tokens, int &$offset, array $catalog, int $depth): bool
    {
        $token = $tokens[$offset++] ?? '';
        if ($token === '(') {
            return self::expression($tokens, $offset, $catalog, $depth + 1) && ($tokens[$offset++] ?? '') === ')';
        }
        $identifier = str_ends_with($token, '+') ? substr($token, 0, -1) : $token;
        if (
            ! in_array($identifier, $catalog['licenses'], true)
            && ! preg_match('/\A(?:DocumentRef-[A-Za-z0-9.-]+:)?LicenseRef-[A-Za-z0-9.-]+\z/', $token)
        ) {
            return false;
        }
        if (($tokens[$offset] ?? '') === 'WITH') {
            $offset++;

            return in_array($tokens[$offset++] ?? '', $catalog['exceptions'], true);
        }

        return true;
    }
}
