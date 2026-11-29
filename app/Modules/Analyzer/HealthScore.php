<?php

namespace App\Modules\Analyzer;

use App\Models\AiVisibilityAudit;
use App\Models\Crawl;

/**
 * Category-based site health score. Formula is documented in docs/architecture.md and shown in the crawl UI.
 *
 * Per category: each (page, rule) counts once at its severity weight; penalty = sum / (pages × 10);
 * score = 100 × (1 − min(1, penalty)). One critical issue on every page drives a category to 0,
 * one warning on every page to 60, one notice on every page to 90.
 * The 'ai' category is the AI visibility audit score (its findings are site-level, so the page formula does not fit).
 * Overall = weighted average of category scores; 'ai' takes part only when the crawl has an AI audit.
 */
final class HealthScore
{
    public const SEVERITY_WEIGHTS = ['critical' => 10, 'warning' => 4, 'notice' => 1];

    public const CATEGORY_WEIGHTS = [
        'crawlability' => 20,
        'indexability' => 20,
        'meta' => 15,
        'content' => 15,
        'links' => 10,
        'performance' => 10,
        'security' => 10,
        'ai' => 10,
    ];

    private const PAGE_PENALTY_CAP = 10;

    /**
     * @return array{score: float, categories: array<string, float>}
     */
    public static function forCrawl(Crawl $crawl): array
    {
        $aiScore = AiVisibilityAudit::where('crawl_id', $crawl->id)->latest('id')->value('score');

        return self::calculate(
            $crawl->pages_crawled,
            $crawl->findings()->where('category', '!=', 'ai')->toBase()->get(['category', 'severity', 'crawled_page_id', 'rule_code']),
            $aiScore === null ? null : (float) $aiScore
        );
    }

    /**
     * @param  iterable<array{category: string, severity: string, crawled_page_id: ?int, rule_code: string}|object>  $findings
     * @return array{score: float, categories: array<string, float>}
     */
    public static function calculate(int $totalPages, iterable $findings, ?float $aiScore = null): array
    {
        $weights = self::CATEGORY_WEIGHTS;
        unset($weights['ai']);

        // Same rule on the same page counts once (e.g. ten empty anchors on one page are one issue)
        $worst = [];
        foreach ($findings as $finding) {
            $finding = (array) $finding;
            $key = ($finding['crawled_page_id'] ?? 'site').'|'.$finding['rule_code'];
            $weight = self::SEVERITY_WEIGHTS[$finding['severity']] ?? 0;
            $worst[$key] = [$finding['category'], max($weight, $worst[$key][1] ?? 0)];
        }

        $penalties = array_fill_keys(array_keys($weights), 0);
        foreach ($worst as [$category, $weight]) {
            if (isset($penalties[$category])) {
                $penalties[$category] += $weight;
            }
        }

        $maxPenalty = max(1, $totalPages) * self::PAGE_PENALTY_CAP;
        $categories = array_map(fn (int $penalty) => round(100 * (1 - min(1, $penalty / $maxPenalty)), 1), $penalties);
        if ($aiScore !== null) {
            $categories['ai'] = round(max(0, min(100, $aiScore)), 1);
            $weights['ai'] = self::CATEGORY_WEIGHTS['ai'];
        }

        $weighted = 0;
        foreach ($categories as $category => $score) {
            $weighted += $score * $weights[$category];
        }

        return [
            'score' => round($weighted / array_sum($weights), 1),
            'categories' => $categories,
        ];
    }
}
