<?php

declare(strict_types=1);

namespace App\Theming\Manifest;

final readonly class SemVersion
{
    /** @param list<string> $release @param list<string> $prerelease */
    private function __construct(
        private array $release,
        private array $prerelease,
    ) {}

    public static function parse(mixed $value): ?self
    {
        if (
            ! is_string($value)
            || ! preg_match('/\A(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(?:-([0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*))?(?:\+[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?\z/', $value, $matches)
        ) {
            return null;
        }
        $prerelease = isset($matches[4]) && $matches[4] !== '' ? explode('.', $matches[4]) : [];
        foreach ($prerelease as $identifier) {
            if (ctype_digit($identifier) && strlen($identifier) > 1 && $identifier[0] === '0') {
                return null;
            }
        }

        return new self(array_slice($matches, 1, 3), $prerelease);
    }

    public function compare(self $other): int
    {
        foreach ($this->release as $index => $number) {
            $comparison = self::compareNumber($number, $other->release[$index]);
            if ($comparison !== 0) {
                return $comparison;
            }
        }
        if ($this->prerelease === [] || $other->prerelease === []) {
            return ($this->prerelease === []) <=> ($other->prerelease === []);
        }
        foreach ($this->prerelease as $index => $identifier) {
            if (! isset($other->prerelease[$index])) {
                return 1;
            }
            $right = $other->prerelease[$index];
            $leftNumeric = ctype_digit($identifier);
            $rightNumeric = ctype_digit($right);
            $comparison = $leftNumeric && $rightNumeric
                ? self::compareNumber($identifier, $right)
                : ($leftNumeric !== $rightNumeric ? $rightNumeric <=> $leftNumeric : strcmp($identifier, $right));
            if ($comparison !== 0) {
                return $comparison <=> 0;
            }
        }

        return count($this->prerelease) <=> count($other->prerelease);
    }

    private static function compareNumber(string $left, string $right): int
    {
        return strlen($left) <=> strlen($right) ?: strcmp($left, $right) <=> 0;
    }
}
