<?php

namespace App\Modules\Crawler;

use App\Models\AuditLog;
use App\Models\Crawl;
use App\Models\CrawledPage;
use App\Models\Project;
use App\Models\SeoFinding;
use App\Modules\AiSeo\AiVisibilityAuditor;
use App\Modules\Analyzer\HealthScore;
use App\Modules\Analyzer\SeoRuleEngine;
use App\Modules\Analyzer\SiteAuditor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CrawlService
{
    protected SafeHttpClient $httpClient;

    protected SeoRuleEngine $ruleEngine;

    /** Injected client is shared with the AI audit; otherwise the audit uses its own short-timeout client */
    protected ?SafeHttpClient $aiHttpClient;

    public function __construct(?SafeHttpClient $httpClient = null, ?SeoRuleEngine $ruleEngine = null)
    {
        $this->aiHttpClient = $httpClient;
        $this->httpClient = $httpClient ?? new SafeHttpClient;
        $this->ruleEngine = $ruleEngine ?? new SeoRuleEngine;
    }

    /**
     * Start a new crawl for a project.
     */
    public function startCrawl(Project $project, ?int $maxPages = null, ?int $maxDepth = null): Crawl
    {
        $settings = $project->getDefaultCrawlSettings();
        $maxPages = $maxPages ?? $settings['max_pages'];
        $maxDepth = $maxDepth ?? $settings['max_depth'];

        $crawl = Crawl::create([
            'project_id' => $project->id,
            'workspace_id' => $project->workspace_id,
            'status' => 'pending',
            'crawl_depth' => $maxDepth,
            'max_pages' => $maxPages,
            'pages_crawled' => 0,
            'pages_discovered' => 1,
            'started_at' => now(),
        ]);

        AuditLog::log('crawl.started', 'Crawl', $crawl->id, [
            'project_id' => $project->id,
            'max_pages' => $maxPages,
        ]);

        return $crawl;
    }

    /**
     * Process a single crawl execution (can be run synchronously or via Queue Job).
     */
    public function executeCrawl(Crawl $crawl): void
    {
        $crawl->update(['status' => 'running', 'started_at' => now()]);
        $project = $crawl->project;
        $domain = $project->domain;
        $settings = $project->getDefaultCrawlSettings();

        $startTime = microtime(true);
        $startUrl = UrlNormalizer::normalize($project->start_url);
        $scheme = parse_url($project->start_url, PHP_URL_SCHEME) ?: 'https';

        $visitedUrls = [];   // URL hash => true (requested and final URLs)
        $queuedUrls = [UrlNormalizer::getHash($startUrl) => true]; // each URL is queued and counted once
        $queue = [['url' => $startUrl, 'depth' => 0]];
        $sitemapQueue = [];
        $sitemapUrls = [];   // URL hash => URL
        $pages = [];         // final URL hash => page summary for SiteAuditor
        $pageIds = [];       // final URL hash => crawled_pages.id
        $links = [];         // source page hash => internal target URLs
        $redirects = [];     // requested URL hash => final URL hash
        $crawlDelay = null;

        // 1. Fetch robots.txt if enabled
        $robotsParser = null;
        $sitemapSources = [];
        if ($settings['respect_robots']) {
            try {
                $robotsResponse = $this->httpClient->get("{$scheme}://{$domain}/robots.txt");
                if ($robotsResponse->statusCode === 200) {
                    $robotsParser = new RobotsParser($robotsResponse->body);
                    $sitemapSources = $robotsParser->getSitemaps();
                    $crawlDelay = $robotsParser->getCrawlDelay();
                }
            } catch (\Throwable $e) {
                Log::info("Robots.txt okunamadı ({$domain}): ".$e->getMessage());
            }
        }

        // Fall back to the standard /sitemap.xml if robots.txt lists none
        $seenSitemaps = [];
        foreach ($sitemapSources ?: ["{$scheme}://{$domain}/sitemap.xml"] as $sitemapUrl) {
            foreach ($this->collectSitemapUrls($sitemapUrl, $domain, $crawl->max_pages, $seenSitemaps) as $url) {
                $sitemapUrls[UrlNormalizer::getHash($url)] ??= $url;
            }
        }
        // Sitemap URLs are crawled after link discovery so link-based depth stays accurate.
        foreach ($sitemapUrls as $hash => $url) {
            if (! isset($queuedUrls[$hash])) {
                $queuedUrls[$hash] = true;
                $sitemapQueue[] = ['url' => $url, 'depth' => $crawl->crawl_depth];
            }
        }
        $crawl->update(['pages_discovered' => count($queuedUrls)]);

        // shortcut: crawl-delay capped at 5s so a 500-page crawl fits the 30 min job timeout; upgrade by resuming crawls across jobs.
        $delayUs = (int) (max(1 / max(1, (int) $settings['rate_limit']), min(5, (int) $crawlDelay)) * 1000000);

        // 2. Main crawl loop
        while ((! empty($queue) || ! empty($sitemapQueue)) && $crawl->pages_crawled < $crawl->max_pages) {
            // Check if crawl was paused or cancelled mid-execution
            $crawl->refresh();
            if (in_array($crawl->status, ['paused', 'cancelled'])) {
                break;
            }

            $currentItem = ! empty($queue) ? array_shift($queue) : array_shift($sitemapQueue);
            $url = $currentItem['url'];
            $depth = $currentItem['depth'];

            $urlHash = UrlNormalizer::getHash($url);
            if (isset($visitedUrls[$urlHash])) {
                continue;
            }
            $visitedUrls[$urlHash] = true;

            // Check robots.txt rules
            if ($robotsParser && ! $robotsParser->isAllowed($url, $settings['user_agent'])) {
                continue;
            }

            try {
                $response = $this->httpClient->get($url);
            } catch (\Throwable $e) {
                Log::warning("Crawl hatası ({$url}): ".$e->getMessage());
                // Unreachable pages are the worst issues; record them instead of dropping them.
                $pageIds[$urlHash] = $this->storeUnreachablePage($crawl, $project, $url, $depth, $e->getMessage());
                $pages[$urlHash] = ['url' => $url, 'status' => 0, 'indexable' => false, 'html' => false, 'title' => null, 'meta' => null, 'content_hash' => null, 'canonical' => null];
                $crawl->increment('pages_crawled');
                usleep($delayUs);

                continue;
            }

            // Redirects: store the final URL once, however many URLs lead to it.
            $finalHash = UrlNormalizer::getHash($response->url);
            if ($finalHash !== $urlHash) {
                $redirects[$urlHash] = $finalHash;
                if (isset($visitedUrls[$finalHash]) || ! UrlNormalizer::isInternal($response->url, $domain)) {
                    usleep($delayUs);

                    continue;
                }
                $visitedUrls[$finalHash] = true;
            }

            try {
                $analysis = $this->ruleEngine->analyze($response, $domain, $settings + config('seo', []), $project->name);

                $crawledPage = DB::transaction(function () use ($crawl, $project, $analysis, $depth) {
                    $pageData = $analysis['page_data'];
                    $pageData['crawl_id'] = $crawl->id;
                    $pageData['project_id'] = $project->id;
                    $pageData['workspace_id'] = $project->workspace_id;
                    $pageData['depth'] = $depth;

                    $crawledPage = CrawledPage::create($pageData);

                    foreach ($analysis['findings'] as $finding) {
                        $finding['crawl_id'] = $crawl->id;
                        $finding['project_id'] = $project->id;
                        $finding['workspace_id'] = $project->workspace_id;
                        $finding['crawled_page_id'] = $crawledPage->id;

                        SeoFinding::create($finding);
                    }

                    return $crawledPage;
                });

                $pageData = $analysis['page_data'];
                $pageIds[$finalHash] = $crawledPage->id;
                $pages[$finalHash] = [
                    'url' => $pageData['url'],
                    'status' => (int) $pageData['status_code'],
                    'indexable' => (bool) $pageData['is_indexable'],
                    'html' => $pageData['title'] !== null, // non-HTML responses carry a null title
                    'title' => $pageData['title'],
                    'meta' => $pageData['meta_description'],
                    'content_hash' => $pageData['content_hash'],
                    'canonical' => $pageData['canonical_url'],
                    'hreflang' => array_values(array_filter(array_map(
                        fn (array $alt) => UrlNormalizer::resolveRelativeUrl($pageData['url'], $alt['href']),
                        $pageData['hreflang'] ?? []
                    ))),
                ];
                $links[$finalHash] = $analysis['discovered_urls'];

                $crawl->increment('pages_crawled');

                // Enqueue discovered URLs if within max depth
                if ($depth < $crawl->crawl_depth) {
                    foreach ($analysis['discovered_urls'] as $discoveredUrl) {
                        $discHash = UrlNormalizer::getHash($discoveredUrl);
                        if (! isset($queuedUrls[$discHash]) && ! isset($visitedUrls[$discHash])) {
                            $queuedUrls[$discHash] = true;
                            $queue[] = ['url' => $discoveredUrl, 'depth' => $depth + 1];
                            $crawl->increment('pages_discovered');
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("Crawl analiz hatası ({$url}): ".$e->getMessage());
            }

            // Respect rate limit and robots.txt Crawl-delay
            usleep($delayUs);
        }

        // 2b. Site-wide rules: link graph, duplicates, canonical and sitemap consistency
        $siteAudit = (new SiteAuditor)->audit(
            $pages, $links, $redirects, $sitemapUrls,
            empty($queue) && empty($sitemapQueue),
            UrlNormalizer::getHash($startUrl)
        );
        DB::transaction(function () use ($siteAudit, $pageIds, $crawl, $project) {
            foreach (array_filter($siteAudit['inlinks']) as $hash => $count) {
                CrawledPage::whereKey($pageIds[$hash])->update(['inlinks_count' => $count]);
            }
            foreach ($siteAudit['findings'] as $item) {
                SeoFinding::create($item['finding'] + [
                    'crawl_id' => $crawl->id,
                    'project_id' => $project->id,
                    'workspace_id' => $project->workspace_id,
                    'crawled_page_id' => $pageIds[$item['page']] ?? null,
                ]);
            }
        });

        // 2c. AI visibility audit on the fresh crawl data; a failure here must not fail the crawl
        $crawl->refresh();
        if ($crawl->status === 'running' && $crawl->pages_crawled > 0) {
            try {
                (new AiVisibilityAuditor($this->aiHttpClient))->audit($crawl);
            } catch (\Throwable $e) {
                Log::warning("AI görünürlük denetimi başarısız (crawl {$crawl->id}): ".$e->getMessage());
            }
        }

        // 3. Finalize crawl metrics
        $totalDuration = (int) round(microtime(true) - $startTime);

        $criticalCount = $crawl->findings()->where('severity', 'critical')->count();
        $warningCount = $crawl->findings()->where('severity', 'warning')->count();
        $noticeCount = $crawl->findings()->where('severity', 'notice')->count();

        $health = HealthScore::forCrawl($crawl);
        $healthScore = $health['score'];

        $crawl->update([
            'status' => $crawl->status === 'running' ? 'completed' : $crawl->status,
            'duration_seconds' => $totalDuration,
            'health_score' => $healthScore,
            'completed_at' => now(),
            'summary' => [
                'critical_count' => $criticalCount,
                'warning_count' => $warningCount,
                'notice_count' => $noticeCount,
                'category_scores' => $health['categories'],
                'status_codes' => $crawl->pages()->selectRaw('status_code, count(*) as count')->groupBy('status_code')->pluck('count', 'status_code'),
            ],
        ]);

        AuditLog::log('crawl.completed', 'Crawl', $crawl->id, [
            'pages_crawled' => $crawl->pages_crawled,
            'health_score' => $healthScore,
        ]);
    }

    /**
     * Collect internal page URLs from a sitemap, following sitemap indexes (e.g. Yoast/RankMath sitemap_index.xml).
     */
    protected function collectSitemapUrls(string $sitemapUrl, string $domain, int $limit, array &$seen, int $level = 0): array
    {
        $hash = UrlNormalizer::getHash($sitemapUrl);
        if ($limit <= 0 || $level > 2 || count($seen) >= 50 || isset($seen[$hash])) {
            return [];
        }
        $seen[$hash] = true;

        try {
            $resp = $this->httpClient->get($sitemapUrl);
        } catch (\Throwable $e) {
            return []; // Missing or unreachable sitemap is not fatal
        }
        if ($resp->statusCode !== 200) {
            return [];
        }

        $parsed = SitemapParser::parse($resp->body);
        $urls = [];
        foreach ($parsed['urls'] as $item) {
            $url = UrlNormalizer::normalize($item['url']);
            if (UrlNormalizer::isInternal($url, $domain)) {
                $urls[] = $url;
            }
            if (count($urls) >= $limit) {
                return $urls;
            }
        }
        foreach ($parsed['sub_sitemaps'] as $child) {
            $urls = array_merge($urls, $this->collectSitemapUrls($child, $domain, $limit - count($urls), $seen, $level + 1));
            if (count($urls) >= $limit) {
                break;
            }
        }

        return $urls;
    }

    protected function storeUnreachablePage(Crawl $crawl, Project $project, string $url, int $depth, string $error): int
    {
        return DB::transaction(function () use ($crawl, $project, $url, $depth, $error) {
            $page = CrawledPage::create([
                'crawl_id' => $crawl->id,
                'project_id' => $project->id,
                'workspace_id' => $project->workspace_id,
                'url' => $url,
                'url_hash' => UrlNormalizer::getHash($url),
                'path' => parse_url($url, PHP_URL_PATH) ?: '/',
                'status_code' => 0,
                'is_indexable' => false,
                'depth' => $depth,
            ]);
            SeoFinding::create([
                'crawl_id' => $crawl->id,
                'project_id' => $project->id,
                'workspace_id' => $project->workspace_id,
                'crawled_page_id' => $page->id,
                'rule_code' => 'PAGE_UNREACHABLE',
                'category' => 'crawlability',
                'severity' => 'critical',
                'title' => 'Sayfaya Erişilemedi',
                'description' => 'Sayfa zaman aşımı, bağlantı veya güvenlik hatası nedeniyle yanıt vermedi. Arama motoru botları da aynı sorunu yaşayabilir.',
                'evidence' => ['url' => $url, 'error' => mb_substr($error, 0, 300)],
                'recommendation' => 'Sunucunun bu adrese zamanında yanıt verdiğini, DNS ve SSL ayarlarının doğru olduğunu kontrol edin.',
            ]);

            return $page->id;
        });
    }

    public function pause(Crawl $crawl): void
    {
        $crawl->update(['status' => 'paused']);
        AuditLog::log('crawl.paused', 'Crawl', $crawl->id);
    }

    public function cancel(Crawl $crawl): void
    {
        $crawl->update(['status' => 'cancelled']);
        AuditLog::log('crawl.cancelled', 'Crawl', $crawl->id);
    }
}
