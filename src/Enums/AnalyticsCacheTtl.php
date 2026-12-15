<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Enums;

enum AnalyticsCacheTtl: int
{
    case EVERY_15_MINUTES = 900;
    case EVERY_30_MINUTES = 1800;
    case HOURLY = 3600;
    case EVERY_6_HOURS = 21600;
    case DAILY = 86400;
    case EVERY_2_DAYS = 172800;
    case WEEKLY = 604800;

    public function seconds(): int
    {
        return $this->value;
    }
}
