<?php

namespace Bolbol\AnalyticsAssistant\Drivers;

use Bolbol\AnalyticsAssistant\Agents\AnalyticsIntentAgent;
use Bolbol\AnalyticsAssistant\Contracts\IntentParserDriver;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class HttpStructuredIntentDriver implements IntentParserDriver
{
    public function parse(string $question, string $schemaManifestJson): array
    {
        $provider = strtolower((string) config('analytics-assistant.ai.provider', 'gemini'));
        $model = (string) config('analytics-assistant.ai.model', 'gemini-2.5-flash');
        $apiKey = (string) config('analytics-assistant.ai.api_key', '');
        $timeout = (int) config('analytics-assistant.ai.timeout', 20);

        if ($apiKey === '') {
            throw new RuntimeException('ANALYTICS_ASSISTANT_AI_API_KEY (or GEMINI_API_KEY / OPENAI_API_KEY) is not configured.');
        }

        $systemPrompt = AnalyticsIntentAgent::buildSystemPrompt($schemaManifestJson);

        return match ($provider) {
            'openai', 'openrouter', 'groq' => $this->callOpenAiCompatible($provider, $model, $apiKey, $timeout, $systemPrompt, $question),
            default => $this->callGemini($model, $apiKey, $timeout, $systemPrompt, $question),
        };
    }

    /**
     * @return array<string, mixed>
     */
    protected function callGemini(string $model, string $apiKey, int $timeout, string $systemPrompt, string $question): array
    {
        $baseUrl = rtrim((string) (config('analytics-assistant.ai.base_url') ?: 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $url = "{$baseUrl}/models/{$model}:generateContent?key={$apiKey}";

        $payload = [
            'systemInstruction' => [
                'parts' => [['text' => $systemPrompt]],
            ],
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [['text' => $question]],
                ],
            ],
            'generationConfig' => [
                'temperature' => 0.0,
                'responseMimeType' => 'application/json',
                'responseSchema' => $this->jsonSchema(),
            ],
        ];

        $response = Http::timeout($timeout)
            ->acceptJson()
            ->post($url, $payload)
            ->throw()
            ->json();

        $rawText = $response['candidates'][0]['content']['parts'][0]['text'] ?? '{}';

        return $this->decodeJson($rawText);
    }

    /**
     * @return array<string, mixed>
     */
    protected function callOpenAiCompatible(string $provider, string $model, string $apiKey, int $timeout, string $systemPrompt, string $question): array
    {
        $defaultBase = match ($provider) {
            'openrouter' => 'https://openrouter.ai/api/v1',
            'groq' => 'https://api.groq.com/openai/v1',
            default => 'https://api.openai.com/v1',
        };

        $baseUrl = rtrim((string) (config('analytics-assistant.ai.base_url') ?: $defaultBase), '/');

        $payload = [
            'model' => $model,
            'temperature' => 0,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $question],
            ],
            'response_format' => [
                'type' => 'json_schema',
                'json_schema' => [
                    'name' => 'analytics_query_intent',
                    'strict' => true,
                    'schema' => $this->jsonSchema(),
                ],
            ],
        ];

        $response = Http::timeout($timeout)
            ->withToken($apiKey)
            ->acceptJson()
            ->post("{$baseUrl}/chat/completions", $payload)
            ->throw()
            ->json();

        $rawText = $response['choices'][0]['message']['content'] ?? '{}';

        return $this->decodeJson($rawText);
    }

    /**
     * @return array<string, mixed>
     */
    protected function jsonSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'status' => [
                    'type' => 'string',
                    'enum' => ['resolved', 'ambiguous', 'out_of_scope'],
                ],
                'table' => [
                    'type' => 'string',
                ],
                'scopes' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                ],
                'conditions' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'column' => ['type' => 'string'],
                            'operator' => [
                                'type' => 'string',
                                'enum' => ['=', '!=', '>', '>=', '<', '<='],
                            ],
                            'value' => ['type' => 'string'],
                        ],
                        'required' => ['column', 'operator', 'value'],
                    ],
                ],
                'time_window' => [
                    'type' => 'string',
                    'enum' => ['today', 'this_week', 'last_7_days', 'last_30_days', 'all'],
                ],
                'clarification_tables' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                ],
            ],
            'required' => ['status', 'time_window'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function decodeJson(string $raw): array
    {
        $decoded = json_decode(trim($raw), true);

        return is_array($decoded) ? $decoded : ['status' => 'out_of_scope', 'time_window' => 'all'];
    }
}
