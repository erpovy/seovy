<?php

namespace Tests\Feature;

use App\Models\AiUsageLog;
use App\Models\AiVisibilityAudit;
use App\Models\Crawl;
use App\Models\CrawledPage;
use App\Models\Project;
use App\Models\SeoFinding;
use App\Models\User;
use App\Models\Workspace;
use App\Modules\AiAssist\AiAssistException;
use App\Modules\AiAssist\AiProvider;
use App\Modules\AiAssist\AiResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiAssistTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Project $project;

    private Crawl $crawl;

    private CrawledPage $page;

    /** @var array<int, array{system: string, prompt: string}> */
    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['ai.api_key' => 'test-key', 'ai.monthly_token_limit' => 100000]);

        $this->user = User::create(['name' => 'O', 'email' => 'o@assist.test', 'password' => bcrypt('password123')]);
        $workspace = Workspace::create(['name' => 'WS', 'slug' => 'ws-assist', 'owner_id' => $this->user->id]);
        $workspace->users()->attach($this->user->id, ['role' => 'owner']);
        $this->user->update(['current_workspace_id' => $workspace->id]);
        $this->project = Project::create(['workspace_id' => $workspace->id, 'name' => 'Seovy', 'domain' => 'seovy.test', 'start_url' => 'https://seovy.test/']);
        $this->crawl = Crawl::create(['project_id' => $this->project->id, 'workspace_id' => $workspace->id, 'status' => 'completed',
            'crawl_depth' => 1, 'max_pages' => 5, 'pages_crawled' => 1, 'pages_discovered' => 1]);
        $this->page = CrawledPage::create(['crawl_id' => $this->crawl->id, 'project_id' => $this->project->id, 'workspace_id' => $workspace->id,
            'url' => 'https://seovy.test/', 'url_hash' => md5('home'), 'path' => '/', 'status_code' => 200, 'is_indexable' => true, 'depth' => 0,
            'title' => 'Seovy', 'meta_description' => null, 'h1_tags' => ['SEO platformu'], 'text_excerpt' => 'Seovy bir SEO denetim platformudur.']);
    }

    private function fakeProvider(array|\Throwable $response, int $input = 1200, int $output = 300): void
    {
        $this->app->instance(AiProvider::class, new class($response, $input, $output, $this->calls) implements AiProvider
        {
            public function __construct(private array|\Throwable $response, private int $input, private int $output, private array &$calls) {}

            public function generateJson(string $system, string $prompt, array $schema, int $maxTokens): AiResult
            {
                $this->calls[] = compact('system', 'prompt');
                if ($this->response instanceof \Throwable) {
                    throw $this->response;
                }

                return new AiResult($this->response, $this->input, $this->output, 'claude-opus-5-5');
            }
        });
    }

    private function finding(): SeoFinding
    {
        return SeoFinding::create(['crawl_id' => $this->crawl->id, 'project_id' => $this->project->id, 'workspace_id' => $this->project->workspace_id,
            'crawled_page_id' => $this->page->id, 'rule_code' => 'META_DESCRIPTION_MISSING', 'category' => 'meta', 'severity' => 'warning',
            'title' => 'Meta Açıklama Eksik', 'description' => 'd', 'evidence' => [], 'recommendation' => 'r']);
    }

    public function test_finding_fix_returns_candidates_and_logs_real_usage(): void
    {
        $this->fakeProvider(['candidates' => ['Aday 1', 'Aday 2', 'Aday 3'], 'rationale' => 'Kısa ve net.']);
        $finding = $this->finding();

        $this->actingAs($this->user)->postJson("/projects/{$this->project->id}/ai-assist/findings/{$finding->id}/fix")
            ->assertOk()
            ->assertJsonPath('result.items.0.text', 'Aday 1')
            ->assertJsonPath('result.note', 'Kısa ve net.')
            ->assertJsonPath('remaining_tokens', 100000 - 1500);

        $log = AiUsageLog::sole();
        $this->assertSame(['ok', 'finding_fix', 0, 1200, 300], [$log->status, $log->feature, $log->reserved_tokens, $log->input_tokens, $log->output_tokens]);
        $this->assertEqualsWithDelta((1200 * 4 + 300 * 20) / 1_000_000, $log->cost_usd, 0.000001);
        $this->assertStringContainsString('<page url="https://seovy.test/">', $this->calls[0]['prompt'], 'page content is passed as delimited data');
    }

    public function test_budget_is_reserved_before_the_call_and_blocks_when_exhausted(): void
    {
        config(['ai.monthly_token_limit' => 3000]); // below one request's worst case (4000 output tokens + prompt)
        $this->fakeProvider(['candidates' => ['x'], 'rationale' => 'y']);
        $finding = $this->finding();

        $this->actingAs($this->user)->postJson("/projects/{$this->project->id}/ai-assist/findings/{$finding->id}/fix")
            ->assertStatus(422)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'kotası yetersiz'));
        $this->assertSame([], $this->calls, 'provider is never called over budget');
        $this->assertSame(0, AiUsageLog::count());
    }

    public function test_pending_reservations_count_against_the_budget(): void
    {
        AiUsageLog::create(['workspace_id' => $this->project->workspace_id, 'feature' => 'page_faq', 'status' => 'pending', 'reserved_tokens' => 98000]);
        $this->fakeProvider(['candidates' => ['x'], 'rationale' => 'y']);

        $this->actingAs($this->user)->postJson("/projects/{$this->project->id}/ai-assist/findings/{$this->finding()->id}/fix")->assertStatus(422);
    }

    public function test_provider_failure_releases_the_reservation_and_shows_a_safe_message(): void
    {
        $this->fakeProvider(new AiAssistException('AI bu içerik için öneri üretmeyi reddetti.'));

        $this->actingAs($this->user)->postJson("/projects/{$this->project->id}/ai-assist/findings/{$this->finding()->id}/fix")
            ->assertStatus(422)
            ->assertJsonPath('message', 'AI bu içerik için öneri üretmeyi reddetti.');

        $log = AiUsageLog::sole();
        $this->assertSame(['failed', 0], [$log->status, $log->reserved_tokens]);
    }

    public function test_faq_builds_valid_jsonld_server_side_and_escapes_script_close(): void
    {
        $this->fakeProvider(['faqs' => [['question' => 'Seovy nedir?', 'answer' => 'Bir SEO platformu </script><script>alert(1)</script>']]]);

        $response = $this->actingAs($this->user)->postJson("/projects/{$this->project->id}/ai-assist/pages/{$this->page->id}/faq")->assertOk();

        $code = $response->json('result.code');
        $this->assertSame(1, substr_count($code, '</script>'), 'only the wrapper closes the script tag');
        $json = json_decode(trim(str_replace(['<script type="application/ld+json">', '</script>'], '', $code)), true);
        $this->assertSame('FAQPage', $json['@type']);
        $this->assertSame('Seovy nedir?', $json['mainEntity'][0]['name']);
    }

    public function test_llms_descriptions_ignore_urls_the_model_invents(): void
    {
        AiVisibilityAudit::create(['project_id' => $this->project->id, 'workspace_id' => $this->project->workspace_id, 'crawl_id' => $this->crawl->id,
            'score' => 50, 'breakdown' => [], 'bots' => [], 'llms_txt' => [], 'schema' => ['entity' => null], 'content' => []]);
        $this->fakeProvider(['summary' => 'SEO denetim platformu.', 'pages' => [
            ['url' => 'https://seovy.test/', 'description' => 'Site denetimi ve AI görünürlük analizi'],
            ['url' => 'https://evil.test/', 'description' => 'uydurma'],
        ]]);

        $code = $this->actingAs($this->user)->postJson("/projects/{$this->project->id}/ai-assist/llms-txt")->assertOk()->json('result.code');

        $this->assertStringContainsString('> SEO denetim platformu.', $code);
        $this->assertStringContainsString('- [Seovy](https://seovy.test/): Site denetimi ve AI görünürlük analizi', $code);
        $this->assertStringNotContainsString('evil.test', $code);
    }

    public function test_disabled_without_key_and_scoped_to_project_and_permission(): void
    {
        $finding = $this->finding();
        $other = Project::create(['workspace_id' => $this->project->workspace_id, 'name' => 'B', 'domain' => 'b.test', 'start_url' => 'https://b.test']);

        $this->actingAs($this->user)->postJson("/projects/{$other->id}/ai-assist/findings/{$finding->id}/fix")->assertNotFound();

        $stranger = User::create(['name' => 'S', 'email' => 's@assist.test', 'password' => bcrypt('password123')]);
        $this->actingAs($stranger)->postJson("/projects/{$this->project->id}/ai-assist/findings/{$finding->id}/fix")->assertForbidden();

        config(['ai.api_key' => null]);
        $this->actingAs($this->user)->postJson("/projects/{$this->project->id}/ai-assist/findings/{$finding->id}/fix")
            ->assertStatus(422)->assertJsonPath('success', false);
    }
}
