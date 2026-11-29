<?php

namespace App\Modules\AiAssist;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\RateLimitException;
use Illuminate\Support\Facades\Log;

/**
 * Claude via the official Anthropic PHP SDK, with structured outputs (JSON schema) and
 * server-side fallback: if the model declines a request for policy reasons, the API retries it on its default fallback model.
 */
class ClaudeProvider implements AiProvider
{
    private const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    public function __construct(
        private readonly Client $client,
        private readonly string $model,
        private readonly string $effort = 'medium',
    ) {}

    public function generateJson(string $system, string $prompt, array $schema, int $maxTokens): AiResult
    {
        try {
            $message = $this->client->beta->messages->create(
                maxTokens: $maxTokens,
                messages: [['role' => 'user', 'content' => $prompt]],
                model: $this->model,
                system: $system,
                outputConfig: [
                    'effort' => $this->effort,
                    'format' => ['type' => 'json_schema', 'schema' => $schema],
                ],
                fallbacks: 'default',
                betas: [self::FALLBACK_BETA],
            );
        } catch (RateLimitException $e) {
            throw $this->fail('AI sağlayıcısı şu an yoğun, lütfen biraz sonra tekrar deneyin.', $e);
        } catch (AuthenticationException $e) {
            throw $this->fail('AI API anahtarı geçersiz; yöneticinize başvurun.', $e);
        } catch (APIStatusException $e) {
            throw $this->fail('AI sağlayıcısı isteği işleyemedi.', $e);
        } catch (APIConnectionException $e) {
            throw $this->fail('AI sağlayıcısına bağlanılamadı.', $e);
        }

        if ($message->stopReason === 'refusal') {
            throw new AiAssistException('AI bu içerik için öneri üretmeyi reddetti.');
        }
        if ($message->stopReason === 'max_tokens') {
            throw new AiAssistException('AI cevabı yarım kaldı; daha kısa bir içerikle tekrar deneyin.');
        }

        $data = null;
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $data = json_decode($block->text, true);
                break;
            }
        }
        if (! is_array($data)) {
            throw new AiAssistException('AI geçerli bir cevap döndürmedi.');
        }

        return new AiResult($data, $message->usage->inputTokens, $message->usage->outputTokens, (string) $message->model);
    }

    private function fail(string $userMessage, \Throwable $e): AiAssistException
    {
        Log::warning('Claude request failed', ['error' => $e->getMessage(), 'class' => $e::class]);

        return new AiAssistException($userMessage, 0, $e);
    }
}
