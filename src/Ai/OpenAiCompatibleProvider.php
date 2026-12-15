<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Ai;

use Bolbol\AnalyticsAssistant\Contracts\AiProvider;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class OpenAiCompatibleProvider implements AiProvider
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly ?string $apiKey,
        private readonly string $model,
        private readonly int $maxOutputTokens = 600,
    ) {}

    public function providerName(): string
    {
        return 'openai_compatible';
    }

    public function modelName(): string
    {
        return $this->model;
    }

    public function chatJson(string $systemPrompt, array $payload, int $timeoutSeconds = 15): array
    {
        if (blank($this->apiKey)) {
            throw new RuntimeException('AI provider API key is not configured.');
        }

        $response = Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->withToken($this->apiKey)
            ->timeout($timeoutSeconds)
            ->acceptJson()
            ->post('/chat/completions', [
                'model' => $this->model,
                'temperature' => 0.0,
                'max_tokens' => $this->maxOutputTokens,
                'response_format' => ['type' => 'json_object'],
                'messages' => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user', 'content' => json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)],
                ],
            ]);

        $response->throw();

        $json = $response->json();
        $content = (string) data_get($json, 'choices.0.message.content', '');
        $inputTokens = (int) data_get($json, 'usage.prompt_tokens', 0);
        $outputTokens = (int) data_get($json, 'usage.completion_tokens', 0);

        return [
            'content' => $content,
            'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens,
            'estimated_cost' => round((($inputTokens * 0.15) + ($outputTokens * 0.60)) / 1_000_000, 6),
        ];
    }
}
