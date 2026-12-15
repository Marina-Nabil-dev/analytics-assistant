<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\DTOs;

use Bolbol\AnalyticsAssistant\Enums\AnalyticsReportType;
use Bolbol\AnalyticsAssistant\Enums\AnalyticsSource;

final readonly class AnalyticsIntent
{
    /**
     * @param array<int, string> $metrics
     * @param array<int, string> $periods
     * @param array<string, mixed> $filters
     * @param array<int, string> $clarificationChoices
     */
    public function __construct(
        public string $locale,
        public AnalyticsReportType $report,
        public AnalyticsSource $source,
        public array $metrics,
        public array $periods,
        public array $filters = [],
        public ?string $groupBy = null,
        public ?string $sort = null,
        public ?int $limit = null,
        public float $confidence = 0.0,
        public bool $clarificationRequired = false,
        public ?string $clarificationPrompt = null,
        public array $clarificationChoices = [],
        public ?string $matchedVia = null,
        public ?int $importId = null,
        public ?string $customStart = null,
        public ?string $customEnd = null,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'locale' => $this->locale,
            'report' => $this->report->value,
            'source' => $this->source->value,
            'metrics' => $this->metrics,
            'periods' => $this->periods,
            'filters' => $this->filters,
            'group_by' => $this->groupBy,
            'sort' => $this->sort,
            'limit' => $this->limit,
            'confidence' => $this->confidence,
            'clarification_required' => $this->clarificationRequired,
            'clarification_prompt' => $this->clarificationPrompt,
            'clarification_choices' => $this->clarificationChoices,
            'matched_via' => $this->matchedVia,
            'import_id' => $this->importId,
            'custom_start' => $this->customStart,
            'custom_end' => $this->customEnd,
        ];
    }
}
