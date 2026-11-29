<?php

namespace App\Models;

use App\Traits\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiVisibilityAudit extends Model
{
    use BelongsToWorkspace;

    protected $fillable = [
        'project_id',
        'workspace_id',
        'crawl_id',
        'score',
        'breakdown',
        'bots',
        'llms_txt',
        'schema',
        'content',
    ];

    protected $casts = [
        'score' => 'integer',
        'breakdown' => 'array',
        'bots' => 'array',
        'llms_txt' => 'array',
        'schema' => 'array',
        'content' => 'array',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function crawl(): BelongsTo
    {
        return $this->belongsTo(Crawl::class);
    }
}
