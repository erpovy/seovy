<?php

namespace App\Modules\Analyzer;

use App\Modules\Crawler\UrlNormalizer;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Per-page signals that decide whether AI answer engines can quote a page: Q&A structure,
 * a direct answer up front, lists/tables, author and dates, sources, statistics, raw-HTML readability.
 * Deterministic: dates are stored raw, their age is computed at audit time.
 */
final class AiSignals
{
    private const DIRECT_ANSWER_WORDS = 60;

    private const MIN_PARAGRAPH_WORDS = 8;

    private const QUESTION_START = '/^(ne|neden|nasıl|nedir|kim|kimdir|hangi|kaç|nerede|niçin|what|why|how|who|when|where|which|can|is|are|does|do|should)\b/iu';

    private const STOPWORDS = ['için', 'ile', 'olan', 'nedir', 'nasıl', 'hakkında', 'with', 'from', 'that', 'this', 'your', 'what', 'about'];

    /**
     * @return array{question_headings: int, has_list: bool, has_table: bool, direct_answer: bool, author: ?string,
     *               date_published: ?string, date_modified: ?string, last_modified_header: ?string,
     *               external_domains: int, has_statistics: bool, text_ratio: float}
     */
    public static function extract(Crawler $dom, array $page, string $text, string $html, string $lastModifiedHeader, string $pageUrl, string $projectDomain): array
    {
        [$published, $modified] = self::dates($dom, $page['jsonld'] ?? []);

        return [
            'question_headings' => self::questionHeadings($page['headings'] ?? []),
            'has_list' => $dom->filterXPath('//li[not(ancestor::nav) and not(ancestor::header) and not(ancestor::footer)]')->count() >= 3,
            'has_table' => $dom->filterXPath('//table[not(ancestor::nav)]//tr')->count() >= 2,
            'direct_answer' => self::directAnswer($dom, $page),
            'author' => self::author($dom, $page['jsonld'] ?? []),
            'date_published' => $published,
            'date_modified' => $modified,
            'last_modified_header' => trim($lastModifiedHeader) ?: null,
            'external_domains' => self::externalDomains($dom, $pageUrl, $projectDomain),
            // Turkish writes the percent sign first ("%30"), English after ("30%")
            'has_statistics' => preg_match_all('/%\s?\d+|\d+([.,]\d+)?\s?(%|yüzde|percent|bin\b|milyon|milyar|million|billion)/iu', $text) >= 2,
            'text_ratio' => round(strlen($text) / max(1, strlen($html)), 3),
        ];
    }

    private static function questionHeadings(array $headings): int
    {
        $count = 0;
        foreach (array_merge($headings['h2'] ?? [], $headings['h3'] ?? []) as $heading) {
            if (str_ends_with(trim($heading), '?') || preg_match(self::QUESTION_START, trim($heading))) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * The first real paragraph names what the page is about within its first 60 words.
     */
    private static function directAnswer(Crawler $dom, array $page): bool
    {
        $topic = $page['h1_tags'][0] ?? $page['title'] ?? '';
        preg_match_all('/[\p{L}\p{N}]{4,}/u', mb_strtolower((string) $topic), $m);
        $terms = array_diff($m[0], self::STOPWORDS);
        if (! $terms) {
            return false;
        }
        $scope = $dom->filter('main, article')->count() > 0 ? 'main p, article p' : 'body p';
        foreach ($dom->filter($scope) as $paragraph) {
            $words = preg_split('/\s+/u', trim($paragraph->textContent), -1, PREG_SPLIT_NO_EMPTY);
            if (count($words) < self::MIN_PARAGRAPH_WORDS) {
                continue;
            }
            $opening = mb_strtolower(implode(' ', array_slice($words, 0, self::DIRECT_ANSWER_WORDS)));
            foreach ($terms as $term) {
                if (str_contains($opening, $term)) {
                    return true;
                }
            }

            return false;
        }

        return false;
    }

    private static function author(Crawler $dom, array $jsonld): ?string
    {
        $meta = $dom->filter('meta[name="author"]');
        if ($meta->count() > 0 && trim((string) $meta->attr('content')) !== '') {
            return mb_substr(trim((string) $meta->attr('content')), 0, 120);
        }
        foreach (self::entities($jsonld) as $entity) {
            $author = $entity['author'] ?? null;
            $author = is_array($author) && array_is_list($author) ? ($author[0] ?? null) : $author;
            $name = is_array($author) ? ($author['name'] ?? null) : $author;
            if (is_string($name) && trim($name) !== '') {
                return mb_substr(trim($name), 0, 120);
            }
        }
        $rel = $dom->filter('a[rel~="author"]');

        return $rel->count() > 0 ? (mb_substr(trim($rel->text('')), 0, 120) ?: null) : null;
    }

    /**
     * @return array{0: ?string, 1: ?string} [published, modified]
     */
    private static function dates(Crawler $dom, array $jsonld): array
    {
        $published = null;
        $modified = null;
        foreach (self::entities($jsonld) as $entity) {
            $published ??= is_string($entity['datePublished'] ?? null) ? $entity['datePublished'] : null;
            $modified ??= is_string($entity['dateModified'] ?? null) ? $entity['dateModified'] : null;
        }
        $meta = fn (string $property) => ($node = $dom->filter("meta[property=\"{$property}\"]"))->count() > 0 ? ($node->attr('content') ?: null) : null;
        $published ??= $meta('article:published_time');
        $modified ??= $meta('article:modified_time');
        $time = $dom->filter('time[datetime]');
        $published ??= $time->count() > 0 ? ($time->attr('datetime') ?: null) : null;

        return [$published ? mb_substr($published, 0, 40) : null, $modified ? mb_substr($modified, 0, 40) : null];
    }

    private static function externalDomains(Crawler $dom, string $pageUrl, string $projectDomain): int
    {
        $hosts = [];
        // Header/footer/nav links are site chrome (social icons), not sources the content cites
        foreach ($dom->filterXPath('//a[@href][not(ancestor::nav) and not(ancestor::header) and not(ancestor::footer)]') as $link) {
            $resolved = UrlNormalizer::resolveRelativeUrl($pageUrl, (string) $link->getAttribute('href'));
            if ($resolved && ! UrlNormalizer::isInternal($resolved, $projectDomain)) {
                $hosts[strtolower((string) parse_url($resolved, PHP_URL_HOST))] = true;
            }
        }
        unset($hosts['']);

        return count($hosts);
    }

    /**
     * Top-level JSON-LD nodes and @graph members.
     */
    public static function entities(array $jsonld): array
    {
        $entities = [];
        foreach ($jsonld as $block) {
            foreach (array_is_list($block) ? $block : [$block] as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $entities[] = $item;
                foreach (is_array($item['@graph'] ?? null) ? $item['@graph'] : [] as $member) {
                    if (is_array($member)) {
                        $entities[] = $member;
                    }
                }
            }
        }

        return $entities;
    }
}
