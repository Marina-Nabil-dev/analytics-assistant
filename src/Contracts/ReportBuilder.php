<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Contracts;

use Bolbol\AnalyticsAssistant\DTOs\AnalyticsIntent;
use Bolbol\AnalyticsAssistant\DTOs\MetricQueryResult;
use Bolbol\AnalyticsAssistant\DTOs\ReportPayload;

interface ReportBuilder
{
    /**
     * @param array<int, MetricQueryResult> $results
     * @param array<string, mixed> $meta
     */
    public function build(AnalyticsIntent $intent, array $results, array $meta = []): ReportPayload;
}
