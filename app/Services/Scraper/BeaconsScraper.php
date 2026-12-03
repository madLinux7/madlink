<?php

declare(strict_types=1);

namespace App\Services\Scraper;

use Illuminate\Support\Facades\Log;
use Symfony\Component\DomCrawler\Crawler;

class BeaconsScraper extends AbstractScraper
{
    #[\Override]
    protected function requiresHeadlessRendering(string $html): bool
    {
        $crawler = new Crawler($html);

        return $crawler->filter('#root')->count() > 0 && $crawler->filter('.Links')->count() === 0;
    }

    #[\Override]
    protected function parseHtml(string $html, string $url, bool $scrapeThumbnails): array
    {
        $crawler = new Crawler($html);

        $pictureUrl = null;
        $imgNode = $crawler->filter('img[alt="profile"]');
        if ($imgNode->count() === 0) {
            $imgNode = $crawler->filter('img[data-testid="ProfileImage"]');
        }
        if ($imgNode->count() > 0) {
            $pictureUrl = $imgNode->attr('src');
            $pictureUrl = $pictureUrl ? trim($pictureUrl) : null;
        }

        $name = null;
        $nameNode = $crawler->filter('div[aria-label="profile username container"]');
        if ($nameNode->count() === 0) {
            $nameNode = $crawler->filter('h1');
        }
        if ($nameNode->count() > 0) {
            $name = trim($nameNode->first()->text(' '));
        }

        $description = null;
        $headerBlock = $crawler->filter('[aria-label*="header block"]');
        if ($headerBlock->count() > 0) {
            $headerText = $headerBlock->first()->text(' ');

            if ($name !== null && $name !== '') {
                $pos = strpos($headerText, $name);
                if ($pos !== false) {
                    $headerText = substr_replace($headerText, '', $pos, strlen($name));
                }
            }

            $socialContainer = $headerBlock->filter('.flex.flex-wrap');
            if ($socialContainer->count() > 0) {
                $socialText = trim($socialContainer->first()->text(' '));
                if ($socialText !== '') {
                    $pos = strpos($headerText, $socialText);
                    if ($pos !== false) {
                        $headerText = substr_replace($headerText, '', $pos, strlen($socialText));
                    }
                }
            }

            $headerText = trim($headerText);
            if ($headerText !== '') {
                $description = $headerText;
            }
        }

        if (empty($description)) {
            $descNode = $crawler->filter('meta[property="og:description"]');
            if ($descNode->count() > 0) {
                $metaDesc = trim($descNode->attr('content') ?? '');
                if ($metaDesc !== '' && ! str_contains($metaDesc, 'Featured links:')) {
                    $description = $metaDesc;
                }
            }
        }

        $socialLinks = [];
        $headerContainer = $crawler->filter('div.flex.flex-wrap');
        if ($headerContainer->count() > 0) {
            $headerContainer
                ->first()
                ->filter('a')
                ->each(function (Crawler $anchor) use (&$socialLinks) {
                    $href = $anchor->attr('href');
                    if ($href && (str_starts_with($href, 'https://') || str_starts_with($href, 'mailto:'))) {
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
                });
        }

        $seoTitle = null;
        $titleNode = $crawler->filter('title');
        if ($titleNode->count() > 0) {
            $seoTitle = trim($titleNode->first()->text(''));
            $seoTitle = trim(str_ireplace('| Beacons', '', $seoTitle));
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

        $linksContainer = $crawler->filter('.Links');
        if ($linksContainer->count() === 0) {
            Log::warning('Beacons scraper: .Links container not found', ['url' => $url]);

            return ['profile' => $profile, 'links' => []];
        }

        $linkElements = $linksContainer->filter('a');
        if ($linkElements->count() === 0) {
            Log::warning('Beacons scraper: zero links found inside container, DOM structure might have changed', [
                'url' => $url,
            ]);

            return ['profile' => $profile, 'links' => []];
        }

        $results = [];

        $linkElements->each(function (Crawler $anchor) use (&$results, $scrapeThumbnails) {
            $href = $anchor->attr('href');
            if (empty($href)) {
                return;
            }

            // Remove <style> and <script> tags to avoid extracting CSS/JS code as title text
            $anchor
                ->filter('style, script')
                ->each(function (Crawler $node) {
                    foreach ($node as $domElement) {
                        $domElement->parentNode->removeChild($domElement);
                    }
                });

            // After cleanup, the remaining text should be the actual button label
            $title = trim($anchor->text(''));

            $thumbnailUrl = null;
            if ($scrapeThumbnails) {
                $imgNode = $anchor->filter('img');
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
