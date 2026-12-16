<?php

namespace Bolbol\AnalyticsAssistant\Drivers;

use Bolbol\AnalyticsAssistant\Agents\AnalyticsIntentAgent;
use Bolbol\AnalyticsAssistant\Contracts\IntentParserDriver;

class LaravelAiSdkIntentDriver implements IntentParserDriver
{
    public static function isAvailable(): bool
    {
        return interface_exists(\Laravel\Ai\Contracts\Agent::class)
            && trait_exists(\Laravel\Ai\Promptable::class);
    }

    public function parse(string $question, string $schemaManifestJson): array
    {
        $provider = config('analytics-assistant.ai.provider');
        $model = config('analytics-assistant.ai.model');
        $failover = config('analytics-assistant.ai.failover_providers', []);
        $timeout = (int) config('analytics-assistant.ai.timeout', 20);

        $agent = new AnalyticsIntentAgent($schemaManifestJson);

        $promptProviders = ! empty($failover)
            ? array_values(array_filter(array_merge([$provider], $failover)))
            : $provider;

        $response = $agent->prompt(
            prompt: $question,
            provider: $promptProviders,
            model: $model,
            timeout: $timeout,
        );

        return $response->toArray();
    }
}
