<?php

namespace App\Modules\AiSeo;

use App\Http\Controllers\Controller;
use App\Jobs\RunAiVisibilityAuditJob;
use App\Models\AiVisibilityAudit;
use App\Models\Project;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class AiSeoController extends Controller
{
    private const LLMS_TXT_PAGES = 20;

    /**
     * Reads the stored audit only; all network checks run in AiVisibilityAuditor (after a crawl or on "re-audit").
     */
    public function show(Project $project)
    {
        Gate::authorize('view', $project);

        $audit = AiVisibilityAudit::where('project_id', $project->id)->latest('id')->first();
        $latestCrawl = $project->crawls()->where('status', 'completed')->latest('id')->first(['id', 'completed_at']);
        $robotsTxt = (string) ($audit?->bots['robots_txt'] ?? '');
        $aiRobotsBlock = $this->aiRobotsBlock($project, $robotsTxt);

        return Inertia::render('AiSeo/Show', [
            'project' => $project,
            'audit' => $audit?->only(['id', 'crawl_id', 'score', 'breakdown', 'bots', 'llms_txt', 'schema', 'content', 'created_at']),
            'latestCrawlId' => $latestCrawl?->id,
            'generatedLlmsTxt' => $audit ? $this->generateLlmsTxt($project, $audit->crawl_id) : '',
            'robotsFound' => trim($robotsTxt) !== '',
            'aiRobotsBlock' => $aiRobotsBlock,
            'mergedRobotsTxt' => trim($robotsTxt) !== '' ? trim($robotsTxt)."\n\n".$aiRobotsBlock : "User-agent: *\nAllow: /\n\n".$aiRobotsBlock,
        ]);
    }

    public function audit(Project $project)
    {
        Gate::authorize('crawl', $project);

        $crawl = $project->crawls()->where('status', 'completed')->latest('id')->first();
        if (! $crawl) {
            return back()->withErrors(['error' => 'AI denetimi için önce tamamlanmış bir tarama gerekli.']);
        }

        RunAiVisibilityAuditJob::dispatch($crawl);

        return back()->with('success', config('queue.default') === 'sync' ? 'AI görünürlük denetimi tamamlandı.' : 'AI görünürlük denetimi kuyruğa alındı.');
    }

    /**
     * llms.txt from real pages: the most linked-to indexable pages of the audited crawl, with their titles and descriptions.
     */
    protected function generateLlmsTxt(Project $project, ?int $crawlId): string
    {
        $pages = $crawlId === null ? [] : $project->crawls()->find($crawlId)?->pages()
            ->where('status_code', 200)->where('is_indexable', true)->whereNotNull('title')->where('title', '!=', '')
            ->orderByDesc('inlinks_count')->orderBy('depth')
            ->limit(self::LLMS_TXT_PAGES)->get(['url', 'title', 'meta_description'])->toArray() ?? [];
        $home = collect($pages)->firstWhere('url', $project->start_url);
        $summary = $home['meta_description'] ?? "{$project->name} ({$project->domain}) resmi web sitesi.";

        return LlmsTxt::generate($project->name, $summary, $pages);
    }

    /**
     * Opens access for AI search bots; training bots are listed commented-out because blocking them is a business choice.
     */
    protected function aiRobotsBlock(Project $project, string $robotsTxt): string
    {
        $lines = ['# Seovy: AI arama/alıntı botları (görünürlük için gerekli)'];
        foreach (config('ai_bots.search') as $agent => $bot) {
            $lines[] = "User-agent: {$agent}";
        }
        $lines[] = 'Allow: /';
        $lines[] = '';
        $lines[] = '# AI model eğitimi botları: engellemek isterseniz aşağıdaki satırların başındaki # işaretini kaldırın';
        foreach (config('ai_bots.training') as $agent => $bot) {
            $lines[] = "# User-agent: {$agent}";
        }
        $lines[] = '# Disallow: /';

        if (! preg_match('/^\s*sitemap:/im', $robotsTxt)) {
            $scheme = parse_url($project->start_url, PHP_URL_SCHEME) ?: 'https';
            $lines[] = '';
            $lines[] = "Sitemap: {$scheme}://{$project->domain}/sitemap.xml";
        }

        return implode("\n", $lines)."\n";
    }
}
