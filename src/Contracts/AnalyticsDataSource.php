<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Contracts;

use Bolbol\AnalyticsAssistant\DTOs\DateRange;
use Bolbol\AnalyticsAssistant\DTOs\MetricQueryResult;

interface AnalyticsDataSource
{
    public function sourceKey(): string;

    /**
     * @param array<string, mixed> $filters
     * @param array<string, mixed> $context
     */
    public function execute(
        Metric $metric,
        DateRange $range,
        array $filters = [],
        ?string $groupBy = null,
        ?string $sort = null,
        ?int $limit = null,
        array $context = []
    ): MetricQueryResult;
}
