<?php

namespace Tests\Feature;

use App\Jobs\RunAiVisibilityAuditJob;
use App\Models\AiVisibilityAudit;
use App\Models\Crawl;
use App\Models\CrawledPage;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Modules\AiSeo\AiVisibilityAuditor;
use App\Modules\Crawler\SafeHttpClient;
use App\Modules\Crawler\SafeHttpResponse;
use App\Modules\Crawler\UrlNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AiVisibilityAuditorTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Project $project;

    private Crawl $crawl;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::create(['name' => 'O', 'email' => 'o@aiaudit.test', 'password' => bcrypt('password123')]);
        $workspace = Workspace::create(['name' => 'WS', 'slug' => 'ws-aiaudit', 'owner_id' => $this->user->id]);
        $workspace->users()->attach($this->user->id, ['role' => 'owner']);
        $this->user->update(['current_workspace_id' => $workspace->id]);
        $this->project = Project::create(['workspace_id' => $workspace->id, 'name' => 'Site', 'domain' => 'site.test', 'start_url' => 'https://site.test/']);
        $this->crawl = Crawl::create(['project_id' => $this->project->id, 'workspace_id' => $workspace->id, 'status' => 'completed',
            'crawl_depth' => 1, 'max_pages' => 5, 'pages_crawled' => 1, 'pages_discovered' => 1, 'health_score' => 80, 'summary' => []]);
        CrawledPage::create(['crawl_id' => $this->crawl->id, 'project_id' => $this->project->id, 'workspace_id' => $workspace->id,
            'url' => 'https://site.test/', 'url_hash' => UrlNormalizer::getHash('https://site.test/'), 'path' => '/',
            'status_code' => 200, 'is_indexable' => true, 'depth' => 0, 'word_count' => 400, 'h1_count' => 1, 'headings' => ['h2' => ['Neden?']],
            'jsonld' => [], 'ai_signals' => ['question_headings' => 1, 'has_list' => true, 'has_table' => false, 'direct_answer' => true,
                'author' => null, 'date_published' => null, 'date_modified' => null, 'last_modified_header' => null, 'external_domains' => 0,
                'has_statistics' => false, 'text_ratio' => 0.3]]);
    }

    /**
     * @param  array<string, array{0: int, 1: string}>  $routes  URL => [status, body]; unlisted URLs fail like a timeout
     */
    private function audit(array $routes): AiVisibilityAudit
    {
        $client = new class($routes) extends SafeHttpClient
        {
            public function __construct(private array $routes) {}

            public function get(string $url): SafeHttpResponse
            {
                if (! isset($this->routes[$url])) {
                    throw new \RuntimeException('timeout');
                }
                [$status, $body] = $this->routes[$url];

                return new SafeHttpResponse($url, $url, $status, ['content-type' => ['text/plain']], $body, 1, 1);
            }
        };

        return (new AiVisibilityAuditor($client))->audit($this->crawl);
    }

    private function bots(AiVisibilityAudit $audit, string $group): array
    {
        return array_map(fn ($b) => $b['status'], $audit->bots['groups'][$group]);
    }

    public function test_blocking_only_training_bots_keeps_full_access_points(): void
    {
        $audit = $this->audit(['https://site.test/robots.txt' => [200, "User-agent: GPTBot\nUser-agent: ClaudeBot\nDisallow: /\n\nUser-agent: *\nAllow: /"]]);

        $this->assertSame('blocked', $this->bots($audit, 'training')['GPTBot']);
        $this->assertSame('allowed', $this->bots($audit, 'training')['CCBot']);
        $this->assertNotContains('blocked', $this->bots($audit, 'search'));
        $this->assertSame([], $audit->content['blocked_search_bots']);
        $this->assertSame($audit->content['search_bots_total'], $audit->content['search_bots_allowed'], 'training blocks never cost access points');
    }

    public function test_wildcard_disallow_blocks_search_bots_unless_named(): void
    {
        $audit = $this->audit(['https://site.test/robots.txt' => [200, "User-agent: *\nDisallow: /\n\nUser-agent: OAI-SearchBot\nAllow: /"]]);

        $search = $this->bots($audit, 'search');
        $this->assertSame('allowed', $search['OAI-SearchBot']);
        $this->assertSame('blocked_by_wildcard', $search['PerplexityBot']);
        $this->assertSame(1, $audit->content['search_bots_allowed']);
        $this->assertContains('PerplexityBot', $audit->content['blocked_search_bots']);
    }

    public function test_robots_server_error_means_unknown_not_allowed(): void
    {
        $audit = $this->audit(['https://site.test/robots.txt' => [503, '']]);

        $this->assertSame('unknown', $audit->bots['status']);
        $this->assertSame(['unknown'], array_values(array_unique($this->bots($audit, 'search'))));
        $this->assertSame(10.0, (float) $audit->breakdown['access']['losses'][0]['points']);
    }

    public function test_missing_robots_file_allows_everything(): void
    {
        $audit = $this->audit(['https://site.test/robots.txt' => [404, '']]);

        $this->assertSame(['allowed'], array_values(array_unique($this->bots($audit, 'search'))));
    }

    public function test_llms_txt_validation_checks_format_and_links(): void
    {
        $valid = $this->audit([
            'https://site.test/robots.txt' => [404, ''],
            'https://site.test/llms.txt' => [200, "# Site\n\n> Özet.\n\n## Sayfalar\n- [Ana](https://site.test/)\n- [Eski](https://site.test/old)\n"],
            'https://site.test/' => [200, 'ok'],
            'https://site.test/old' => [404, ''],
        ]);
        $this->assertTrue($valid->llms_txt['found']);
        $this->assertSame([], $valid->llms_txt['issues']);
        $this->assertSame(['https://site.test/old'], $valid->llms_txt['broken_links']);

        $invalid = $this->audit(['https://site.test/llms.txt' => [200, 'sadece düz metin']]);
        $this->assertNotEmpty($invalid->llms_txt['issues']);
    }

    public function test_missing_entity_schema_and_sitemap_lose_points_and_components_sum_to_score(): void
    {
        $audit = $this->audit(['https://site.test/robots.txt' => [404, '']]);

        $this->assertNull($audit->schema['entity']);
        $this->assertFalse($audit->content['sitemap']);
        $this->assertSame((int) round(array_sum(array_column($audit->breakdown, 'score'))), $audit->score);
        $reasons = collect($audit->breakdown)->flatMap(fn ($c) => array_column($c['losses'], 'reason'))->implode(' ');
        $this->assertStringContainsString('Organization', $reasons);
    }

    public function test_reaudit_is_queued_and_audits_are_isolated_per_workspace(): void
    {
        Queue::fake();
        $this->actingAs($this->user)->post("/projects/{$this->project->id}/ai-seo/audit")->assertSessionHasNoErrors();
        Queue::assertPushed(RunAiVisibilityAuditJob::class, fn ($job) => $job->crawl->is($this->crawl));

        $audit = $this->audit(['https://site.test/robots.txt' => [404, '']]);

        $stranger = User::create(['name' => 'S', 'email' => 's@aiaudit.test', 'password' => bcrypt('password123')]);
        $strangerWs = Workspace::create(['name' => 'Other', 'slug' => 'ws-other', 'owner_id' => $stranger->id]);
        $strangerWs->users()->attach($stranger->id, ['role' => 'owner']);
        $stranger->update(['current_workspace_id' => $strangerWs->id]);

        // The workspace scope hides the project itself, so another workspace gets 404, not even 403
        $this->actingAs($stranger)->get("/projects/{$this->project->id}/ai-seo")->assertNotFound();
        $this->assertNull(AiVisibilityAudit::find($audit->id), 'workspace scope hides another workspace audit');
    }
}
