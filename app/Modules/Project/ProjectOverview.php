<?php

namespace App\Modules\Project;

use App\Models\AiVisibilityAudit;
use App\Models\Project;
use App\Modules\Analyzer\HealthScore;
use App\Modules\Analyzer\IssueGroups;

/**
 * "What should I do first?" data for the project overview: the two headline scores with change since the
 * previous crawl, per-category scores with trend, and the priority matrix of the latest crawl.
 */
final class ProjectOverview
{
    private const TREND_CRAWLS = 8;

    public static function build(Project $project): ?array
    {
        $crawls = $project->crawls()->where('status', 'completed')->whereNotNull('health_score')
            ->latest('id')->take(self::TREND_CRAWLS)->get(['id', 'health_score', 'summary', 'completed_at'])->reverse()->values();
        $latest = $crawls->last();
        if (! $latest) {
            return null;
        }
        $previous = $crawls->count() > 1 ? $crawls[$crawls->count() - 2] : null;

        $aiScores = AiVisibilityAudit::where('project_id', $project->id)->whereIn('crawl_id', $crawls->pluck('id'))
            ->orderBy('id')->get(['crawl_id', 'score'])->keyBy('crawl_id');
        $ai = $aiScores[$latest->id]->score ?? null;
        $aiPrevious = $previous ? ($aiScores[$previous->id]->score ?? null) : null;

        $criticalByCategory = $latest->findings()->where('severity', 'critical')
            ->selectRaw('category, count(*) as total')->groupBy('category')->pluck('total', 'category');

        $categories = [];
        foreach (array_keys(HealthScore::CATEGORY_WEIGHTS) as $category) {
            $score = $latest->summary['category_scores'][$category] ?? null;
            if ($score === null) {
                continue; // e.g. 'ai' on a crawl without an AI audit
            }
            $categories[] = [
                'key' => $category,
                'score' => (float) $score,
                'critical' => (int) ($criticalByCategory[$category] ?? 0),
                'trend' => $crawls->map(fn ($c) => $c->summary['category_scores'][$category] ?? null)->filter(fn ($v) => $v !== null)->values()->all(),
            ];
        }

        $groups = IssueGroups::forCrawl($latest);

        return [
            'crawl_id' => $latest->id,
            'seo' => ['score' => (float) $latest->health_score, 'delta' => $previous ? round($latest->health_score - $previous->health_score, 1) : null],
            'ai' => ['score' => $ai, 'delta' => $ai !== null && $aiPrevious !== null ? $ai - $aiPrevious : null],
            'categories' => $categories,
            'matrix' => collect($groups)->groupBy('quadrant')->map->values()->all(),
            'top_actions' => IssueGroups::topActions($groups),
        ];
    }
}
