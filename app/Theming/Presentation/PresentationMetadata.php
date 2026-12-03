<?php

declare(strict_types=1);

namespace App\Theming\Presentation;

use Normalizer;
use stdClass;

final class PresentationMetadata
{
    /** @return list<string> */
    public static function faults(stdClass $manifest): array
    {
        $faults = [];
        if (property_exists($manifest, 'summary')) {
            $summary = $manifest->summary;
            if (
                ! $summary instanceof stdClass
                || ! property_exists($summary, 'en')
                || array_diff(array_keys((array) $summary), ['en', 'de']) !== []
            ) {
                $faults[] = 'summary must be a table with required en and optional de';
            } else {
                foreach ((array) $summary as $language => $text) {
                    if (
                        ! (
                            ! is_string($text)
                            || ! mb_check_encoding($text, 'UTF-8')
                            || trim($text) === ''
                            || grapheme_strlen($text) > 160
                            || preg_match('/[\p{Cc}\p{Cf}]/u', $text) === 1
                        )
                    ) {
                        continue;
                    }

                    $faults[] = 'summary.'.$language.' must contain 1–160 visible characters';
                }
            }
        }
        foreach (['tags', 'screenshots'] as $field) {
            if (! property_exists($manifest, $field)) {
                continue;
            }
            $values = $manifest->{$field};
            if (! is_array($values) || ! array_is_list($values) || count($values) > 6) {
                $faults[] = $field.' must be an array of at most six strings';

                continue;
            }
            $seen = [];
            foreach ($values as $index => $value) {
                $valid =
                    is_string($value)
                    && ($field === 'tags' ? self::validTag($value) : PresentationImage::isRootPath($value));
                if (! $valid) {
                    $faults[] =
                        $field
                        .'.'
                        .$index
                        .' is not a valid '
                        .($field === 'tags' ? 'word or uppercase acronym' : 'root raster filename');

                    continue;
                }
                $id = $field === 'tags' ? self::tagId($value) : $value;
                if (isset($seen[$id])) {
                    $faults[] = $field.'.'.$index.' duplicates another entry';
                }
                $seen[$id] = true;
            }
        }

        return $faults;
    }

    public static function tagId(string $tag): string
    {
        return mb_convert_case(self::normalize($tag), MB_CASE_FOLD, 'UTF-8');
    }

    public static function normalize(string $text): string
    {
        return Normalizer::normalize($text, Normalizer::FORM_C) ?: $text;
    }

    public static function validTag(string $tag): bool
    {
        if (! mb_check_encoding($tag, 'UTF-8')) {
            return false;
        }
        $tag = self::normalize($tag);
        $length = grapheme_strlen($tag);

        return (
            $length >= 3
            && $length <= 24
            && preg_match('/\A\p{Lu}\p{Ll}*(?:-\p{Ll}+)*\z/u', $tag) === 1
            || $length >= 2
            && $length <= 6
            && preg_match('/\A[\p{Lu}\p{Nd}]+(?:-[\p{Lu}\p{Nd}]+)*\z/u', $tag) === 1
            && preg_match('/\p{Lu}/u', $tag) === 1
        );
    }

    /** @return array{en?:string,de?:string} */
    public static function summary(stdClass $manifest): array
    {
        $result = [];
        foreach (['en', 'de'] as $locale) {
            $value = ($manifest->summary ?? null) instanceof stdClass ? $manifest->summary->{$locale} ?? null : null;
            if (is_string($value)) {
                $result[$locale] = self::normalize($value);
            }
        }

        return $result;
    }

    /** @return list<string> */
    public static function tags(stdClass $manifest): array
    {
        return (
            is_array($manifest->tags ?? null)
                ? array_values(array_map(self::normalize(...), array_filter($manifest->tags, is_string(...))))
                : []
        );
    }

    /** @return list<string> */
    public static function screenshots(stdClass $manifest): array
    {
        return (
            is_array($manifest->screenshots ?? null)
                ? array_values(array_filter($manifest->screenshots, is_string(...)))
                : []
        );
    }
}
