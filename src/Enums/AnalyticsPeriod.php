<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Enums;

enum AnalyticsPeriod: string
{
    case TODAY = 'today';
    case YESTERDAY = 'yesterday';
    case CURRENT_WEEK = 'current_week';
    case PREVIOUS_WEEK = 'previous_week';
    case CURRENT_MONTH = 'current_month';
    case MONTH_TO_DATE = 'month_to_date';
    case PREVIOUS_MONTH = 'previous_month';
    case CURRENT_QUARTER = 'current_quarter';
    case PREVIOUS_QUARTER = 'previous_quarter';
    case CURRENT_YEAR = 'current_year';
    case YEAR_TO_DATE = 'year_to_date';
    case PREVIOUS_YEAR = 'previous_year';
    case LAST_7_DAYS = 'last_7_days';
    case LAST_30_DAYS = 'last_30_days';
    case CUSTOM_DATE_RANGE = 'custom_date_range';
}
