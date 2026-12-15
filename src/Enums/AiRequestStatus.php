<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Enums;

enum AiRequestStatus: string
{
    case SUCCESS = 'success';
    case FAILED = 'failed';
    case RATE_LIMITED = 'rate_limited';
    case BUDGET_EXHAUSTED = 'budget_exhausted';
    case INVALID_SCHEMA = 'invalid_schema';
    case DISABLED = 'disabled';
}
