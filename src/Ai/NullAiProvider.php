<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Ai;

use Bolbol\AnalyticsAssistant\Contracts\AiProvider;
use RuntimeException;

final class NullAiProvider implements AiProvider
{
    public function providerName(): string
    {
        return 'null';
    }

    public function modelName(): string
    {
        return 'none';
    }

    public function chatJson(string $systemPrompt, array $payload, int $timeoutSeconds = 15): array
    {
        throw new RuntimeException('AI provider is disabled.');
    }
}
