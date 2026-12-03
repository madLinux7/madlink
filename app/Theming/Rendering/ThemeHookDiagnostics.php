<?php

declare(strict_types=1);

namespace App\Theming\Rendering;

use App\Enums\LinkType;
use App\Theming\Theme;
use DOMDocument;
use DOMElement;
use DOMXPath;

/** Checks rendered hook conformance, not package loadability or PHP safety. */
final class ThemeHookDiagnostics
{
    /**
     * @param  array<string, mixed>  $context
     * @return list<string>
     */
    public function inspect(Theme $theme, string $html, array $context): array
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML(
                '<!doctype html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>',
                LIBXML_NONET,
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $xpath = new DOMXPath($document);
        $roots = $xpath->query('//*[@data-preview-root and not(ancestor-or-self::template)]');
        if ($roots->length !== 1) {
            return ['Theme contract: expected exactly one live data-preview-root.'];
        }

        /** @var DOMElement $root */
        $root = $roots->item(0);
        $diagnostics = [];
        $classes = preg_split('/\s+/', trim($root->getAttribute('class')));
        $pageRoots = $xpath->query(
            '//*[contains(concat(" ", normalize-space(@class), " "), " madlink-page ") and not(ancestor-or-self::template)]',
        );
        if (
            $pageRoots->length !== 1
            || ! in_array('madlink-page', $classes, true)
            || ! in_array('madlink-'.$theme->slug, $classes, true)
        ) {
            $diagnostics[] = 'Theme contract: data-preview-root must be the single .madlink-page root with the declared theme class.';
        }

        $diagnostics = [...$diagnostics, ...$this->contentHooks($xpath, $root, $context)];
        $lists = $xpath->query('//*[@data-preview-links and not(ancestor-or-self::template)]');
        $rootLists = $xpath->query('.//*[@data-preview-links and not(ancestor-or-self::template)]', $root);
        if ($lists->length !== 1 || $rootLists->length !== 1) {
            $diagnostics[] = 'Theme contract: expected exactly one live data-preview-links list inside data-preview-root.';
        } else {
            /** @var DOMElement $list */
            $list = $rootLists->item(0);
            $capabilities = $xpath->query('//*[@data-preview-link-type and not(ancestor-or-self::template)]');
            if ($capabilities->length !== 1 || ! $list->hasAttribute('data-preview-link-type')) {
                $diagnostics[] = 'Theme contract: expected exactly one data-preview-link-type on the link list.';
            }
            if ($list->getAttribute('data-preview-link-type') !== $theme->linkType->value) {
                $diagnostics[] = 'Theme contract: data-preview-link-type must be literal and match manifest link_type.';
            }
            $diagnostics = [...$diagnostics, ...$this->liveLinks($xpath, $list, $theme->linkType, $context['links'])];
        }

        if ($context['isPreview']) {
            $diagnostics = [...$diagnostics, ...$this->templates($xpath, $root, $theme->linkType)];
        }

        return array_values(array_unique($diagnostics));
    }

    /**
     * @param  array<string, mixed>  $context
     * @return list<string>
     */
    private function contentHooks(DOMXPath $xpath, DOMElement $root, array $context): array
    {
        $diagnostics = [];
        $required = ['data-preview-title'];
        if ($context['isPreview'] || $context['page']->bio !== null && $context['page']->bio !== '') {
            $required[] = 'data-preview-bio';
        }
        if ($context['isPreview'] || $context['profileImageUrl'] !== null) {
            $required[] = 'data-preview-profile-image';
        }
        foreach ($required as $hook) {
            if ($xpath->query('.//*[@'.$hook.' and not(ancestor-or-self::template)]', $root)->length !== 0) {
                continue;
            }

            $diagnostics[] = 'Theme contract: expected at least one live '.$hook.' inside data-preview-root.';
        }
        if (
            $xpath->query(
                './/*[@data-preview-profile-image and not(self::img) and not(ancestor-or-self::template)]',
                $root,
            )->length > 0
        ) {
            $diagnostics[] = 'Theme contract: data-preview-profile-image must be on an img element.';
        }
        if ($xpath->query('.//*[@data-preview-sticky-header and not(ancestor-or-self::template)]', $root)->length > 1) {
            $diagnostics[] = 'Theme contract: expected at most one live data-preview-sticky-header inside data-preview-root.';
        }

        return $diagnostics;
    }

    /** @return list<string> */
    private function templates(DOMXPath $xpath, DOMElement $root, LinkType $linkType): array
    {
        $diagnostics = [];
        $expected = ['default' => 1, 'top' => $linkType === LinkType::LinkTile ? 1 : 0];
        foreach ($expected as $variant => $count) {
            if (
                $xpath->query(
                    './/*[@data-preview-link-template="'.$variant.'" and not(ancestor::template)]',
                    $root,
                )->length === $count
            ) {
                continue;
            }

            $diagnostics[] =
                'Theme contract: expected '
                .$count
                .' data-preview-link-template="'
                .$variant
                .'" inside data-preview-root.';
        }

        /** @var DOMElement $template */
        foreach ($xpath->query('//*[@data-preview-link-template and not(ancestor::template)]') as $template) {
            if ($template->tagName !== 'template') {
                $diagnostics[] = 'Theme contract: data-preview-link-template must mark an inert template element.';
            }
            if (
                $xpath->query('ancestor::*[@data-preview-root]', $template)->length !== 1
                || $xpath->query('ancestor::*[@data-preview-links]', $template)->length !== 0
            ) {
                $diagnostics[] = 'Theme contract: link templates must be inside data-preview-root and outside data-preview-links.';
            }
            if (! array_key_exists($template->getAttribute('data-preview-link-template'), $expected)) {
                $diagnostics[] = 'Theme contract: unsupported data-preview-link-template variant.';
            }
            $children = $xpath->query('./*', $template);
            if ($children->length !== 1 || ! $children->item(0)->hasAttribute('data-preview-link-id')) {
                $diagnostics[] = 'Theme contract: each link template must contain one link component root.';

                continue;
            }

            /** @var DOMElement $link */
            $link = $children->item(0);
            if ($link->getAttribute('data-preview-link-id') !== '__preview_link__') {
                $diagnostics[] = 'Theme contract: link templates must use the inert __preview_link__ key.';
            }
            $diagnostics = [
                ...$diagnostics,
                ...$this->linkHooks($xpath, $link, $template->getAttribute('data-preview-link-template'), true),
            ];
        }

        return array_values(array_unique($diagnostics));
    }

    /**
     * @param  list<LinkDisplay>  $links
     * @return list<string>
     */
    private function liveLinks(DOMXPath $xpath, DOMElement $list, LinkType $linkType, array $links): array
    {
        $diagnostics = [];
        $children = $xpath->query('./*[@data-preview-link-id and not(self::template)]', $list);
        $allLinks = $xpath->query('//*[@data-preview-link-id and not(ancestor-or-self::template)]');
        $keys = [];
        /** @var DOMElement $child */
        foreach ($children as $index => $child) {
            $keys[] = $child->getAttribute('data-preview-link-id');
            $variant = $linkType === LinkType::LinkTile && ($links[$index]->is_top ?? false) ? 'top' : 'default';
            $diagnostics = [...$diagnostics, ...$this->linkHooks($xpath, $child, $variant, false)];
        }
        if (
            $allLinks->length !== $children->length
            || count(array_unique($keys)) !== count($keys)
            || $keys !== array_map(static fn (LinkDisplay $link): string => $link->key, $links)
        ) {
            $diagnostics[] = 'Theme contract: live data-preview-link-id hooks must be unique direct children of data-preview-links in prepared link order.';
        }

        return $diagnostics;
    }

    /** @return list<string> */
    private function linkHooks(DOMXPath $xpath, DOMElement $link, string $variant, bool $isTemplate): array
    {
        $diagnostics = [];
        $depth = $isTemplate ? 1 : 0;
        $scope = 'descendant-or-self::*[count(ancestor-or-self::template) = '.$depth.']';
        if ($xpath->query($scope.'[@data-preview-link-id]', $link)->length !== 1) {
            $diagnostics[] = 'Theme contract: expected one data-preview-link-id per link component.';
        }
        if ($xpath->query($scope.'[@data-preview-link-title]', $link)->length !== 1) {
            $diagnostics[] = 'Theme contract: expected one data-preview-link-title per link component.';
        }
        if (
            $link->getAttribute('data-preview-link-variant') !== $variant
            || $xpath->query($scope.'[@data-preview-link-variant]', $link)->length !== 1
        ) {
            $diagnostics[] = 'Theme contract: data-preview-link-variant must match the component variant on its root.';
        }
        foreach (['data-preview-link-thumbnail', 'data-preview-link-favicon'] as $hook) {
            $media = $xpath->query($scope.'[@'.$hook.']', $link);
            if (
                $media->length > 1
                || $isTemplate
                && $media->length !== 1
                || $media->length === 1
                && $media->item(0)->nodeName !== 'img'
            ) {
                $diagnostics[] =
                    'Theme contract: '
                    .$hook
                    .' must identify at most one img per link and exactly one slot per template.';
            }
        }
        foreach (['data-preview-link-favicon-wrapper', 'data-preview-link-overlay'] as $hook) {
            if ($xpath->query($scope.'[@'.$hook.']', $link)->length <= 1) {
                continue;
            }

            $diagnostics[] = 'Theme contract: expected at most one '.$hook.' per link component.';
        }

        return $diagnostics;
    }
}
