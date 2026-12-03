<?php

declare(strict_types=1);

namespace App\Theming\Presentation;

use App\Theming\Assets\ThemeAssetPolicy;
use App\Theming\Distribution\ThemeRepository;
use Closure;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\Node;
use stdClass;
use Throwable;

final class ThemePresentation
{
    public const int REVISION = 1;

    private const int README_MAX_BYTES = 128 * 1024;

    /**
     * @param  array<string,string>  $files  Inventory-checked bytes from one package snapshot.
     * @param  array<string,string|int|null>  $identity  Server-selected package identity.
     * @param  Closure(string,string,string):?string  $mediaUrl  Publish checked bytes and return their local URL.
     * @return array{revision:int,identity:array<string,string|int|null>,summary:array{en?:string,de?:string},tags:list<array{id:string,label:string}>,gallery:list<array{path:string,url:string,thumbnail:bool}>,readmes:array{en:?string,de:?string}}
     */
    public function extract(
        array $files,
        stdClass $manifest,
        array $identity,
        ?string $repositoryUrl,
        ?string $commit,
        Closure $mediaUrl,
    ): array {
        $media = [];
        $mediaFailure = null;
        $imageUrl = static function (string $path) use ($files, $mediaUrl, &$media, &$mediaFailure): ?string {
            if (array_key_exists($path, $media)) {
                return $media[$path];
            }
            $bytes = $files[$path] ?? null;
            $mime = is_string($bytes) ? PresentationImage::mime($path, $bytes) : null;
            try {
                return $media[$path] = $mime !== null ? $mediaUrl($path, $bytes, $mime) : null;
            } catch (Throwable $exception) {
                $mediaFailure = $exception;
                throw $exception;
            }
        };
        $gallery = [];
        $paths = PresentationMetadata::screenshots($manifest);
        $thumbnail = null;
        if (($manifest->preview_thumbnail ?? false) === true) {
            $thumbnails = array_values(array_filter(array_keys($files), ThemeAssetPolicy::isThumbnailPath(...)));
            if (count($thumbnails) === 1) {
                $thumbnail = $thumbnails[0];
                array_unshift($paths, $thumbnail);
            }
        }
        foreach (array_unique($paths) as $path) {
            if (! PresentationImage::isRootPath($path)) {
                continue;
            }
            $url = $imageUrl($path);
            if ($url !== null) {
                $gallery[] = ['path' => $path, 'url' => $url, 'thumbnail' => $path === $thumbnail];
            }
        }
        $readmes = [];
        foreach (['en' => 'README.md', 'de' => 'README.de.md'] as $locale => $path) {
            $readmes[$locale] = $this->readme($files[$path] ?? null, $repositoryUrl, $commit, $imageUrl);
        }
        if ($mediaFailure !== null) {
            throw $mediaFailure;
        }

        return [
            'revision' => self::REVISION,
            'identity' => $identity,
            'summary' => PresentationMetadata::summary($manifest),
            'tags' => array_map(static fn (string $tag): array => [
                'id' => PresentationMetadata::tagId($tag),
                'label' => $tag,
            ], PresentationMetadata::tags($manifest)),
            'gallery' => $gallery,
            'readmes' => $readmes,
        ];
    }

    /**
     * @param  array{revision:int,identity:array<string,string|int|null>,summary:array{en?:string,de?:string},tags:list<array{id:string,label:string}>,gallery:list<array{path:string,url:string,thumbnail:bool}>,readmes:array{en:?string,de:?string}}  $presentation
     * @return array{revision:int,identity:array<string,string|int|null>,summary:?string,tags:list<array{id:string,label:string}>,gallery:list<array{path:string,url:string,thumbnail:bool,alt:string}>,readme_html:?string,readme_language:?string}
     */
    public function localize(array $presentation, string $locale, string $themeName): array
    {
        $locale = $locale === 'de' ? 'de' : 'en';
        $language = $locale === 'de' && ($presentation['readmes']['de'] ?? null) !== null ? 'de' : 'en';
        $html = $presentation['readmes'][$language] ?? null;
        $number = 0;
        $gallery = array_map(static function (array $image) use ($locale, $themeName, &$number): array {
            $alt = $image['thumbnail']
                ? ($locale === 'de' ? 'Vorschau von ' : 'Preview of ').$themeName
                : 'Screenshot '.++$number.($locale === 'de' ? ' von ' : ' of ').$themeName;

            return [...$image, 'alt' => $alt];
        }, $presentation['gallery']);

        return [
            'revision' => $presentation['revision'],
            'identity' => $presentation['identity'],
            'summary' => $presentation['summary'][$locale] ?? $presentation['summary']['en'] ?? null,
            'tags' => $presentation['tags'],
            'gallery' => $gallery,
            'readme_html' => $html,
            'readme_language' => $html !== null ? $language : null,
        ];
    }

    /** @param Closure(string):?string $imageUrl */
    private function readme(?string $markdown, ?string $repositoryUrl, ?string $commit, Closure $imageUrl): ?string
    {
        if (
            $markdown === null
            || trim($markdown) === ''
            || strlen($markdown) > self::README_MAX_BYTES
            || ! mb_check_encoding($markdown, 'UTF-8')
        ) {
            return null;
        }
        try {
            $environment = new Environment([
                'html_input' => 'strip',
                'allow_unsafe_links' => false,
                'max_nesting_level' => 10,
            ]);
            $environment->addExtension(new CommonMarkCoreExtension);
            $environment->addExtension(new GithubFlavoredMarkdownExtension);
            $environment->addEventListener(DocumentParsedEvent::class, function (DocumentParsedEvent $event) use (
                $imageUrl,
                $repositoryUrl,
                $commit,
            ): void {
                $resources = [];
                $walker = $event->getDocument()->walker();
                while ($walk = $walker->next()) {
                    $node = $walk->getNode();
                    if ($walk->isEntering() && ($node instanceof Image || $node instanceof Link)) {
                        $resources[] = $node;
                    }
                }
                foreach ($resources as $node) {
                    $url = $this->normalizedUrl($node->getUrl());
                    if ($node instanceof Image) {
                        while ($url !== null && str_starts_with($url, './')) {
                            $url = substr($url, 2);
                        }
                        $resolved = $url !== null && PresentationImage::isPackagePath($url) ? $imageUrl($url) : null;
                    } else {
                        $resolved = $url !== null ? $this->linkUrl($url, $repositoryUrl, $commit) : null;
                    }
                    if ($resolved === null) {
                        $this->unwrap($node);
                    } else {
                        $node->setUrl($resolved);
                    }
                }
            });
            $html = (string) new MarkdownConverter($environment)->convert($markdown);

            return trim(strip_tags($html)) !== '' || str_contains($html, '<img ') ? $html : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function normalizedUrl(string $url): ?string
    {
        for ($i = 0; $i < 4; $i++) {
            $decoded = rawurldecode(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($decoded === $url) {
                break;
            }
            $url = $decoded;
        }
        if (
            ! mb_check_encoding($url, 'UTF-8')
            || preg_match('/[\x00-\x20\x7f\\\\]/u', $url) === 1
            || preg_match('/%[0-9a-f]{2}/i', $url) === 1
        ) {
            return null;
        }

        return $url;
    }

    private function linkUrl(string $url, ?string $repositoryUrl, ?string $commit): ?string
    {
        if (str_starts_with($url, '#')) {
            return $url;
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (in_array($scheme, ['https', 'http'], true)) {
            return is_string(parse_url($url, PHP_URL_HOST)) && parse_url($url, PHP_URL_HOST) !== '' ? $url : null;
        }
        if ($scheme === 'mailto') {
            return strlen($url) > 7 ? $url : null;
        }
        if ($scheme !== '' || str_starts_with($url, '/') || $url === '') {
            return null;
        }
        $repository = ThemeRepository::parse($repositoryUrl);
        if ($repository === null || ! is_string($commit) || preg_match('/\A[a-f0-9]{40}\z/', $commit) !== 1) {
            return null;
        }
        $parts = parse_url($url);
        $path = $parts['path'] ?? '';
        $segments = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '..') {
                return null;
            }
            if ($segment !== '.' && $segment !== '') {
                $segments[] = rawurlencode($segment);
            }
        }
        if ($segments === []) {
            return null;
        }
        $base =
            $repositoryUrl
            .($repository->host === 'github.com' ? '/blob/' : '/src/commit/')
            .$commit
            .'/'
            .implode('/', $segments);

        return (
            $base
            .(isset($parts['query']) ? '?'.$parts['query'] : '')
            .(isset($parts['fragment']) ? '#'.$parts['fragment'] : '')
        );
    }

    private function unwrap(Node $node): void
    {
        while ($child = $node->firstChild()) {
            $node->insertBefore($child);
        }
        $node->detach();
    }
}
