<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Enums;

enum AnalyticsRunStatus: string
{
    case PENDING = 'pending';
    case COMPLETED = 'completed';
    case PARTIAL = 'partial';
    case CLARIFICATION_REQUIRED = 'clarification_required';
    case FAILED = 'failed';
}
