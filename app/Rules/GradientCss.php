<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

readonly class GradientCss implements ValidationRule
{
    private const array GRADIENT_FUNCTIONS = [
        'linear-gradient',
        'radial-gradient',
        'conic-gradient',
        'repeating-linear-gradient',
        'repeating-radial-gradient',
        'repeating-conic-gradient',
    ];

    /** All CSS named colors from the CSS Color Module Level 4 spec. */
    private const array NAMED_COLORS = [
        'aliceblue',
        'antiquewhite',
        'aqua',
        'aquamarine',
        'azure',
        'beige',
        'bisque',
        'black',
        'blanchedalmond',
        'blue',
        'blueviolet',
        'brown',
        'burlywood',
        'cadetblue',
        'chartreuse',
        'chocolate',
        'coral',
        'cornflowerblue',
        'cornsilk',
        'crimson',
        'cyan',
        'darkblue',
        'darkcyan',
        'darkgoldenrod',
        'darkgray',
        'darkgreen',
        'darkgrey',
        'darkkhaki',
        'darkmagenta',
        'darkolivegreen',
        'darkorange',
        'darkorchid',
        'darkred',
        'darksalmon',
        'darkseagreen',
        'darkslateblue',
        'darkslategray',
        'darkslategrey',
        'darkturquoise',
        'darkviolet',
        'deeppink',
        'deepskyblue',
        'dimgray',
        'dimgrey',
        'dodgerblue',
        'firebrick',
        'floralwhite',
        'forestgreen',
        'fuchsia',
        'gainsboro',
        'ghostwhite',
        'gold',
        'goldenrod',
        'gray',
        'green',
        'greenyellow',
        'grey',
        'honeydew',
        'hotpink',
        'indianred',
        'indigo',
        'ivory',
        'khaki',
        'lavender',
        'lavenderblush',
        'lawngreen',
        'lemonchiffon',
        'lightblue',
        'lightcoral',
        'lightcyan',
        'lightgoldenrodyellow',
        'lightgray',
        'lightgreen',
        'lightgrey',
        'lightpink',
        'lightsalmon',
        'lightseagreen',
        'lightskyblue',
        'lightslategray',
        'lightslategrey',
        'lightsteelblue',
        'lightyellow',
        'lime',
        'limegreen',
        'linen',
        'magenta',
        'maroon',
        'mediumaquamarine',
        'mediumblue',
        'mediumorchid',
        'mediumpurple',
        'mediumseagreen',
        'mediumslateblue',
        'mediumspringgreen',
        'mediumturquoise',
        'mediumvioletred',
        'midnightblue',
        'mintcream',
        'mistyrose',
        'moccasin',
        'navajowhite',
        'navy',
        'oldlace',
        'olive',
        'olivedrab',
        'orange',
        'orangered',
        'orchid',
        'palegoldenrod',
        'palegreen',
        'paleturquoise',
        'palevioletred',
        'papayawhip',
        'peachpuff',
        'peru',
        'pink',
        'plum',
        'powderblue',
        'purple',
        'rebeccapurple',
        'red',
        'rosybrown',
        'royalblue',
        'saddlebrown',
        'salmon',
        'sandybrown',
        'seagreen',
        'seashell',
        'sienna',
        'silver',
        'skyblue',
        'slateblue',
        'slategray',
        'slategrey',
        'snow',
        'springgreen',
        'steelblue',
        'tan',
        'teal',
        'thistle',
        'tomato',
        'turquoise',
        'violet',
        'wheat',
        'white',
        'whitesmoke',
        'yellow',
        'yellowgreen',
    ];

    /**
     * Gradient structural keywords and CSS color-space keywords that may appear
     * inside a gradient function but are NOT colors themselves.
     */
    private const array GRADIENT_KEYWORDS = [
        'to',
        'left',
        'right',
        'top',
        'bottom',
        'center',
        'at',
        'from',
        'in',
        'by',
        'circle',
        'ellipse',
        'closest-side',
        'farthest-side',
        'closest-corner',
        'farthest-corner',
        'srgb',
        'srgb-linear',
        'display-p3',
        'a98-rgb',
        'prophoto-rgb',
        'rec2020',
        'xyz',
        'xyz-d50',
        'xyz-d65',
        'longer',
        'shorter',
        'increasing',
        'decreasing',
        'specified',
        'hue',
        'deg',
        'turn',
        'rad',
        'grad',
        'px',
        'em',
        'rem',
        'vh',
        'vw',
        'vmin',
        'vmax',
        'oklab',
        'oklch',
        'hsl',
        'hwb',
        'lch',
        'lab',
        'none',
        'ch',
        'ex',
        'ic',
        'lh',
        'rlh',
        'vb',
        'vi',
        'svw',
        'svh',
        'dvw',
        'dvh',
        'lvw',
        'lvh',
        'svmin',
        'svmax',
        'dvmin',
        'dvmax',
        'lvmin',
        'lvmax',
        'pt',
        'pc',
        'in',
        'cm',
        'mm',
        'Q',
        'cqw',
        'cqh',
        'cqi',
        'cqb',
        'cqmin',
        'cqmax',
    ];

    /**
     * @return array<string, true> set of every allowed bare word
     */
    private function allowedWordsSet(): array
    {
        static $set = null;

        if ($set !== null) {
            return $set;
        }

        $words = array_merge(
            self::NAMED_COLORS,
            self::GRADIENT_KEYWORDS,
            self::GRADIENT_FUNCTIONS,
            // colour function names
            ['rgb', 'rgba', 'hsl', 'hsla', 'hwb', 'lab', 'lch', 'oklab', 'oklch', 'color'],
            // function-name parts (so "repeating-linear-gradient" doesn't count as garbage)
            ['linear', 'radial', 'conic', 'gradient', 'repeating'],
        );

        return array_fill_keys($words, true);
    }

    /**
     * Regex for valid CSS hex colors: 3, 4, 6, or 8 hex digits.
     */
    private const string HEX_PATTERN = '#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})\b';

    /**
     * CSS color function names.
     */
    private const string COLOR_FUNCS = 'rgb|rgba|hsl|hsla|hwb|lab|lch|oklab|oklch|color';

    /**
     * Split comma-separated tokens respecting nested parentheses.
     *
     * @return list<string>
     */
    private function splitArgs(string $inner): array
    {
        $segments = [];
        $depth = 0;
        $current = '';

        for ($i = 0, $len = strlen($inner); $i < $len; $i++) {
            $ch = $inner[$i];

            if ($ch === '(') {
                $depth++;
                $current .= $ch;
            } elseif ($ch === ')') {
                $depth--;
                $current .= $ch;
            } elseif ($ch === ',' && $depth === 0) {
                $segments[] = trim($current);
                $current = '';
            } else {
                $current .= $ch;
            }
        }

        $remaining = trim($current);
        if ($remaining !== '') {
            $segments[] = $remaining;
        }

        return $segments;
    }

    /**
     * Check whether a single segment (comma-separated color-stop) contains
     * at least one CSS color value.
     */
    private function segmentHasColor(string $segment): bool
    {
        if (preg_match('~'.self::HEX_PATTERN.'~', $segment)) {
            return true;
        }

        if (preg_match('~\b(?:'.self::COLOR_FUNCS.')\s*\(~i', $segment)) {
            return true;
        }

        if (preg_match('~\b(?:'.implode('|', self::NAMED_COLORS).')\b~i', $segment)) {
            return true;
        }

        return false;
    }

    #[\Override]
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('The custom gradient must be a valid CSS gradient function with at least one color.');

            return;
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return;
        }

        /** 1. Must start with a valid CSS gradient function */
        $prefix = '(?:'.implode('|', array_map('preg_quote', self::GRADIENT_FUNCTIONS)).')';

        if (! preg_match("~^{$prefix}\s*\(~i", $trimmed)) {
            $fail('The custom gradient must be a valid CSS gradient function with at least one color.');

            return;
        }

        /** 2. Balanced parentheses and ensure no trailing characters */
        $balance = 0;
        $length = strlen($trimmed);
        $hasOpened = false;

        for ($i = 0; $i < $length; $i++) {
            if ($trimmed[$i] === '(') {
                $balance++;
                $hasOpened = true;
            } elseif ($trimmed[$i] === ')') {
                $balance--;
            }

            if ($balance < 0) {
                $fail('The custom gradient has mismatched parentheses.');

                return;
            }

            // If the main function's parenthesis has closed, but we are not at the end of the string
            if ($hasOpened && $balance === 0 && $i !== ($length - 1)) {
                $fail('The custom gradient has trailing characters after the main function.');

                return;
            }
        }

        if ($balance !== 0) {
            $fail('The custom gradient has mismatched parentheses.');

            return;
        }

        /** 3. Reject empty color functions — rgb(), hsl(), etc. */
        if (preg_match('~\b(?:'.self::COLOR_FUNCS.')\s*\(\s*\)~i', $trimmed)) {
            $fail('Color function must not be empty.');

            return;
        }

        /** 4. No trailing orphan comma before closing paren */
        if (preg_match('/,\s*\)/', $trimmed)) {
            $fail('Trailing comma before closing parenthesis is not allowed.');

            return;
        }

        /** 5. Reject dangerous CSS injection patterns */
        $dangerous = ['url(', 'expression(', '<', '>', '{', '}', ';'];

        foreach ($dangerous as $pattern) {
            if (! str_contains(strtolower($trimmed), $pattern)) {
                continue;
            }

            $fail('The custom gradient contains disallowed characters or patterns.');

            return;
        }

        /** 6. Only allow characters valid inside a CSS gradient function */
        if (preg_match('~[^a-zA-Z0-9#%(),./\s\-+@]~', $trimmed)) {
            $fail('The custom gradient must be a valid CSS gradient function with at least one color.');

            return;
        }

        /** 7. Extract inner args and check every comma-separated segment */
        $inner = preg_replace('~^[a-z-]+\s*\(~i', '', $trimmed);
        $inner = preg_replace('~\)$~', '', $inner);

        if (trim($inner) === '') {
            $fail('The custom gradient must contain at least one color stop.');

            return;
        }

        $segments = $this->splitArgs($inner);

        foreach ($segments as $i => $segment) {
            $segment = trim($segment);

            if ($segment === '') {
                $fail('Each color stop must contain a color value.');

                return;
            }

            /** The first segment may be a structural prefix (e.g. "from 0deg")
             *  rather than a color. All other checks (bare-word whitelist,
             *  bare-number guard, character whitelist) still apply. */
            if ($i > 0 && ! $this->segmentHasColor($segment)) {
                $fail('Each color stop must contain at least one color.');

                return;
            }

            /** A bare digit before a hex/function color (no unit) is invalid.
             *  e.g. "2 #fff" → should be "2% #fff" or just "#fff". */
            if (preg_match('~\b\d+\s*(?:#|\b(?:'.self::COLOR_FUNCS.')\s*\()~i', $segment)) {
                $fail('Numeric value before a color must include a CSS unit (%, deg, px, etc.).');

                return;
            }
        }

        /** 8. After a color function's closing paren, the next non-whitespace
         *     character must be a comma, a number (position value), or end.
         *     This catches missing-separator cases like rgb(255,0,0)#hex */
        if (preg_match('~\)\s*[a-zA-Z#(]~', $trimmed)) {
            $fail('Colors must be separated by a comma.');

            return;
        }

        /** 9. Every bare letter-word must be an allowed CSS keyword, named
         *     color, colour-function name, or function-name part.
         *     This catches garbage like rgba(BULLSHIT,1,2) or →rgb(FooBar).
         *     Hex values are stripped first so ff/abc inside #ff0000/#abc
         *     don't raise false positives. */
        $noHex = preg_replace('~#[0-9a-fA-F]{3,8}\b~', '', $trimmed);
        $allowed = $this->allowedWordsSet();

        if (preg_match_all('~([a-zA-Z][a-zA-Z0-9\-]*)~', $noHex, $matches)) {
            foreach ($matches[1] as $word) {
                $lower = strtolower($word);

                if (! isset($allowed[$lower])) {
                    $fail("The custom gradient contains an unrecognized word \"{$word}\".");

                    return;
                }
            }
        }
    }
}
