<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Contracts;

interface AiProvider
{
    public function providerName(): string;

    public function modelName(): string;

    /**
     * @param array<string, mixed> $payload
     * @return array{
     *     content: string,
     *     input_tokens: int,
     *     output_tokens: int,
     *     estimated_cost: float
     * }
     */
    public function chatJson(string $systemPrompt, array $payload, int $timeoutSeconds = 15): array;
}
