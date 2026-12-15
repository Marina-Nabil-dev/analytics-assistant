<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\DTOs;

use Bolbol\AnalyticsAssistant\Enums\AnalyticsPeriod;

final readonly class MetricQueryResult
{
    /**
     * @param array<int, array{label: string, value: int|float}> $breakdown
     * @param array<int, array{label: string, locale: string}> $followUpChips
     */
    public function __construct(
        public string $metricKey,
        public string $metricLabel,
        public AnalyticsPeriod $period,
        public string $periodLabel,
        public int|float $value,
        public ?int $previousValue = null,
        public ?float $percentageChange = null,
        public array $breakdown = [],
        public bool $fromSnapshot = false,
        public bool $staleSnapshot = false,
        public ?string $calculatedAtIso = null,
        public array $followUpChips = [],
        public ?string $error = null,
    ) {}
}
