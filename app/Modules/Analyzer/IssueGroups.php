<?php

namespace App\Modules\Analyzer;

use App\Models\Crawl;
use App\Models\SeoFinding;

/**
 * Findings of a crawl grouped by rule, with priority quadrant. Shared by the crawl page, project overview and PDF report.
 */
final class IssueGroups
{
    private const SEVERITY_RANK = ['critical' => 3, 'warning' => 2, 'notice' => 1];

    private const SAMPLE_URLS = 5;

    /**
     * quick_win: high impact, low effort. major: high impact, high effort. fill_in: low impact, low effort. later: the rest.
     */
    public static function quadrant(int $impact, int $effort): string
    {
        return match (true) {
            $impact >= 4 && $effort <= 2 => 'quick_win',
            $impact >= 4 => 'major',
            $effort <= 2 => 'fill_in',
            default => 'later',
        };
    }

    /**
     * @return array<int, array{rule_code: string, category: string, title: string, severity: string, impact: int, effort: int,
     *               quadrant: string, affected_pages_count: int, findings_count: int, finding_id: int, sample_urls: string[]}> worst first
     */
    public static function forCrawl(Crawl $crawl): array
    {
        $groups = $crawl->findings()->toBase()
            ->selectRaw('rule_code, category, MIN(title) as title, MAX(impact) as impact, MIN(effort) as effort, MIN(id) as finding_id')
            ->selectRaw('COUNT(DISTINCT crawled_page_id) as affected_pages_count, COUNT(*) as findings_count')
            ->selectRaw("MAX(CASE severity WHEN 'critical' THEN 3 WHEN 'warning' THEN 2 ELSE 1 END) as severity_rank")
            ->groupBy('rule_code', 'category')
            ->get();

        // shortcut: one sample query per rule; rule count is bounded by the rule catalog (~75), not by crawl size
        return $groups->map(fn ($group) => [
            'rule_code' => $group->rule_code,
            'category' => $group->category,
            'title' => $group->title,
            'severity' => array_search((int) $group->severity_rank, self::SEVERITY_RANK, true) ?: 'notice',
            'impact' => (int) $group->impact,
            'effort' => (int) $group->effort,
            'quadrant' => self::quadrant((int) $group->impact, (int) $group->effort),
            'affected_pages_count' => (int) $group->affected_pages_count,
            'findings_count' => (int) $group->findings_count,
            'finding_id' => (int) $group->finding_id,
            'sample_urls' => $crawl->pages()->toBase()
                ->whereIn('id', SeoFinding::query()->select('crawled_page_id')->where('crawl_id', $crawl->id)->where('rule_code', $group->rule_code))
                ->limit(self::SAMPLE_URLS)->pluck('url')->all(),
        ])->sortByDesc(fn ($g) => [self::SEVERITY_RANK[$g['severity']], $g['impact'], $g['affected_pages_count']])
            ->values()->all();
    }

    /**
     * What to do first: quick wins, then major work, each by impact and reach.
     */
    public static function topActions(array $groups, int $limit = 5): array
    {
        $order = ['quick_win' => 0, 'major' => 1, 'fill_in' => 2, 'later' => 3];
        usort($groups, fn ($a, $b) => [$order[$a['quadrant']], -$a['impact'], -$a['affected_pages_count']]
            <=> [$order[$b['quadrant']], -$b['impact'], -$b['affected_pages_count']]);

        return array_slice($groups, 0, $limit);
    }
}
