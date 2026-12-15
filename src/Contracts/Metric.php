<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Contracts;

interface Metric
{
    public function key(): string;

    public function label(string $locale = 'en'): string;

    public function description(string $locale = 'en'): string;

    /** @return array<int, string> */
    public function supportedSources(): array;

    public function dateColumn(): string;

    /** @return array<int, string> */
    public function supportedFilters(): array;

    /** @return array<int, string> */
    public function supportedGroupings(): array;

    public function cacheTtlSeconds(string $periodType): int;

    public function supportsSnapshotFreezing(): bool;

    public function version(): int;
}
