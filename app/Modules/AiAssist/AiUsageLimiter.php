<?php

namespace App\Modules\AiAssist;

use App\Models\AiUsageLog;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;

/**
 * Monthly per-workspace token budget. A request reserves its worst-case tokens under a workspace row lock
 * before calling the provider, so concurrent requests cannot overshoot; the reservation is settled with real usage afterwards.
 */
class AiUsageLimiter
{
    public function limit(Workspace $workspace): int
    {
        $planLimit = $workspace->subscription?->getLimits()['ai_tokens_monthly'] ?? null;

        return (int) ($planLimit ?? config('ai.monthly_token_limit'));
    }

    public function used(Workspace $workspace): int
    {
        // Pending rows count by their reservation, settled rows by real usage
        return (int) AiUsageLog::withoutGlobalScopes()
            ->where('workspace_id', $workspace->id)
            ->where('created_at', '>=', now()->startOfMonth())
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'pending' THEN reserved_tokens ELSE input_tokens + output_tokens END), 0) as used")
            ->value('used');
    }

    public function remaining(Workspace $workspace): int
    {
        return max(0, $this->limit($workspace) - $this->used($workspace));
    }

    /**
     * @throws AiAssistException when the reservation does not fit this month's budget
     */
    public function reserve(Workspace $workspace, ?int $projectId, ?int $userId, string $feature, int $tokens): AiUsageLog
    {
        return DB::transaction(function () use ($workspace, $projectId, $userId, $feature, $tokens) {
            Workspace::whereKey($workspace->id)->lockForUpdate()->first();
            $remaining = $this->remaining($workspace);
            if ($tokens > $remaining) {
                throw new AiAssistException("Bu ayki AI kotası yetersiz (kalan: {$remaining} token, bu işlem en fazla {$tokens} token kullanabilir).");
            }

            return AiUsageLog::create([
                'workspace_id' => $workspace->id,
                'project_id' => $projectId,
                'user_id' => $userId,
                'feature' => $feature,
                'status' => 'pending',
                'reserved_tokens' => $tokens,
            ]);
        });
    }

    public function settle(AiUsageLog $log, ?AiResult $result, ?string $error = null): void
    {
        $input = $result?->inputTokens ?? 0;
        $output = $result?->outputTokens ?? 0;
        $log->update([
            'status' => $result ? 'ok' : 'failed',
            'model' => $result?->model,
            'reserved_tokens' => 0,
            'input_tokens' => $input,
            'output_tokens' => $output,
            'cost_usd' => ($input * config('ai.price_input_per_mtok') + $output * config('ai.price_output_per_mtok')) / 1_000_000,
            'error' => $error ? mb_substr($error, 0, 300) : null,
        ]);
    }
}
