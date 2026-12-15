<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Enums;

enum AnalyticsReportType: string
{
    case SINGLE_METRIC = 'single_metric';
    case MULTI_METRIC = 'multi_metric';
    case PERIOD_COMPARISON = 'period_comparison';
    case GROUPED_BREAKDOWN = 'grouped_breakdown';
    case TOP_N = 'top_n';
}
