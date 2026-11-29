<?php

namespace App\Modules\AiSeo;

use App\Models\CrawledPage;

/**
 * Ranks crawled pages by how many quotability signals they carry, to show the most and least citable pages.
 */
final class PageQuotability
{
    public const SIGNALS = ['qa', 'direct_answer', 'list_table', 'statistics', 'author', 'date', 'sources'];

    private const LIST_SIZE = 10;

    public static function signals(array $s): array
    {
        return [
            'qa' => ($s['question_headings'] ?? 0) > 0,
            'direct_answer' => (bool) ($s['direct_answer'] ?? false),
            'list_table' => ($s['has_list'] ?? false) || ($s['has_table'] ?? false),
            'statistics' => (bool) ($s['has_statistics'] ?? false),
            'author' => ! empty($s['author']),
            'date' => ! empty($s['date_published']) || ! empty($s['date_modified']),
            'sources' => ($s['external_domains'] ?? 0) > 0,
        ];
    }

    /**
     * @return array{best: array, weakest: array}
     */
    public static function rank(?int $crawlId): array
    {
        if ($crawlId === null) {
            return ['best' => [], 'weakest' => []];
        }
        $rows = [];
        $pages = CrawledPage::where('crawl_id', $crawlId)->where('status_code', 200)->whereNotNull('ai_signals')
            ->select(['id', 'url', 'title', 'ai_signals'])->lazy(200);
        foreach ($pages as $page) {
            $signals = self::signals($page->ai_signals);
            $rows[] = [
                'url' => $page->url,
                'title' => $page->title,
                'score' => count(array_filter($signals)),
                'max' => count(self::SIGNALS),
                'missing' => array_keys(array_filter($signals, fn ($has) => ! $has)),
            ];
        }
        usort($rows, fn ($a, $b) => $b['score'] <=> $a['score'] ?: strcmp($a['url'], $b['url']));

        // Small sites would show the same page in both lists, so "best" needs signals and "weakest" needs gaps
        $best = array_values(array_filter($rows, fn ($r) => $r['score'] > 0));
        $weakest = array_reverse(array_values(array_filter($rows, fn ($r) => $r['score'] < $r['max'])));

        return [
            'best' => array_slice($best, 0, self::LIST_SIZE),
            'weakest' => array_slice($weakest, 0, self::LIST_SIZE),
        ];
    }
}
