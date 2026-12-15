<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Enums;

enum AnalyticsAggregation: string
{
    case COUNT = 'count';
    case DISTINCT_COUNT = 'distinct_count';
    case SUM = 'sum';
    case AVG = 'avg';
    case MIN = 'min';
    case MAX = 'max';
}
