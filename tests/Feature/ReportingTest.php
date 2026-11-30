<?php

namespace Tests\Feature;

use App\Models\AiVisibilityAudit;
use App\Models\Crawl;
use App\Models\CrawledPage;
use App\Models\Project;
use App\Models\Report;
use App\Models\SeoFinding;
use App\Models\User;
use App\Models\Workspace;
use App\Modules\Reports\ReportController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReportingTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::create(['name' => 'O', 'email' => 'o@report.test', 'password' => bcrypt('password123')]);
        $workspace = Workspace::create(['name' => 'WS', 'slug' => 'ws-report', 'owner_id' => $this->user->id]);
        $workspace->users()->attach($this->user->id, ['role' => 'owner']);
        $this->user->update(['current_workspace_id' => $workspace->id]);
        $this->project = Project::create(['workspace_id' => $workspace->id, 'name' => 'Site', 'domain' => 'site.test', 'start_url' => 'https://site.test/']);
    }

    private function crawl(float $score, array $categoryScores, array $rules, ?int $aiScore = null): Crawl
    {
        $crawl = Crawl::create(['project_id' => $this->project->id, 'workspace_id' => $this->project->workspace_id, 'status' => 'completed',
            'crawl_depth' => 1, 'max_pages' => 5, 'pages_crawled' => 2, 'pages_discovered' => 2, 'health_score' => $score,
            'summary' => ['category_scores' => $categoryScores], 'completed_at' => now()]);
        $page = CrawledPage::create(['crawl_id' => $crawl->id, 'project_id' => $this->project->id, 'workspace_id' => $this->project->workspace_id,
            'url' => 'https://site.test/a', 'url_hash' => md5($crawl->id.'a'), 'path' => '/a', 'status_code' => 200, 'is_indexable' => true, 'depth' => 1,
            'title' => 'A', 'ai_signals' => ['question_headings' => 2, 'has_list' => true, 'has_table' => false, 'direct_answer' => true, 'author' => 'X',
                'date_published' => '2026-01-01', 'date_modified' => null, 'last_modified_header' => null, 'external_domains' => 0, 'has_statistics' => false, 'text_ratio' => 0.2]]);
        foreach ($rules as [$code, $category, $severity]) {
            SeoFinding::create(['crawl_id' => $crawl->id, 'project_id' => $this->project->id, 'workspace_id' => $this->project->workspace_id,
                'crawled_page_id' => $page->id, 'rule_code' => $code, 'category' => $category, 'severity' => $severity,
                'title' => $code, 'description' => 'd', 'evidence' => [], 'recommendation' => "fix {$code}"]);
        }
        if ($aiScore !== null) {
            AiVisibilityAudit::create(['project_id' => $this->project->id, 'workspace_id' => $this->project->workspace_id, 'crawl_id' => $crawl->id,
                'score' => $aiScore, 'breakdown' => ['access' => ['label' => 'Erişim', 'score' => 10, 'max' => 20, 'losses' => [['reason' => 'r', 'fix' => 'f', 'points' => 10]]]],
                'bots' => [], 'llms_txt' => [], 'schema' => [], 'content' => []]);
        }

        return $crawl;
    }

    public function test_overview_shows_score_deltas_category_trends_and_priority_matrix(): void
    {
        $this->crawl(60, ['meta' => 50, 'content' => 70], [['TITLE_MISSING', 'meta', 'critical']], 40);
        $latest = $this->crawl(72.5, ['meta' => 80, 'content' => 65, 'ai' => 55], [
            ['TITLE_MISSING', 'meta', 'critical'],       // impact 5, effort 1 -> quick win
            ['CONTENT_THIN', 'content', 'warning'],      // impact 4, effort 4 -> major
            ['LINK_EMPTY_ANCHOR', 'links', 'notice'],    // impact 1, effort 1 -> fill-in
        ], 55);

        $this->actingAs($this->user)->get("/projects/{$this->project->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('overview.crawl_id', $latest->id)
                ->where('overview.seo.score', 72.5)
                ->where('overview.seo.delta', 12.5)
                ->where('overview.ai.score', 55)
                ->where('overview.ai.delta', 15)
                ->where('overview.categories.0.key', 'meta')
                ->where('overview.categories.0.trend', [50, 80])
                ->where('overview.categories.0.critical', 1)
                ->where('overview.matrix.quick_win.0.rule_code', 'TITLE_MISSING')
                ->where('overview.matrix.major.0.rule_code', 'CONTENT_THIN')
                ->where('overview.matrix.fill_in.0.rule_code', 'LINK_EMPTY_ANCHOR')
                ->where('overview.top_actions.0.rule_code', 'TITLE_MISSING'));
    }

    public function test_overview_is_null_before_the_first_completed_crawl(): void
    {
        $this->actingAs($this->user)->get("/projects/{$this->project->id}")
            ->assertInertia(fn (Assert $page) => $page->where('overview', null));
    }

    public function test_pdf_report_renders_summary_and_rejects_another_projects_crawl(): void
    {
        Storage::fake('local');
        $this->crawl(60, ['meta' => 50], [['TITLE_MISSING', 'meta', 'critical']]);
        $latest = $this->crawl(70, ['meta' => 80], [['CONTENT_THIN', 'content', 'warning']], 55);

        $this->actingAs($this->user)->post("/projects/{$this->project->id}/crawls/{$latest->id}/generate-pdf")->assertSessionHasNoErrors();
        $report = Report::sole();
        Storage::disk('local')->assertExists($report->file_path);
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($report->file_path));

        $other = Project::create(['workspace_id' => $this->project->workspace_id, 'name' => 'B', 'domain' => 'b.test', 'start_url' => 'https://b.test']);
        $this->actingAs($this->user)->post("/projects/{$other->id}/crawls/{$latest->id}/generate-pdf")->assertNotFound();
        $this->actingAs($this->user)->get("/projects/{$other->id}/crawls/{$latest->id}/export-csv")->assertNotFound();
    }

    public function test_pdf_view_contains_executive_summary_and_comparison(): void
    {
        $this->crawl(60, ['meta' => 50], [['TITLE_MISSING', 'meta', 'critical']]);
        $latest = $this->crawl(70, ['meta' => 80], [['CONTENT_THIN', 'content', 'warning']], 55);
        $controller = new class extends ReportController
        {
            public function data($project, $crawl): array
            {
                return $this->reportData($project, $crawl);
            }
        };
        $this->actingAs($this->user);
        $html = view('reports.audit_pdf', $controller->data($this->project, $latest))->render();

        $this->assertStringContainsString('Yönetici Özeti', $html);
        $this->assertStringContainsString('fix CONTENT_THIN', $html, 'top action carries its recommendation');
        $this->assertStringContainsString('AI Bulunurluk (55/100)', $html);
        $this->assertMatchesRegularExpression('/Çözülen \(1\).*TITLE_MISSING/s', $html);
        $this->assertMatchesRegularExpression('/Yeni \(1\).*CONTENT_THIN/s', $html);
    }

    public function test_ai_page_ranks_pages_by_quotability(): void
    {
        $this->crawl(70, ['meta' => 80], [], 55);

        $this->actingAs($this->user)->get("/projects/{$this->project->id}/ai-seo")
            ->assertInertia(fn (Assert $page) => $page
                ->where('pageRanking.best.0.url', 'https://site.test/a')
                ->where('pageRanking.best.0.score', 5)
                ->where('pageRanking.weakest.0.missing', ['statistics', 'sources'])
                ->has('scoreHistory', 1));
    }

    public function test_crawl_routes_reject_a_crawl_of_another_project(): void
    {
        $crawl = $this->crawl(70, ['meta' => 80], []);
        $other = Project::create(['workspace_id' => $this->project->workspace_id, 'name' => 'B', 'domain' => 'b.test', 'start_url' => 'https://b.test']);

        $this->actingAs($this->user)->get("/projects/{$other->id}/crawls/{$crawl->id}")->assertNotFound();
        $this->actingAs($this->user)->get("/projects/{$other->id}/crawls/{$crawl->id}/status")->assertNotFound();
        $this->actingAs($this->user)->get("/projects/{$this->project->id}/crawls/{$crawl->id}")->assertOk();
    }

    public function test_crawl_page_ships_fix_examples_and_lists_every_page_a_rule_hit(): void
    {
        $crawl = $this->crawl(70, ['meta' => 80], [['TITLE_MISSING', 'meta', 'critical'], ['CONTENT_THIN', 'content', 'warning']]);

        $this->actingAs($this->user)->get("/projects/{$this->project->id}/crawls/{$crawl->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('fixGuides.TITLE_MISSING.lang', 'html')
                ->where('fixGuides.TITLE_MISSING.code', fn ($code) => str_contains($code, '<title>'))
                ->missing('fixGuides.CONTENT_THIN')); // no code-level fix for thin content

        $this->actingAs($this->user)->getJson("/projects/{$this->project->id}/crawls/{$crawl->id}/rules/TITLE_MISSING/pages")
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('pages.0.url', 'https://site.test/a');
        $this->actingAs($this->user)->getJson("/projects/{$this->project->id}/crawls/{$crawl->id}/rules/H1_MISSING/pages")
            ->assertJsonPath('total', 0);

        $other = Project::create(['workspace_id' => $this->project->workspace_id, 'name' => 'B', 'domain' => 'b.test', 'start_url' => 'https://b.test']);
        $this->actingAs($this->user)->getJson("/projects/{$other->id}/crawls/{$crawl->id}/rules/TITLE_MISSING/pages")->assertNotFound();
        $this->actingAs($this->user)->getJson("/projects/{$this->project->id}/crawls/{$crawl->id}/rules/bad-rule/pages")->assertNotFound();
    }

    public function test_rule_pages_accepts_lowercase_rule_codes_from_older_data(): void
    {
        $crawl = $this->crawl(70, ['meta' => 80], [['missing_title', 'meta', 'critical']]);

        $this->actingAs($this->user)->getJson("/projects/{$this->project->id}/crawls/{$crawl->id}/rules/missing_title/pages")
            ->assertOk()
            ->assertJsonPath('total', 1);
    }
}
