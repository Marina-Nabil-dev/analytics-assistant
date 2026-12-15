<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\DTOs;

final readonly class ReportPayload
{
    /**
     * @param array<int, MetricQueryResult> $items
     * @param array<int, string> $clarificationChoices
     */
    public function __construct(
        public string $locale,
        public string $direction,
        public string $headline,
        public array $items,
        public bool $clarificationRequired = false,
        public ?string $clarificationPrompt = null,
        public array $clarificationChoices = [],
        public ?string $lastUpdatedAt = null,
        public bool $hasStaleData = false,
        public bool $partialFailure = false,
    ) {}
}
