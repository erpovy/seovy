<?php

namespace Tests\Unit;

use Anthropic\Client;
use App\Modules\AiAssist\AiAssistException;
use App\Modules\AiAssist\ClaudeProvider;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ClaudeProviderTest extends TestCase
{
    private array $history = [];

    private function provider(Response ...$responses): ClaudeProvider
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));
        $client = new Client(apiKey: 'test-key', requestOptions: ['transporter' => new GuzzleClient(['handler' => $stack]), 'maxRetries' => 0]);

        return new ClaudeProvider($client, 'claude-opus-5-5', 'medium');
    }

    private function message(string $stopReason, string $text): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5',
            'content' => [['type' => 'text', 'text' => $text]],
            'stop_reason' => $stopReason, 'stop_sequence' => null,
            'usage' => ['input_tokens' => 120, 'output_tokens' => 40],
        ]));
    }

    public function test_sends_structured_output_request_with_fallback_and_parses_json(): void
    {
        $result = $this->provider($this->message('end_turn', '{"candidates":["A"],"rationale":"B"}'))
            ->generateJson('system text', 'prompt text', ['type' => 'object'], 4000);

        $this->assertSame(['candidates' => ['A'], 'rationale' => 'B'], $result->data);
        $this->assertSame([120, 40, 'claude-opus-5-5'], [$result->inputTokens, $result->outputTokens, $result->model]);

        $request = $this->history[0]['request'];
        $body = json_decode((string) $request->getBody(), true);
        $this->assertStringContainsString('server-side-fallback-2026-07-01', $request->getHeaderLine('anthropic-beta'));
        $this->assertSame('default', $body['fallbacks']);
        $this->assertSame(['type' => 'json_schema', 'schema' => ['type' => 'object']], $body['output_config']['format']);
        $this->assertSame('medium', $body['output_config']['effort']);
        $this->assertSame(['claude-opus-5-5', 4000, 'system text'], [$body['model'], $body['max_tokens'], $body['system']]);
    }

    public function test_refusal_and_truncation_become_user_safe_errors(): void
    {
        try {
            $this->provider($this->message('refusal', ''))->generateJson('s', 'p', ['type' => 'object'], 100);
            $this->fail('refusal must throw');
        } catch (AiAssistException $e) {
            $this->assertStringContainsString('reddetti', $e->getMessage());
        }

        $this->expectException(AiAssistException::class);
        $this->provider($this->message('max_tokens', '{"cand'))->generateJson('s', 'p', ['type' => 'object'], 100);
    }

    public function test_rate_limit_maps_to_retry_later_message(): void
    {
        Log::spy();
        $this->expectExceptionMessage('yoğun');
        $this->provider(new Response(429, ['Content-Type' => 'application/json'], json_encode(['type' => 'error', 'error' => ['type' => 'rate_limit_error', 'message' => 'slow down']])))
            ->generateJson('s', 'p', ['type' => 'object'], 100);
    }
}
