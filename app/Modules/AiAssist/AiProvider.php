<?php

namespace App\Modules\AiAssist;

interface AiProvider
{
    /**
     * Ask the model for a JSON object matching $schema.
     *
     * @throws AiAssistException when the provider refuses, fails, or returns no valid JSON
     */
    public function generateJson(string $system, string $prompt, array $schema, int $maxTokens): AiResult;
}
