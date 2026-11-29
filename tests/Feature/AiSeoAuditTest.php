<?php

namespace Tests\Feature;

use App\Models\AiVisibilityAudit;
use App\Models\Crawl;
use App\Models\CrawledPage;
use App\Models\Project;
use App\Models\SeoFinding;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AiSeoAuditTest extends TestCase
{
    use RefreshDatabase;

    private function owner(string $email): array
    {
        $user = User::create(['name' => 'Owner', 'email' => $email, 'password' => bcrypt('password123')]);
        $workspace = Workspace::create(['name' => 'WS', 'slug' => 'ws-'.md5($email), 'owner_id' => $user->id]);
        $workspace->users()->attach($user->id, ['role' => 'owner']);
        $user->update(['current_workspace_id' => $workspace->id]);

        return [$user, $workspace];
    }

    public function test_audit_refuses_internal_hosts_and_scores_unknown_bot_access_as_zero(): void
    {
        [$user, $workspace] = $this->owner('owner@ai.test');
        $project = Project::create(['workspace_id' => $workspace->id, 'name' => 'Internal', 'domain' => '127.0.0.1', 'start_url' => 'http://127.0.0.1']);
        $crawl = Crawl::create(['project_id' => $project->id, 'workspace_id' => $workspace->id, 'status' => 'completed', 'crawl_depth' => 1,
            'max_pages' => 5, 'pages_crawled' => 1, 'pages_discovered' => 1]);
        CrawledPage::create(['crawl_id' => $crawl->id, 'project_id' => $project->id, 'workspace_id' => $workspace->id, 'url' => 'http://127.0.0.1/',
            'url_hash' => md5('x'), 'path' => '/', 'status_code' => 200, 'is_indexable' => true, 'depth' => 0, 'word_count' => 400, 'h1_count' => 1,
            'title' => 'Internal', 'ai_signals' => ['question_headings' => 0, 'has_list' => false, 'has_table' => false, 'direct_answer' => false,
                'author' => null, 'date_published' => null, 'date_modified' => null, 'last_modified_header' => null, 'external_domains' => 0,
                'has_statistics' => false, 'text_ratio' => 0.2]]);

        $this->actingAs($user)->get("/projects/{$project->id}/ai-seo")
            ->assertInertia(fn (AssertableInertia $page) => $page->where('audit', null)->where('latestCrawlId', $crawl->id));

        // SafeHttpClient rejects loopback before any connection: nothing is fetched, bots stay unknown and earn no access points
        $this->actingAs($user)->post("/projects/{$project->id}/ai-seo/audit")->assertSessionHasNoErrors();

        $audit = AiVisibilityAudit::where('crawl_id', $crawl->id)->sole();
        $this->assertSame('unknown', $audit->bots['groups']['search']['OAI-SearchBot']['status']);
        $this->assertSame(10.0, (float) $audit->breakdown['access']['losses'][0]['points'], 'unknown robots.txt loses all 10 bot-access points');
        $this->assertFalse($audit->llms_txt['found']);

        $aiFindings = SeoFinding::where('crawl_id', $crawl->id)->where('category', 'ai')->pluck('severity', 'rule_code');
        $this->assertSame('critical', $aiFindings['AI_SEARCH_BOTS_BLOCKED']);
        $this->assertArrayHasKey('ai', $crawl->fresh()->summary['category_scores']);

        // Re-audit updates findings in place instead of duplicating them
        $this->actingAs($user)->post("/projects/{$project->id}/ai-seo/audit");
        $this->assertSame(1, SeoFinding::where('crawl_id', $crawl->id)->where('rule_code', 'AI_SEARCH_BOTS_BLOCKED')->count());

        $this->actingAs($user)->get("/projects/{$project->id}/ai-seo")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('AiSeo/Show')
                ->where('audit.score', $audit->score)
                ->where('generatedLlmsTxt', fn ($text) => str_contains($text, '- [Internal](http://127.0.0.1/)')));
    }

    public function test_audit_needs_a_completed_crawl_and_crawl_permission(): void
    {
        [$user, $workspace] = $this->owner('owner2@ai.test');
        $project = Project::create(['workspace_id' => $workspace->id, 'name' => 'P', 'domain' => 'p.test', 'start_url' => 'https://p.test']);

        $this->actingAs($user)->post("/projects/{$project->id}/ai-seo/audit")->assertSessionHasErrors('error');

        $stranger = User::create(['name' => 'S', 'email' => 's@ai.test', 'password' => bcrypt('password123')]);
        $this->actingAs($stranger)->post("/projects/{$project->id}/ai-seo/audit")->assertForbidden();
        $this->actingAs($stranger)->get("/projects/{$project->id}/ai-seo")->assertForbidden();
    }
}
