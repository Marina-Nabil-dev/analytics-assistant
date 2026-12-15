<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\DTOs;

use Bolbol\AnalyticsAssistant\Enums\AnalyticsPeriod;
use Carbon\CarbonImmutable;

final readonly class DateRange
{
    public function __construct(
        public AnalyticsPeriod $period,
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        public string $timezone,
        public bool $isDateOnly = false,
    ) {}
}
