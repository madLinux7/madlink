<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiValidationException;
use App\Models\Page;
use App\Models\User;
use DOMDocument;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class LinkMetadataService
{
    public function __construct(
        private readonly RestrictedHttpFetcher $fetcher,
        private readonly TemporaryAssetService $assets,
    ) {}

    /**
     * An API token gets the image's address, because a staged copy would stay behind and block an account deletion.
     *
     * @return array{title: ?string, thumbnail: ?array{asset_key?: string, url: string}}
     */
    public function resolve(Page $page, User $user, string $url): array
    {
        $result = $this->fetcher->getResult($url, RestrictedHttpFetcher::HTML_MAX_BYTES, [
            'Accept' => 'text/html,application/xhtml+xml',
            'User-Agent' => 'madlink-metadata/1.0',
        ]);
        $response = $result->response;
        $contentType = strtolower(trim(explode(';', $response->header('Content-Type'))[0]));
        if (! $response->successful() || ! \in_array($contentType, ['text/html', 'application/xhtml+xml'], true)) {
            throw new RuntimeException('The URL did not return an HTML page.');
        }

        [$title, $imageUrl] = $this->parse($response->body(), $result->effectiveUrl);
        if ($user->apiToken() !== null) {
            return ['title' => $title, 'thumbnail' => $imageUrl === null ? null : ['url' => $imageUrl]];
        }

        $thumbnail = null;
        if ($imageUrl !== null && $user->can('writeMedia', $page)) {
            try {
                $staged = $this->assets->stageRemoteMedia($page, $user, 'link-thumbnail', $imageUrl);
                $thumbnail = ['asset_key' => $staged['key'], 'url' => $staged['url']];
            } catch (QueryException $exception) {
                throw $exception;
            } catch (RuntimeException|ApiValidationException) {
                $thumbnail = null;
            }
        }

        return ['title' => $title, 'thumbnail' => $thumbnail];
    }

    /** @return array{?string, ?string} */
    private function parse(string $html, string $effectiveUrl): array
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (! $loaded) {
            return [null, null];
        }

        $metadata = [];
        foreach ($document->getElementsByTagName('meta') as $element) {
            $name = strtolower(trim($element->getAttribute('property') ?: $element->getAttribute('name')));
            $content = $this->normalize($element->getAttribute('content'));
            if ($name !== '' && $content !== '' && ! isset($metadata[$name])) {
                $metadata[$name] = $content;
            }
        }
        $titleElement = $document->getElementsByTagName('title')->item(0);
        $title =
            $metadata['og:title'] ?? $metadata['twitter:title'] ?? $this->normalize($titleElement->textContent ?? '');
        $title = $title === '' ? null : mb_substr($title, 0, 255);
        $image =
            $metadata['og:image:secure_url']
            ?? $metadata['og:image']
            ?? $metadata['twitter:image']
            ?? $metadata['twitter:image:src']
            ?? null;
        if ($image !== null && $image !== '') {
            try {
                $image = (string) UriResolver::resolve(new Uri($effectiveUrl), new Uri($image));
            } catch (Throwable) {
                $image = null;
            }
        }

        return [$title, $image ?: null];
    }

    private function normalize(string $value): string
    {
        return trim((string) Str::of(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'))->replaceMatches(
            '/\s+/u',
            ' ',
        ));
    }
}
