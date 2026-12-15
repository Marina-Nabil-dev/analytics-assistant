<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Contracts;

use Bolbol\AnalyticsAssistant\DTOs\NormalizedQuestion;

interface TextNormalizer
{
    public function normalize(string $question): NormalizedQuestion;
}
