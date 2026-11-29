<?php

namespace App\Modules\AiSeo;

use App\Models\AiVisibilityAudit;
use App\Models\Crawl;
use App\Models\CrawledPage;
use App\Models\SeoFinding;
use App\Modules\Analyzer\HealthScore;
use App\Modules\Crawler\RobotsParser;
use App\Modules\Crawler\SafeHttpClient;
use App\Modules\Crawler\SafeHttpResponse;
use App\Modules\Crawler\UrlNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Builds an AI visibility audit for a completed crawl: live checks (robots.txt per AI bot, llms.txt, sitemap)
 * plus crawl data (page AI signals, entity schema). Stores the result in ai_visibility_audits and syncs
 * 'ai' findings on the crawl so tasks, reports and crawl comparison pick them up.
 */
class AiVisibilityAuditor
{
    private const FETCH_TIMEOUT = 6;

    private const FETCH_MAX_BYTES = 1048576;

    private const MAX_LLMS_LINK_CHECKS = 10;

    private const MAX_STORED_ROBOTS_BYTES = 20000;

    private const CONTENT_PAGE_WORDS = 300;

    private const FRESH_DAYS = 365;

    private const SHALLOW_DEPTH = 3;

    private const FAQ_TYPES = ['FAQPage', 'QAPage'];

    protected SafeHttpClient $client;

    public function __construct(?SafeHttpClient $client = null)
    {
        $this->client = $client ?? new SafeHttpClient(self::FETCH_TIMEOUT, self::FETCH_MAX_BYTES, 'SeovyAiAudit/1.0');
    }

    public function audit(Crawl $crawl): AiVisibilityAudit
    {
        $project = $crawl->project;
        $scheme = parse_url($project->start_url, PHP_URL_SCHEME) ?: 'https';
        $baseUrl = "{$scheme}://{$project->domain}";

        $robots = $this->robots($baseUrl);
        $llms = $this->llms($baseUrl);
        $pageFacts = $this->pageFacts($crawl, UrlNormalizer::normalize($project->start_url));
        $sitemap = $robots['sitemaps'] !== [] || $this->fetch("{$baseUrl}/sitemap.xml")?->statusCode === 200;

        $search = $robots['groups']['search'];
        $facts = $pageFacts + [
            'robots' => $robots['status'],
            'search_bots_total' => count($search),
            'search_bots_allowed' => count(array_filter($search, fn ($bot) => $bot['status'] === 'allowed')),
            'blocked_search_bots' => array_keys(array_filter($search, fn ($bot) => in_array($bot['status'], ['blocked', 'blocked_by_wildcard'], true))),
            'https' => $scheme === 'https',
            'sitemap' => $sitemap,
            'llms' => $llms,
        ];
        $result = AiScore::calculate($facts);

        return DB::transaction(function () use ($crawl, $project, $robots, $llms, $facts, $result) {
            $audit = AiVisibilityAudit::create([
                'project_id' => $project->id,
                'workspace_id' => $project->workspace_id,
                'crawl_id' => $crawl->id,
                'score' => $result['score'],
                'breakdown' => $result['components'],
                'bots' => ['status' => $robots['status'], 'groups' => $robots['groups'], 'robots_txt' => $robots['content']],
                'llms_txt' => $llms,
                'schema' => $facts['entity'],
                'content' => array_diff_key($facts, array_flip(['entity', 'llms'])),
            ]);
            $this->syncFindings($crawl, AiScore::findings($result['checks']));
            $this->refreshHealthScore($crawl);

            return $audit;
        });
    }

    /**
     * robots.txt status per AI bot. 4xx = no robots.txt = all allowed; 5xx or unreachable = unknown (RFC 9309).
     */
    protected function robots(string $baseUrl): array
    {
        $response = $this->fetch("{$baseUrl}/robots.txt");
        $status = $response && $response->statusCode < 500 ? 'ok' : 'unknown';
        $content = $response && $response->statusCode === 200 ? $response->body : '';
        $parser = new RobotsParser($content);

        $groups = [];
        foreach (config('ai_bots') as $group => $bots) {
            foreach ($bots as $agent => $bot) {
                $groups[$group][$agent] = $bot + ['status' => $status === 'unknown' ? 'unknown' : match (true) {
                    $parser->isAllowed("{$baseUrl}/", $agent) => 'allowed',
                    $parser->hasGroup($agent) => 'blocked',
                    default => 'blocked_by_wildcard',
                }];
            }
        }

        return [
            'status' => $status,
            'groups' => $groups,
            'content' => substr($content, 0, self::MAX_STORED_ROBOTS_BYTES),
            'sitemaps' => $parser->getSitemaps(),
        ];
    }

    protected function llms(string $baseUrl): array
    {
        $response = $this->fetch("{$baseUrl}/llms.txt");
        $found = $response && $response->statusCode === 200 && trim($response->body) !== '';
        $validation = $found ? LlmsTxt::validate($response->body) : ['size_bytes' => 0, 'links' => [], 'issues' => []];

        $broken = [];
        foreach (array_slice($validation['links'], 0, self::MAX_LLMS_LINK_CHECKS) as $link) {
            if ($this->fetch($link)?->statusCode !== 200) {
                $broken[] = $link;
            }
        }

        return $validation + [
            'found' => $found,
            'full_found' => $this->fetch("{$baseUrl}/llms-full.txt")?->statusCode === 200,
            'broken_links' => $broken,
            'excerpt' => $found ? mb_substr($response->body, 0, 1000) : '',
        ];
    }

    /**
     * Aggregates per-page signals of the crawl's HTML pages into counts AiScore turns into ratios.
     */
    protected function pageFacts(Crawl $crawl, string $startUrl): array
    {
        $f = array_fill_keys(['pages', 'pages_with_jsonld', 'pages_good_headings', 'pages_question', 'pages_direct_answer', 'pages_list_table',
            'pages_statistics', 'content_pages', 'content_pages_author', 'content_pages_dated', 'dated_pages', 'fresh_pages',
            'pages_with_sources', 'indexable_pages', 'shallow_pages'], 0);
        $f['has_faq_schema'] = false;
        $startHash = UrlNormalizer::getHash($startUrl);
        $startPage = null;
        $entityPages = [];
        $freshSince = now()->subDays(self::FRESH_DAYS)->getTimestamp();

        $pages = CrawledPage::where('crawl_id', $crawl->id)->where('status_code', 200)->whereNotNull('ai_signals')
            ->select(['id', 'url', 'url_hash', 'depth', 'is_indexable', 'word_count', 'h1_count', 'headings', 'jsonld', 'schema_types', 'ai_signals'])
            ->lazy(200);
        foreach ($pages as $page) {
            $s = $page->ai_signals;
            $f['pages']++;
            $f['pages_with_jsonld'] += $page->jsonld ? 1 : 0;
            $f['pages_good_headings'] += $page->h1_count === 1 && ! empty($page->headings['h2'] ?? []) ? 1 : 0;
            $f['pages_question'] += $s['question_headings'] > 0 ? 1 : 0;
            $f['pages_direct_answer'] += $s['direct_answer'] ? 1 : 0;
            $f['pages_list_table'] += $s['has_list'] || $s['has_table'] ? 1 : 0;
            $f['pages_statistics'] += $s['has_statistics'] ? 1 : 0;
            $f['indexable_pages'] += $page->is_indexable ? 1 : 0;
            $f['shallow_pages'] += $page->depth <= self::SHALLOW_DEPTH ? 1 : 0;
            $f['has_faq_schema'] = $f['has_faq_schema'] || array_intersect($page->schema_types ?? [], self::FAQ_TYPES);

            $date = $s['date_modified'] ?? $s['last_modified_header'] ?? $s['date_published'];
            $timestamp = $date ? strtotime($date) : false;
            if ($timestamp) {
                $f['dated_pages']++;
                $f['fresh_pages'] += $timestamp >= $freshSince ? 1 : 0;
            }
            if ($page->word_count >= self::CONTENT_PAGE_WORDS) {
                $f['content_pages']++;
                $f['content_pages_author'] += $s['author'] ? 1 : 0;
                $f['content_pages_dated'] += $s['date_published'] || $s['date_modified'] ? 1 : 0;
                $f['pages_with_sources'] += $s['external_domains'] > 0 ? 1 : 0;
            }
            if ($page->url_hash === $startHash) {
                $startPage = $page;
            }
            $entityPages[] = ['url' => $page->url, 'jsonld' => $page->jsonld];
        }
        $f['has_faq_schema'] = (bool) $f['has_faq_schema'];

        $jsDependent = SeoFinding::where('crawl_id', $crawl->id)->where('rule_code', 'JS_RENDER_DEPENDENT')->pluck('crawled_page_id')->all();
        $f['js_dependent'] = count($jsDependent);
        $f['pages_schema_invalid'] = SeoFinding::where('crawl_id', $crawl->id)->where('rule_code', 'SCHEMA_REQUIRED_FIELD_MISSING')->distinct()->count('crawled_page_id');
        $f['start_page_ok'] = $startPage !== null && ! in_array($startPage->id, $jsDependent, true);
        $f['entity'] = EntityAnalyzer::analyze($entityPages);

        return $f;
    }

    /**
     * Re-audits update findings in place: tasks keep pointing at a still-open finding, resolved ones are removed.
     */
    protected function syncFindings(Crawl $crawl, array $findings): void
    {
        $existing = SeoFinding::where('crawl_id', $crawl->id)->where('category', 'ai')->get()->keyBy('rule_code');
        foreach ($findings as $finding) {
            if ($current = $existing->pull($finding['rule_code'])) {
                $current->update($finding);
            } else {
                SeoFinding::create($finding + [
                    'crawl_id' => $crawl->id,
                    'project_id' => $crawl->project_id,
                    'workspace_id' => $crawl->workspace_id,
                    'crawled_page_id' => null,
                ]);
            }
        }
        SeoFinding::whereKey($existing->modelKeys())->delete();
    }

    protected function refreshHealthScore(Crawl $crawl): void
    {
        $health = HealthScore::forCrawl($crawl);
        $counts = [];
        foreach (array_keys(HealthScore::SEVERITY_WEIGHTS) as $severity) {
            $counts["{$severity}_count"] = $crawl->findings()->where('severity', $severity)->count();
        }
        $crawl->update([
            'health_score' => $health['score'],
            'summary' => array_merge($crawl->summary ?? [], $counts, ['category_scores' => $health['categories']]),
        ]);
    }

    protected function fetch(string $url): ?SafeHttpResponse
    {
        try {
            return $this->client->get($url);
        } catch (\Throwable $e) {
            Log::info('AI visibility fetch failed', ['url' => $url, 'error' => $e->getMessage()]);

            return null;
        }
    }
}
