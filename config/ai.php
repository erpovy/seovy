<?php

return [
    // Only 'claude' is implemented; other providers plug in through App\Modules\AiAssist\AiProvider
    'provider' => env('AI_PROVIDER', 'claude') ?: 'claude',
    'api_key' => env('AI_API_KEY') ?: env('ANTHROPIC_API_KEY'),
    'model' => env('AI_MODEL', 'claude-opus-5-5'),
    'effort' => env('AI_EFFORT', 'medium'),

    // Per-workspace monthly token budget (input + output). A plan can override it with an 'ai_tokens_monthly' limit.
    'monthly_token_limit' => (int) env('AI_MONTHLY_TOKEN_LIMIT', 200000),

    // USD per 1M tokens, for the usage log's cost estimate (claude-opus-5-5 list price)
    'price_input_per_mtok' => (float) env('AI_PRICE_INPUT_PER_MTOK', 4.0),
    'price_output_per_mtok' => (float) env('AI_PRICE_OUTPUT_PER_MTOK', 20.0),
];
