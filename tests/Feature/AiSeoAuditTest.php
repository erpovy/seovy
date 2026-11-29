<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AiSeoAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_ai_audit_refuses_internal_hosts_instead_of_fetching_them(): void
    {
        $user = User::create(['name' => 'Owner', 'email' => 'owner@ai.test', 'password' => bcrypt('password123')]);
        $workspace = Workspace::create(['name' => 'WS', 'slug' => 'ws-ai', 'owner_id' => $user->id]);
        $workspace->users()->attach($user->id, ['role' => 'owner']);
        $user->update(['current_workspace_id' => $workspace->id]);

        $project = Project::create([
            'workspace_id' => $workspace->id,
            'name' => 'Internal',
            'domain' => '127.0.0.1',
            'start_url' => 'http://127.0.0.1',
        ]);

        // SafeHttpClient rejects loopback before any connection, so nothing is fetched and bots stay unknown
        $this->actingAs($user)->get("/projects/{$project->id}/ai-seo")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('AiSeo/Show')
                ->where('robotsFound', false)
                ->where('llmsTxtFound', false)
                ->where('aiBots.GPTBot.status', 'unknown'));
    }
}
