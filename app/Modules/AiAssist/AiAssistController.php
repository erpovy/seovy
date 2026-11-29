<?php

namespace App\Modules\AiAssist;

use App\Http\Controllers\Controller;
use App\Models\CrawledPage;
use App\Models\Project;
use App\Models\SeoFinding;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Returns AI drafts as previews. The user reviews and applies them on their own site; nothing is written back automatically.
 */
class AiAssistController extends Controller
{
    public function __construct(private readonly AiUsageLimiter $limiter) {}

    public function findingFix(Request $request, Project $project, SeoFinding $finding): JsonResponse
    {
        abort_unless($finding->project_id === $project->id, 404);

        return $this->respond($request, $project, fn (AiAssistService $ai) => $ai->findingFix($finding, $request->user()));
    }

    public function pageFaq(Request $request, Project $project, CrawledPage $page): JsonResponse
    {
        abort_unless($page->project_id === $project->id, 404);

        return $this->respond($request, $project, fn (AiAssistService $ai) => $ai->pageFaq($page, $request->user()));
    }

    public function llmsDescriptions(Request $request, Project $project): JsonResponse
    {
        return $this->respond($request, $project, fn (AiAssistService $ai) => $ai->llmsDescriptions($project, $request->user()));
    }

    public function organizationSchema(Request $request, Project $project): JsonResponse
    {
        return $this->respond($request, $project, fn (AiAssistService $ai) => $ai->organizationSchema($project, $request->user()));
    }

    private function respond(Request $request, Project $project, callable $feature): JsonResponse
    {
        Gate::authorize('update', $project);
        if (! config('ai.api_key')) {
            return response()->json(['success' => false, 'message' => 'AI önerileri yapılandırılmamış (AI_API_KEY eksik).'], 422);
        }

        try {
            $result = $feature(app(AiAssistService::class));
        } catch (AiAssistException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'result' => $result,
            'remaining_tokens' => $this->limiter->remaining($project->workspace),
        ]);
    }
}
