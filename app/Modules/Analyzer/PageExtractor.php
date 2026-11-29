<?php

namespace App\Modules\Analyzer;

use App\Modules\Crawler\UrlNormalizer;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Pulls the raw page facts later phases analyze (headings, social tags, hreflang, images, anchors, JSON-LD, text).
 * Every list is capped so one huge page cannot bloat the crawled_pages row.
 */
final class PageExtractor
{
    private const MAX_HEADINGS_PER_LEVEL = 30;

    private const MAX_IMAGES = 50;

    private const MAX_ANCHORS = 100;

    private const MAX_TEXT_CHARS = 2000;

    private const MAX_STRING_CHARS = 300;

    private const MAX_JSONLD_BYTES = 50000;

    /**
     * @return array{headings: array, og_tags: array, twitter_tags: array, hreflang: array, meta_viewport: ?string,
     *               images: array, text_excerpt: string, internal_anchors: array, jsonld: array}
     */
    public static function extract(Crawler $dom, string $pageUrl, string $projectDomain): array
    {
        return [
            'headings' => self::headings($dom),
            'og_tags' => self::metaTags($dom, 'property', 'og:'),
            'twitter_tags' => self::metaTags($dom, 'name', 'twitter:'),
            'hreflang' => self::hreflang($dom),
            'meta_viewport' => self::attr($dom->filter('meta[name="viewport"]'), 'content'),
            'images' => self::images($dom),
            'text_excerpt' => self::textExcerpt($dom),
            'internal_anchors' => self::internalAnchors($dom, $pageUrl, $projectDomain),
            'jsonld' => self::jsonld($dom),
        ];
    }

    private static function headings(Crawler $dom): array
    {
        $headings = [];
        foreach (['h2', 'h3', 'h4', 'h5', 'h6'] as $level) {
            $headings[$level] = $dom->filter($level)->slice(0, self::MAX_HEADINGS_PER_LEVEL)
                ->each(fn (Crawler $node) => self::clip($node->text('')));
        }

        return $headings;
    }

    private static function metaTags(Crawler $dom, string $keyAttr, string $prefix): array
    {
        $tags = [];
        // CSS attribute prefix selectors are case-sensitive, so match the prefix in PHP ("OG:Image" is common)
        $dom->filter("meta[{$keyAttr}]")->each(function (Crawler $node) use (&$tags, $keyAttr, $prefix) {
            $key = strtolower(trim((string) $node->attr($keyAttr)));
            if (str_starts_with($key, $prefix) && ! isset($tags[$key])) {
                $tags[$key] = self::clip((string) $node->attr('content'));
            }
        });

        return $tags;
    }

    private static function hreflang(Crawler $dom): array
    {
        return $dom->filter('link[rel="alternate"][hreflang]')->each(fn (Crawler $node) => [
            'lang' => strtolower(trim((string) $node->attr('hreflang'))),
            'href' => self::clip((string) $node->attr('href')),
        ]);
    }

    private static function images(Crawler $dom): array
    {
        return $dom->filter('img')->slice(0, self::MAX_IMAGES)->each(fn (Crawler $node) => [
            'src' => self::clip((string) ($node->attr('src') ?? $node->attr('data-src'))),
            'alt' => $node->attr('alt') === null ? null : self::clip($node->attr('alt')),
            'width' => $node->attr('width'),
            'height' => $node->attr('height'),
        ]);
    }

    private static function textExcerpt(Crawler $dom): string
    {
        // Prefer the main content region so nav/footer boilerplate does not crowd out the excerpt
        $main = $dom->filter('main, article, [role="main"]');
        $source = $main->count() > 0 ? $main->first() : $dom->filter('body');
        $html = $source->count() > 0 ? $source->html('') : '';

        return mb_substr(SeoRuleEngine::extractText($html), 0, self::MAX_TEXT_CHARS);
    }

    private static function internalAnchors(Crawler $dom, string $pageUrl, string $projectDomain): array
    {
        $anchors = [];
        foreach ($dom->filter('a[href]') as $element) {
            if (count($anchors) >= self::MAX_ANCHORS) {
                break;
            }
            $node = new Crawler($element, $pageUrl);
            $resolved = UrlNormalizer::resolveRelativeUrl($pageUrl, (string) $node->attr('href'));
            if (empty($resolved) || ! UrlNormalizer::isInternal($resolved, $projectDomain)) {
                continue;
            }
            $img = $node->filter('img');
            $anchors[] = [
                'url' => $resolved,
                'anchor' => self::clip($node->text('') ?: ($img->count() > 0 ? (string) $img->attr('alt') : '')),
                'rel' => strtolower(trim((string) $node->attr('rel'))) ?: null,
            ];
        }

        return $anchors;
    }

    private static function jsonld(Crawler $dom): array
    {
        $blocks = [];
        $bytes = 0;
        foreach ($dom->filter('script[type="application/ld+json"]') as $element) {
            $json = trim($element->textContent);
            $decoded = json_decode($json, true);
            // Invalid JSON is reported by SeoRuleEngine; oversized blocks are skipped to keep the row small
            if (! is_array($decoded) || $bytes + strlen($json) > self::MAX_JSONLD_BYTES) {
                continue;
            }
            $bytes += strlen($json);
            $blocks[] = $decoded;
        }

        return $blocks;
    }

    private static function attr(Crawler $nodes, string $name): ?string
    {
        if ($nodes->count() === 0) {
            return null;
        }
        $value = trim((string) $nodes->first()->attr($name));

        return $value === '' ? null : self::clip($value);
    }

    private static function clip(string $value): string
    {
        return mb_substr(trim(preg_replace('/\s+/u', ' ', $value) ?? $value), 0, self::MAX_STRING_CHARS);
    }
}
