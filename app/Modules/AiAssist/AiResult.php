<?php

namespace App\Modules\AiAssist;

final class AiResult
{
    public function __construct(
        public readonly array $data,
        public readonly int $inputTokens,
        public readonly int $outputTokens,
        public readonly string $model,
    ) {}
}
