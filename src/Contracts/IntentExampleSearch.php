<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Contracts;

use Bolbol\AnalyticsAssistant\DTOs\IntentMatchResult;
use Bolbol\AnalyticsAssistant\DTOs\NormalizedQuestion;

interface IntentExampleSearch
{
    public function match(NormalizedQuestion $question): ?IntentMatchResult;
}
