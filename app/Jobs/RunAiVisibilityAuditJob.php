<?php

namespace App\Jobs;

use App\Models\Crawl;
use App\Modules\AiSeo\AiVisibilityAuditor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RunAiVisibilityAuditJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public int $tries = 1;

    public function __construct(public Crawl $crawl) {}

    public function handle(AiVisibilityAuditor $auditor): void
    {
        $auditor->audit($this->crawl);
    }
}
