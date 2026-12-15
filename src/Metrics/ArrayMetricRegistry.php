<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Metrics;

use Bolbol\AnalyticsAssistant\Contracts\Metric;
use Bolbol\AnalyticsAssistant\Contracts\MetricRegistry;
use InvalidArgumentException;

final class ArrayMetricRegistry implements MetricRegistry
{
    /** @var array<string, Metric> */
    private array $metrics = [];

    /** @param array<int, Metric> $initialMetrics */
    public function __construct(array $initialMetrics = [])
    {
        foreach ($initialMetrics as $metric) {
            $this->register($metric);
        }
    }

    public function register(Metric $metric): void
    {
        $this->metrics[$metric->key()] = $metric;
    }

    public function get(string $key): Metric
    {
        if (!isset($this->metrics[$key])) {
            throw new InvalidArgumentException("Metric [{$key}] is not registered.");
        }

        return $this->metrics[$key];
    }

    public function has(string $key): bool
    {
        return isset($this->metrics[$key]);
    }

    /** @return array<string, Metric> */
    public function all(): array
    {
        return $this->metrics;
    }
}
