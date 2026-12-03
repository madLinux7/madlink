<?php

declare(strict_types=1);

namespace App\Services\Scraper;

use Illuminate\Support\Facades\Log;
use Symfony\Component\DomCrawler\Crawler;

class LinktreeScraper extends AbstractScraper
{
    #[\Override]
    protected function parseHtml(string $html, string $url, bool $scrapeThumbnails): array
    {
        $crawler = new Crawler($html);

        $pictureUrl = null;
        $imgNode = $crawler->filter('img[data-testid="ProfileImage"]');
        if ($imgNode->count() > 0) {
            $pictureUrl = $imgNode->attr('src');
            $pictureUrl = $pictureUrl ? trim($pictureUrl) : null;
        }

        $name = null;
        $nameNode = $crawler->filter('#profile-title h1');
        if ($nameNode->count() === 0) {
            $nameNode = $crawler->filter('h1');
        }
        if ($nameNode->count() > 0) {
            $name = trim($nameNode->first()->text(''));
        }

        $description = null;
        $descNode = $crawler->filter('#profile-description h2');
        if ($descNode->count() === 0) {
            $descNode = $crawler->filter('h2');
        }
        if ($descNode->count() > 0) {
            $description = trim($descNode->first()->text(''));
        }

        $socialLinks = [];
        $scriptNodes = $crawler->filter('script[type="application/ld+json"]');
        $scriptNodes->each(function (Crawler $node) use (&$socialLinks) {
            $json = json_decode($node->text(''), true);
            if (is_array($json) && isset($json['mainEntity']['sameAs']) && is_array($json['mainEntity']['sameAs'])) {
                foreach ($json['mainEntity']['sameAs'] as $href) {
                    if (
                        ! (
                            is_string($href)
                            && (
                                str_starts_with($href, 'https://')
                                || str_starts_with($href, 'mailto:')
                            )
                        )
                    ) {
                        continue;
                    }

                    $platform = $this->detectSocialPlatform($href);
                    $exists = false;
                    foreach ($socialLinks as $link) {
                        if ($link['url'] !== $href) {
                            continue;
                        }

                        $exists = true;
                        break;
                    }
                    if (! $exists) {
                        $socialLinks[] = ['platform' => $platform, 'url' => $href];
                    }
                }
            }
        });

        $seoTitle = null;
        $titleNode = $crawler->filter('title');
        if ($titleNode->count() > 0) {
            $seoTitle = trim($titleNode->first()->text(''));
            $seoTitle = trim(str_ireplace('| Linktree', '', $seoTitle));
        }

        $seoDescription = null;
        $metaDescNode = $crawler->filter('meta[name="description"]');
        if ($metaDescNode->count() === 0) {
            $metaDescNode = $crawler->filter('meta[property="og:description"]');
        }
        if ($metaDescNode->count() > 0) {
            $seoDescription = trim($metaDescNode->attr('content') ?? '');
        }

        $profile = [
            'name' => $name ?: null,
            'description' => $description ?: null,
            'picture_url' => $pictureUrl ?: null,
            'seo_title' => $seoTitle ?: null,
            'seo_description' => $seoDescription ?: null,
            'social_links' => $socialLinks,
        ];

        $linksContainer = $crawler->filter('#links-container');
        if ($linksContainer->count() === 0) {
            Log::warning('Linktree scraper: #links-container not found', ['url' => $url]);

            return ['profile' => $profile, 'links' => []];
        }

        $linkElements = $linksContainer->filter('[data-testid="Link"]');
        if ($linkElements->count() === 0) {
            Log::warning('Linktree scraper: zero links found inside container, DOM structure might have changed', [
                'url' => $url,
            ]);

            return ['profile' => $profile, 'links' => []];
        }

        $results = [];

        $linkElements->each(function (Crawler $node) use (&$results, $scrapeThumbnails) {
            $anchor = $node->filter('a[data-testid="LinkClickTriggerLink"]');

            if ($anchor->count() === 0) {
                return;
            }

            $href = $anchor->attr('href');
            if (empty($href)) {
                return;
            }

            $titleNode = $anchor->filter('[data-link-label="true"]');
            if ($titleNode->count() === 0) {
                $titleNode = $anchor->filter('.line-clamp-2');
            }
            $title = $titleNode->count() > 0 ? $titleNode->text('') : '';

            $thumbnailUrl = null;
            if ($scrapeThumbnails) {
                $imgNode = $node->filter('img');
                $thumbnailUrl = $imgNode->count() > 0 ? $imgNode->attr('src') : null;
                $thumbnailUrl = $thumbnailUrl ? trim($thumbnailUrl) : null;
            }

            $results[] = [
                'title' => trim($title),
                'url' => trim($href),
                'thumbnail_url' => $thumbnailUrl,
            ];
        });

        return ['profile' => $profile, 'links' => $results];
    }
}
