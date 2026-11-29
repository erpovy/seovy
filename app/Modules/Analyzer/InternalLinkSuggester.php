<?php

namespace App\Modules\Analyzer;

use App\Modules\Crawler\UrlNormalizer;

/**
 * Suggests pages that should link to a target page: they mention the target's title/H1 terms
 * in their own text but do not link to it yet. Each suggestion carries the matched phrase as evidence.
 */
final class InternalLinkSuggester
{
    private const MAX_SUGGESTIONS = 10;

    private const MIN_SINGLE_WORD_CHARS = 6;

    private const SNIPPET_RADIUS = 70;

    private const STOPWORDS = [
        've', 'ile', 'için', 'bir', 'bu', 'da', 'de', 'en', 'çok', 'gibi', 'nedir', 'nasıl', 'olan', 'veya', 'ya', 'mi', 'mı',
        'the', 'and', 'for', 'with', 'of', 'to', 'in', 'on', 'a', 'an', 'or', 'how', 'what', 'is', 'your', 'our',
    ];

    /**
     * @param  array{url: string, title: ?string, h1_tags: ?array}  $target
     * @param  iterable<array{url: string, title: ?string, text_excerpt: ?string, internal_anchors: ?array, status_code: ?int, inlinks_count: ?int}>  $pages
     * @return array<int, array{url: string, title: ?string, matched_phrase: string, snippet: string}>
     */
    public static function suggest(array $target, iterable $pages): array
    {
        $phrases = self::phrases($target);
        if (! $phrases) {
            return [];
        }
        $targetHash = UrlNormalizer::getHash($target['url']);

        $suggestions = [];
        foreach ($pages as $page) {
            $excerpt = (string) ($page['text_excerpt'] ?? '');
            if ($excerpt === '' || (int) ($page['status_code'] ?? 0) !== 200 || UrlNormalizer::getHash($page['url']) === $targetHash) {
                continue;
            }
            foreach ($page['internal_anchors'] ?? [] as $anchor) {
                if (UrlNormalizer::getHash($anchor['url']) === $targetHash) {
                    continue 2; // already links to the target
                }
            }
            foreach ($phrases as $phrase) {
                if (SeoRuleEngine::countPhrase($excerpt, $phrase) > 0) {
                    $suggestions[] = [
                        'url' => $page['url'],
                        'title' => $page['title'] ?? null,
                        'matched_phrase' => $phrase,
                        'snippet' => self::snippet($excerpt, $phrase),
                        'words' => substr_count($phrase, ' ') + 1,
                        'inlinks' => (int) ($page['inlinks_count'] ?? 0),
                    ];
                    break; // phrases are longest first, so this is the strongest match
                }
            }
        }

        // Longer matched phrases are more specific; among equals prefer pages with more authority (inlinks)
        usort($suggestions, fn ($a, $b) => [$b['words'], $b['inlinks']] <=> [$a['words'], $a['inlinks']]);

        return array_map(fn ($s) => array_diff_key($s, ['words' => 0, 'inlinks' => 0]), array_slice($suggestions, 0, self::MAX_SUGGESTIONS));
    }

    /**
     * Candidate phrases from the target's title (brand suffix stripped) and H1, longest first.
     */
    private static function phrases(array $target): array
    {
        $title = preg_split('/\s[|\-–—:]\s/u', (string) ($target['title'] ?? ''))[0];
        $sources = array_filter([$title, ...($target['h1_tags'] ?? [])]);

        $phrases = [];
        foreach ($sources as $source) {
            preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($source), $m);
            $words = $m[0];
            for ($n = min(4, count($words)); $n >= 1; $n--) {
                for ($i = 0; $i + $n <= count($words); $i++) {
                    $gram = array_slice($words, $i, $n);
                    $edgeIsStopword = in_array($gram[0], self::STOPWORDS, true) || in_array(end($gram), self::STOPWORDS, true);
                    if ($edgeIsStopword || ($n === 1 && mb_strlen($gram[0]) < self::MIN_SINGLE_WORD_CHARS)) {
                        continue;
                    }
                    $phrases[implode(' ', $gram)] = $n;
                }
            }
        }
        // Single words are only a fallback for one-word titles; next to real phrases they mostly add noise
        if (max($phrases ?: [0]) > 1) {
            $phrases = array_filter($phrases, fn (int $n) => $n > 1);
        }
        arsort($phrases);

        return array_keys($phrases);
    }

    private static function snippet(string $text, string $phrase): string
    {
        $pos = (int) mb_stripos($text, $phrase);
        $start = max(0, $pos - self::SNIPPET_RADIUS);
        $snippet = mb_substr($text, $start, mb_strlen($phrase) + 2 * self::SNIPPET_RADIUS);

        return ($start > 0 ? '…' : '').trim($snippet).($start + mb_strlen($snippet) < mb_strlen($text) ? '…' : '');
    }
}
