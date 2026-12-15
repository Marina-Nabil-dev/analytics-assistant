<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Enums;

enum AnalyticsSource: string
{
    case DATABASE = 'database';
    case EXCEL = 'excel';
}
