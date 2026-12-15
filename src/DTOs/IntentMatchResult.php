<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\DTOs;

use Bolbol\AnalyticsAssistant\Enums\AnalyticsReportType;

final readonly class IntentMatchResult
{
    /** @param array<int, string> $matchedPeriods */
    public function __construct(
        public string $intentKey,
        public string $metricKey,
        public AnalyticsReportType $reportType,
        public float $confidence,
        public string $strategy,
        public array $matchedPeriods = [],
    ) {}
}
