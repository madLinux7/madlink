<?php

declare(strict_types=1);

namespace App\Theming\Assets;

use DOMDocument;
use DOMElement;
use DOMProcessingInstruction;

/** Passive SVG subset; scripts, animation and non-fragment resources are denied. */
final class ThemeSvgPolicy
{
    private const ELEMENTS = [
        'svg',
        'g',
        'defs',
        'symbol',
        'use',
        'title',
        'desc',
        'metadata',
        'path',
        'rect',
        'circle',
        'ellipse',
        'line',
        'polyline',
        'polygon',
        'text',
        'tspan',
        'textpath',
        'a',
        'switch',
        'view',
        'lineargradient',
        'radialgradient',
        'stop',
        'pattern',
        'clippath',
        'mask',
        'marker',
        'filter',
        'feblend',
        'fecolormatrix',
        'fecomponenttransfer',
        'fecomposite',
        'feconvolvematrix',
        'fediffuselighting',
        'fedisplacementmap',
        'fedistantlight',
        'fedropshadow',
        'feflood',
        'fefunca',
        'fefuncb',
        'fefuncg',
        'fefuncr',
        'fegaussianblur',
        'feimage',
        'femerge',
        'femergenode',
        'femorphology',
        'feoffset',
        'fepointlight',
        'fespecularlighting',
        'fespotlight',
        'fetile',
        'feturbulence',
        'image',
        'style',
    ];

    public function isSafe(string $bytes): bool
    {
        if (
            ! mb_check_encoding($bytes, 'UTF-8')
            || str_contains($bytes, "\0")
            || preg_match('/<!\s*(?:DOCTYPE|ENTITY)/i', $bytes) === 1
        ) {
            return false;
        }

        $previous = libxml_use_internal_errors(true);
        try {
            $document = new DOMDocument;
            if (! $document->loadXML($bytes, LIBXML_NONET) || $document->doctype !== null) {
                return false;
            }
            $root = $document->documentElement;
            if ($root === null || $root->localName !== 'svg' || $root->namespaceURI !== 'http://www.w3.org/2000/svg') {
                return false;
            }
            foreach ($document->childNodes as $node) {
                if ($node instanceof DOMProcessingInstruction) {
                    return false;
                }
            }

            return $this->elementIsSafe($root);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function elementIsSafe(DOMElement $element): bool
    {
        $name = strtolower($element->localName);
        if ($element->namespaceURI !== 'http://www.w3.org/2000/svg' || ! in_array($name, self::ELEMENTS, true)) {
            return false;
        }
        $css = new ThemeCssPolicy;
        if ($name === 'style' && ! $css->isSafe($element->textContent, 'assets/image.svg', [], true)) {
            return false;
        }
        foreach ($element->attributes as $attribute) {
            $attributeName = strtolower($attribute->localName);
            if (
                str_starts_with($attributeName, 'on')
                || in_array($attributeName, ['base', 'src', 'srcset', 'ping', 'color-profile'], true)
            ) {
                return false;
            }
            if (
                $attribute->namespaceURI !== null
                && ! in_array(
                    $attribute->namespaceURI,
                    ['http://www.w3.org/1999/xlink', 'http://www.w3.org/XML/1998/namespace'],
                    true,
                )
            ) {
                return false;
            }
            if ($attributeName === 'href' && preg_match('/\A#[a-zA-Z_][a-zA-Z0-9_.:-]*\z/', $attribute->value) !== 1) {
                return false;
            }
            if (! $css->isSafe($attribute->value, 'assets/image.svg', [], true)) {
                return false;
            }
        }
        foreach ($element->childNodes as $child) {
            if (
                $child instanceof DOMProcessingInstruction
                || $child instanceof DOMElement
                && ! $this->elementIsSafe($child)
            ) {
                return false;
            }
        }

        return true;
    }
}
