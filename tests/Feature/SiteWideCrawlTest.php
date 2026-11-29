<?php

namespace Tests\Feature;

use App\Models\AiVisibilityAudit;
use App\Models\CrawledPage;
use App\Models\Project;
use App\Models\SeoFinding;
use App\Models\User;
use App\Models\Workspace;
use App\Modules\Analyzer\HealthScore;
use App\Modules\Crawler\CrawlService;
use App\Modules\Crawler\SafeHttpClient;
use App\Modules\Crawler\SafeHttpResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SiteWideCrawlTest extends TestCase
{
    use RefreshDatabase;

    public function test_crawl_follows_sitemap_index_dedupes_redirects_and_runs_site_wide_rules(): void
    {
        $page = fn (string $title, array $links = []) => '<html lang="tr"><head><title>'.$title.'</title></head><body><h1>'.$title.'</h1>'
            .implode('', array_map(fn ($l) => "<a href=\"{$l}\">link {$l}</a>", $links)).'<p>'.$title.' içerik</p></body></html>';
        $routes = [
            'https://site.test/robots.txt' => [200, "User-agent: *\nSitemap: https://site.test/sitemap_index.xml"],
            'https://site.test/sitemap_index.xml' => [200, '<?xml version="1.0"?><sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><sitemap><loc>https://site.test/post-sitemap.xml</loc></sitemap></sitemapindex>'],
            'https://site.test/post-sitemap.xml' => [200, '<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
                .'<url><loc>https://site.test/</loc></url><url><loc>https://site.test/orphan</loc></url><url><loc>https://site.test/old</loc></url><url><loc>https://other.test/x</loc></url></urlset>'],
            'https://site.test/' => [200, $page('Home', ['/a', '/missing', '/down', '/old-link', '/dup'])],
            'https://site.test/a' => [200, $page('Same', ['/'])],
            'https://site.test/dup' => [200, $page('Same')],
            'https://site.test/orphan' => [200, $page('Orphan')],
            'https://site.test/missing' => [404, $page('Not found')],
            'https://site.test/old' => [200, $page('Same', ['/']), 'https://site.test/a'],
            'https://site.test/old-link' => [200, $page('Same', ['/']), 'https://site.test/a'],
        ];
        $requested = [];
        $client = new class($routes, $requested) extends SafeHttpClient
        {
            public function __construct(private array $routes, private array &$requested) {}

            public function get(string $url): SafeHttpResponse
            {
                $this->requested[] = $url;
                $url = rtrim($url, '/') === 'https://site.test' ? 'https://site.test/' : $url;
                if (! isset($this->routes[$url])) {
                    throw new \Exception('timeout');
                }
                [$status, $body] = $this->routes[$url];
                $final = $this->routes[$url][2] ?? $url;
                $type = str_contains($url, '.xml') || str_contains($url, '.txt') ? 'text/plain' : 'text/html';

                return new SafeHttpResponse($final, $url, $status, ['content-type' => [$type]], $body, 1, 1,
                    $final !== $url ? [['from' => $url, 'to' => $final, 'status' => 301]] : []);
            }
        };

        $owner = User::create(['name' => 'O', 'email' => 'o@example.com', 'password' => bcrypt('password123')]);
        $workspace = Workspace::create(['name' => 'WS', 'slug' => 'ws', 'owner_id' => $owner->id]);
        $project = Project::create([
            'workspace_id' => $workspace->id, 'name' => 'Site', 'domain' => 'site.test', 'start_url' => 'https://site.test/',
            'crawl_settings' => ['rate_limit' => 1000],
        ]);

        $service = new CrawlService($client);
        $crawl = $service->startCrawl($project);
        $service->executeCrawl($crawl);

        $paths = CrawledPage::where('crawl_id', $crawl->id)->pluck('url')->map(fn ($u) => parse_url($u, PHP_URL_PATH) ?: '/')->sort()->values()->all();
        $this->assertSame(['/', '/a', '/down', '/dup', '/missing', '/orphan'], $paths, 'redirect targets stored once, sub-sitemap URLs crawled, external sitemap URL skipped');
        $this->assertNotContains('https://other.test/x', $requested);

        $findings = SeoFinding::where('crawl_id', $crawl->id)->with('page')->get()
            ->map(fn ($f) => $f->rule_code.' '.(parse_url($f->page?->url ?? '', PHP_URL_PATH) ?: '/'))->all();
        foreach (['PAGE_UNREACHABLE /down', 'BROKEN_INTERNAL_LINK /', 'DUPLICATE_TITLE /a', 'DUPLICATE_TITLE /dup', 'ORPHAN_PAGE /orphan', 'SITEMAP_URL_NOT_INDEXABLE /a'] as $expected) {
            $this->assertContains($expected, $findings);
        }
        $this->assertNotContains('ORPHAN_PAGE /', $findings, 'start URL is never an orphan');

        $broken = SeoFinding::where('crawl_id', $crawl->id)->where('rule_code', 'BROKEN_INTERNAL_LINK')->first();
        $this->assertEqualsCanonicalizing([404, 0], array_column($broken->evidence['broken_links'], 'status_code'));
        $this->assertSame(1, CrawledPage::where('crawl_id', $crawl->id)->where('url', 'https://site.test/a')->value('inlinks_count'), 'two links resolving to /a from one page count once');

        // Every creation path (page rule, site-wide rule, unreachable page) is prioritized from RulePriority
        $priorities = SeoFinding::where('crawl_id', $crawl->id)->get()->mapWithKeys(fn ($f) => [$f->rule_code => [$f->impact, $f->effort]]);
        $this->assertSame([5, 3], $priorities['PAGE_UNREACHABLE']);
        $this->assertSame([4, 2], $priorities['BROKEN_INTERNAL_LINK']);
        $this->assertSame([4, 2], $priorities['DUPLICATE_TITLE']);

        // Category scores are stored and the overall score comes from them
        $crawl->refresh();
        $this->assertSame(1, AiVisibilityAudit::where('crawl_id', $crawl->id)->count(), 'AI audit runs automatically after the crawl');
        $this->assertNotNull(CrawledPage::where('crawl_id', $crawl->id)->where('status_code', 200)->value('ai_signals'));
        $this->assertSame(array_keys(HealthScore::CATEGORY_WEIGHTS), array_keys($crawl->summary['category_scores']));
        $this->assertLessThan(100, $crawl->summary['category_scores']['links']);
        $this->assertLessThan(100, $crawl->health_score);

        // Crawl page groups findings by rule and filters the list by rule
        $owner->workspaces()->attach($workspace->id, ['role' => 'owner']);
        $owner->update(['current_workspace_id' => $workspace->id]);
        $this->actingAs($owner)
            ->get(route('crawls.show', [$project->id, $crawl->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('issueGroups', fn ($groups) => collect($groups)->contains(fn ($g) => $g['rule_code'] === 'BROKEN_INTERNAL_LINK'
                    && $g['affected_pages_count'] === 1 && $g['sample_urls'] === ['https://site.test/']))
                ->where('issueGroups.0.severity', 'critical'));

        $this->actingAs($owner)
            ->get(route('crawls.show', [$project->id, $crawl->id, 'rule_code' => 'DUPLICATE_TITLE']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('findings.data', fn ($data) => collect($data)->pluck('rule_code')->unique()->values()->all() === ['DUPLICATE_TITLE']));

        // On-page view suggests pages that mention the target's title terms ("orphan") but do not link to it
        CrawledPage::where('crawl_id', $crawl->id)->where('url', 'https://site.test/a')->update(['text_excerpt' => 'Bu sayfa orphan içerik konusunu anlatıyor.']);
        $this->actingAs($owner)
            ->get(route('on-page.show', [$project->id, 'url' => 'https://site.test/orphan']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('internalLinkSuggestions.0.url', 'https://site.test/a')
                ->where('internalLinkSuggestions.0.matched_phrase', 'orphan'));
    }
}
