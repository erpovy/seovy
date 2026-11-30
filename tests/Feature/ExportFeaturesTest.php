<?php

namespace Tests\Feature;

use App\Models\Keyword;
use App\Models\Project;
use App\Models\Report;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExportFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private function owner(string $slug): array
    {
        $user = User::create(['name' => $slug, 'email' => "{$slug}@example.com", 'password' => bcrypt('password123')]);
        $workspace = Workspace::create(['name' => $slug, 'slug' => $slug, 'owner_id' => $user->id]);
        $workspace->users()->attach($user->id, ['role' => 'owner']);
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();
        $project = Project::create(['workspace_id' => $workspace->id, 'name' => $slug, 'domain' => "{$slug}.test", 'start_url' => "https://{$slug}.test"]);

        return [$user, $workspace, $project];
    }

    private function report(Project $project): Report
    {
        $path = "reports/{$project->domain}.pdf";
        Storage::disk('local')->put($path, '%PDF-1.4 dummy');

        return Report::create([
            'workspace_id' => $project->workspace_id,
            'project_id' => $project->id,
            'title' => 'Audit',
            'type' => 'technical_seo',
            'format' => 'pdf',
            'file_path' => $path,
            'status' => 'completed',
        ]);
    }

    public function test_report_cannot_be_fetched_through_another_project_url(): void
    {
        Storage::fake('local');
        [$attacker, , $attackerProject] = $this->owner('attacker');
        [, , $victimProject] = $this->owner('victim');
        $victimReport = $this->report($victimProject);

        $this->actingAs($attacker)->get("/projects/{$attackerProject->id}/reports/{$victimReport->id}/download")->assertNotFound();
        $this->actingAs($attacker)->get("/projects/{$attackerProject->id}/reports/{$victimReport->id}/view")->assertNotFound();
    }

    public function test_report_can_be_viewed_inline_by_its_project_member(): void
    {
        Storage::fake('local');
        [$user, , $project] = $this->owner('viewer');
        $report = $this->report($project);

        $response = $this->actingAs($user)->get("/projects/{$project->id}/reports/{$report->id}/view");

        $response->assertOk();
        $this->assertStringStartsWith('inline', $response->headers->get('Content-Disposition'));
    }

    public function test_workspace_export_is_served_as_json(): void
    {
        [$user, $workspace] = $this->owner('exporter');

        $response = $this->actingAs($user)->get("/workspaces/{$workspace->id}/export");

        $response->assertOk();
        $this->assertStringStartsWith('application/json', $response->headers->get('Content-Type'));
    }

    public function test_keyword_import_reads_semicolon_separated_excel_csv(): void
    {
        [$user, , $project] = $this->owner('importer');
        $csv = UploadedFile::fake()->createWithContent('keywords.csv', "\xEF\xBB\xBFkeyword;position;volume\nseo aracı;3;1200\nsite denetimi;7;800\n");

        $this->actingAs($user)->post("/projects/{$project->id}/keywords/import-csv", ['file' => $csv])->assertRedirect();

        $this->assertSame(['seo aracı', 'site denetimi'], Keyword::where('project_id', $project->id)->orderBy('keyword')->pluck('keyword')->all());
        $this->assertSame(3, Keyword::where('keyword', 'seo aracı')->value('current_position'));
    }
}
