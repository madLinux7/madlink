<?php

declare(strict_types=1);

namespace App\Services;

use Sabberworm\CSS\OutputFormat;
use Sabberworm\CSS\Parser;
use Throwable;

class CssSanitizer
{
    private const array LINK_PROPERTIES = [
        'color',
        'background',
        'background-color',
        'border',
        'border-color',
        'border-radius',
        'border-style',
        'border-width',
        'box-shadow',
        'font-family',
        'font-size',
        'font-style',
        'font-weight',
        'letter-spacing',
        'line-height',
        'margin',
        'margin-block',
        'margin-inline',
        'opacity',
        'outline',
        'padding',
        'padding-block',
        'padding-inline',
        'text-align',
        'text-decoration',
        'text-shadow',
        'text-transform',
        'transform',
        'transition',
    ];

    public function sanitizeStylesheet(?string $css): string
    {
        if ($css === null || trim($css) === '') {
            return '';
        }

        if ($this->containsUnsafeStylesheetConstruct($css)) {
            return '';
        }

        try {
            $rendered = new Parser($css)->parse()->render();

            if ($this->containsUnsafeStylesheetConstruct($rendered)) {
                return '';
            }

            return str_replace('<', '\\3C ', $rendered);
        } catch (Throwable) {
            return '';
        }
    }

    public function sanitizeDeclarations(?string $css): string
    {
        if ($css === null || trim($css) === '') {
            return '';
        }

        if (preg_match('/[{}@]|\/\*/', $css) || $this->containsUnsafeConstruct($css)) {
            return '';
        }

        try {
            $document = new Parser(".madlink-scope{{$css}}")->parse();
            $block = $document->getAllDeclarationBlocks()[0] ?? null;
            if ($block === null) {
                return '';
            }
            if (array_any(
                $block->getDeclarations(),
                fn ($rule) => ! \in_array(strtolower($rule->getPropertyName()), self::LINK_PROPERTIES, true),
            )) {
                return '';
            }
            $rendered = $block->render(OutputFormat::createCompact());
            $start = strpos($rendered, '{');
            $end = strrpos($rendered, '}');

            $declarations = $start === false || $end === false
                ? ''
                : trim(substr($rendered, $start + 1, $end - $start - 1));

            return $this->containsUnsafeConstruct($declarations) ? '' : $declarations;
        } catch (Throwable) {
            return '';
        }
    }

    public function isSafeStylesheet(string $css): bool
    {
        return trim($css) === '' || $this->sanitizeStylesheet($css) !== '';
    }

    public function isSafeDeclarations(string $css): bool
    {
        return trim($css) === '' || $this->sanitizeDeclarations($css) !== '';
    }

    private function containsUnsafeConstruct(string $css): bool
    {
        // Backslash escapes and control characters are parsed differently by the parser and the browser.
        return (bool) preg_match(
            '/[\\\\\x00-\x08\x0B\x0C\x0E-\x1F\x7F]|<\/style|on[a-z]+\s*=|expression\s*\(|(?:url|image-set)\s*\(|behavior\s*:|-moz-binding\s*:/i',
            $css,
        );
    }

    private function containsUnsafeStylesheetConstruct(string $css): bool
    {
        return $this->containsUnsafeConstruct($css) || preg_match('/@(import|namespace|font-face)\b/i', $css) === 1;
    }
}
