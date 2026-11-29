<?php

namespace App\Models;

use App\Traits\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class AiUsageLog extends Model
{
    use BelongsToWorkspace;

    protected $fillable = [
        'workspace_id',
        'project_id',
        'user_id',
        'feature',
        'model',
        'status',
        'reserved_tokens',
        'input_tokens',
        'output_tokens',
        'cost_usd',
        'error',
    ];

    protected $casts = [
        'reserved_tokens' => 'integer',
        'input_tokens' => 'integer',
        'output_tokens' => 'integer',
        'cost_usd' => 'float',
    ];
}
