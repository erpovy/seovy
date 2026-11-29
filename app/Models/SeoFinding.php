<?php

namespace App\Models;

use App\Modules\Analyzer\RulePriority;
use App\Traits\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SeoFinding extends Model
{
    use BelongsToWorkspace, HasFactory;

    protected $fillable = [
        'crawl_id',
        'project_id',
        'workspace_id',
        'crawled_page_id',
        'rule_code',
        'category',
        'severity',
        'title',
        'description',
        'evidence',
        'recommendation',
        'impact',
        'effort',
    ];

    protected $casts = [
        'evidence' => 'array',
        'impact' => 'integer',
        'effort' => 'integer',
    ];

    protected static function booted(): void
    {
        // Every creation path (page rules, site-wide rules, unreachable pages) gets a priority from one catalog
        static::creating(function (SeoFinding $finding) {
            $priority = RulePriority::for($finding->rule_code, $finding->severity);
            $finding->impact ??= $priority['impact'];
            $finding->effort ??= $priority['effort'];
        });
    }

    public function crawl(): BelongsTo
    {
        return $this->belongsTo(Crawl::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(CrawledPage::class, 'crawled_page_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(SeoTask::class);
    }
}
