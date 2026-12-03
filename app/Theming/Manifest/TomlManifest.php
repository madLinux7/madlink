<?php

declare(strict_types=1);

namespace App\Theming\Manifest;

use Devium\Toml\Toml;
use RuntimeException;
use stdClass;
use Throwable;

final class TomlManifest
{
    public static function decode(string $contents): stdClass
    {
        try {
            $manifest = Toml::decode($contents, asArray: false, asFloat: true);
            self::validateValues($manifest);

            return $manifest;
        } catch (Throwable $exception) {
            throw new RuntimeException('Invalid TOML manifest: '.$exception->getMessage(), previous: $exception);
        }
    }

    /** @param array<string, mixed>|stdClass $manifest */
    public static function encode(array|stdClass $manifest): string
    {
        $values = (array) $manifest;
        $groups = [];
        foreach ([
            ['slug', 'name', 'preview_gradient', 'preview_thumbnail'],
            ['repository_url', 'author', 'license'],
            ['tags', 'screenshots'],
            ['theme_version', 'contract_version', 'madlink_min_version'],
            ['link_type', 'avatar_customizable', 'avatar_breakpoint_class', 'requires_alpine', 'static_accent'],
        ] as $keys) {
            $group = [];
            foreach ($keys as $key) {
                if (! array_key_exists($key, $values)) {
                    continue;
                }

                $group[$key] = $values[$key];
                unset($values[$key]);
            }
            if ($group !== []) {
                $groups[] = trim(Toml::encode(self::toTables((object) $group)));
            }
        }
        if ($values !== []) {
            $groups[] = trim(Toml::encode(self::toTables((object) $values)));
        }

        return implode("\n\n", $groups)."\n";
    }

    public static function toArray(mixed $value): mixed
    {
        if ($value instanceof stdClass || is_array($value)) {
            return array_map(self::toArray(...), (array) $value);
        }

        return $value;
    }

    private static function toTables(mixed $value): mixed
    {
        if ($value instanceof stdClass || is_array($value) && ! array_is_list($value)) {
            return (object) array_map(self::toTables(...), (array) $value);
        }
        if (is_array($value)) {
            return array_map(self::toTables(...), $value);
        }

        return $value;
    }

    private static function validateValues(mixed $value, int $depth = 0): void
    {
        if ($depth > 128) {
            throw new RuntimeException('Manifest nesting exceeds 128 levels.');
        }
        if ($value instanceof stdClass || is_array($value)) {
            foreach ((array) $value as $item) {
                self::validateValues($item, $depth + 1);
            }
        } elseif (is_object($value) || is_float($value) && ! is_finite($value)) {
            throw new RuntimeException('Date/time values and non-finite numbers are not supported.');
        }
    }
}
