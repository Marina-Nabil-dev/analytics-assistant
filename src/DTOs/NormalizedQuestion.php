<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\DTOs;

final readonly class NormalizedQuestion
{
    public function __construct(
        public string $original,
        public string $normalized,
        public string $detectedLocale,
    ) {}
}
