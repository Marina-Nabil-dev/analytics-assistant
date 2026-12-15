<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Contracts;

interface MetricRegistry
{
    public function register(Metric $metric): void;

    public function get(string $key): Metric;

    public function has(string $key): bool;

    /** @return array<string, Metric> */
    public function all(): array;
}
