<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Support;

final class MetricKeyBuilder
{
    /**
     * Builds a canonical metric_key starting with the DB table name
     * followed by underscore-separated sorted filter/scope tokens.
     *
     * Example: table="ads", tokens=["published", "used"] => "ads_published_used"
     *
     * @param array<int|string, mixed> $tokensOrFilters
     */
    public static function build(string $table, array $tokensOrFilters = []): string
    {
        $cleanTable = self::sanitizeToken($table);

        if ($tokensOrFilters === []) {
            return $cleanTable;
        }

        ksort($tokensOrFilters);

        $tokens = [];
        foreach ($tokensOrFilters as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            if (is_int($key)) {
                $tokens[] = self::sanitizeToken((string) $value);
                continue;
            }

            if (is_bool($value)) {
                if ($value === true) {
                    $tokens[] = self::sanitizeToken((string) $key);
                }
                continue;
            }

            if (is_array($value)) {
                $sub = array_map(static fn ($item): string => self::sanitizeToken((string) $item), $value);
                sort($sub);
                $tokens = array_merge($tokens, array_filter($sub));
                continue;
            }

            $tokens[] = self::sanitizeToken((string) $value);
        }

        $tokens = array_values(array_filter(array_unique($tokens)));

        return $tokens === []
            ? $cleanTable
            : $cleanTable . '_' . implode('_', $tokens);
    }

    public static function sanitizeToken(string $value): string
    {
        $normalized = strtolower(trim($value));
        $normalized = preg_replace('/[^a-z0-9]+/', '_', $normalized) ?? '';

        return trim($normalized, '_');
    }
}
