<?php

declare(strict_types=1);

namespace App\Theming\Assets;

/** Validates resource syntax only; this is not a general CSS sandbox. */
final class ThemeCssPolicy
{
    /** @param array<string, string> $files */
    public function isSafe(string $css, string $path, array $files, bool $fragmentsOnly = false): bool
    {
        $tokens = $this->tokens($css);
        if ($tokens === null) {
            return false;
        }

        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            $name = strtolower($token['value']);
            if (
                $token['type'] === 'word'
                && (
                    in_array($name, ['-moz-binding', 'behavior'], true)
                    || ($tokens[$i + 1]['value'] ?? null) === '('
                    && in_array($name, ['expression', 'image-set', '-webkit-image-set', 'image', 'paint', 'src'], true)
                )
            ) {
                return false;
            }
            if ($token['value'] === '@' && isset($tokens[$i + 1])) {
                $atRule = strtolower($tokens[$i + 1]['value']);
                if (in_array($atRule, ['document', '-moz-document', 'namespace', 'charset'], true)) {
                    return false;
                }
                if ($atRule === 'import') {
                    if ($fragmentsOnly) {
                        return false;
                    }
                    $target = $tokens[$i + 2] ?? null;
                    if ($target === null) {
                        return false;
                    }
                    if ($target['type'] === 'string') {
                        $resolved = $this->resolve($target['value'], $path, $files, false);
                        if (($target['escaped'] ?? false) || $resolved === null || ! str_ends_with($resolved, '.css')) {
                            return false;
                        }
                    } elseif (
                        $target['type'] !== 'word'
                        || strtolower($target['value']) !== 'url'
                        || ($tokens[$i + 3]['value'] ?? null) !== '('
                    ) {
                        return false;
                    }
                }
            }
            if ($token['type'] === 'word' && $name === 'url' && ($tokens[$i + 1]['value'] ?? null) === '(') {
                $end = $i + 2;
                $reference = '';
                $string = false;
                for (; $end < $count && $tokens[$end]['value'] !== ')'; $end++) {
                    if (($tokens[$end]['escaped'] ?? false) || $tokens[$end]['value'] === '(' || $string) {
                        return false;
                    }
                    if ($tokens[$end]['type'] === 'string') {
                        if ($reference !== '') {
                            return false;
                        }
                        $string = true;
                    }
                    $reference .= $tokens[$end]['value'];
                }
                $resolved = $this->resolve($reference, $path, $files, $fragmentsOnly);
                if ($end === $count || $resolved === null) {
                    return false;
                }
                if (
                    ($tokens[$i - 2]['value'] ?? null) === '@'
                    && strtolower($tokens[$i - 1]['value'] ?? '') === 'import'
                    && ! str_ends_with($resolved, '.css')
                ) {
                    return false;
                }
                $i = $end;
            }
        }

        return true;
    }

    /** @param array<string, string> $files */
    private function resolve(string $reference, string $path, array $files, bool $fragmentsOnly): ?string
    {
        if (preg_match('/\A#[a-zA-Z_][a-zA-Z0-9_.:-]*\z/', $reference) === 1) {
            return $path;
        }
        if (
            $fragmentsOnly
            || $reference === ''
            || preg_match('/[\x00-\x20\x7f\\\\%?:]/', $reference) === 1
            || str_starts_with($reference, '/')
        ) {
            return null;
        }
        $parts = explode('#', $reference, 2);
        if (isset($parts[1]) && preg_match('/\A[a-zA-Z_][a-zA-Z0-9_.:-]*\z/', $parts[1]) !== 1) {
            return null;
        }
        $segments = explode('/', dirname($path));
        foreach (explode('/', $parts[0]) as $segment) {
            if ($segment === '..') {
                if (count($segments) <= 1) {
                    return null;
                }
                array_pop($segments);
            } elseif ($segment !== '.') {
                if ($segment === '') {
                    return null;
                }
                $segments[] = $segment;
            }
        }
        $resolved = implode('/', $segments);

        return ThemeAssetPolicy::isAssetPath($resolved) && array_key_exists($resolved, $files) ? $resolved : null;
    }

    /** @return list<array{type: string, value: string, escaped?: bool}>|null */
    private function tokens(string $css): ?array
    {
        if (! mb_check_encoding($css, 'UTF-8') || preg_match('/[\x00-\x08\x0b\x0e-\x1f\x7f]/', $css) === 1) {
            return null;
        }
        $tokens = [];
        $length = strlen($css);
        for ($i = 0; $i < $length;) {
            if (count($tokens) >= 65_536) {
                return null;
            }
            if (ctype_space($css[$i])) {
                $i++;

                continue;
            }
            if (substr($css, $i, 2) === '/*') {
                $end = strpos($css, '*/', $i + 2);
                if ($end === false) {
                    return null;
                }
                $i = $end + 2;

                continue;
            }
            $quote = $css[$i];
            if ($quote === '"' || $quote === "'") {
                $i++;
                $value = '';
                $escaped = false;
                while ($i < $length && $css[$i] !== $quote) {
                    if ($css[$i] === "\n" || $css[$i] === "\r") {
                        return null;
                    }
                    $escaped = $escaped || $css[$i] === '\\';
                    $character = $css[$i] === '\\' ? $this->escape($css, $i) : $css[$i++];
                    if ($character === null) {
                        return null;
                    }
                    $value .= $character;
                }
                if ($i >= $length) {
                    return null;
                }
                $i++;
                $tokens[] = ['type' => 'string', 'value' => $value, 'escaped' => $escaped];

                continue;
            }
            if ($this->isWord($css[$i]) || $css[$i] === '\\') {
                $value = '';
                $escaped = false;
                while ($i < $length && ($this->isWord($css[$i]) || $css[$i] === '\\')) {
                    $escaped = $escaped || $css[$i] === '\\';
                    $character = $css[$i] === '\\' ? $this->escape($css, $i) : $css[$i++];
                    if ($character === null) {
                        return null;
                    }
                    $value .= $character;
                }
                $tokens[] = ['type' => 'word', 'value' => $value, 'escaped' => $escaped];

                continue;
            }
            $tokens[] = ['type' => 'symbol', 'value' => $css[$i++]];
        }

        return $tokens;
    }

    private function isWord(string $character): bool
    {
        return ctype_alnum($character) || $character === '_' || $character === '-' || ord($character) >= 128;
    }

    private function escape(string $css, int &$offset): ?string
    {
        $offset++;
        if ($offset >= strlen($css) || $css[$offset] === "\n" || $css[$offset] === "\r" || $css[$offset] === "\f") {
            return null;
        }
        if (! ctype_xdigit($css[$offset])) {
            return $css[$offset++];
        }
        $hex = '';
        while ($offset < strlen($css) && strlen($hex) < 6 && ctype_xdigit($css[$offset])) {
            $hex .= $css[$offset++];
        }
        if ($offset < strlen($css) && ctype_space($css[$offset])) {
            if ($css[$offset] === "\r" && ($css[$offset + 1] ?? '') === "\n") {
                $offset++;
            }
            $offset++;
        }
        $codepoint = hexdec($hex);
        if ($codepoint === 0 || $codepoint > 0x10_FFFF || $codepoint >= 0xD800 && $codepoint <= 0xDFFF) {
            return null;
        }

        return mb_chr($codepoint, 'UTF-8');
    }
}
