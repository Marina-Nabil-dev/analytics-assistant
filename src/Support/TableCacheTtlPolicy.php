<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Support;

use Bolbol\AnalyticsAssistant\Enums\AnalyticsCacheTtl;

final class TableCacheTtlPolicy
{
    /** @var array<string, AnalyticsCacheTtl> */
    private array $tableTtls;

    /**
     * @param array<string, AnalyticsCacheTtl|int> $customTableTtls
     */
    public function __construct(
        array $customTableTtls = [],
        private readonly AnalyticsCacheTtl $defaultTtl = AnalyticsCacheTtl::DAILY,
    ) {
        $defaults = [
            'products' => AnalyticsCacheTtl::HOURLY,
            'ads' => AnalyticsCacheTtl::HOURLY,
            'published_ads' => AnalyticsCacheTtl::HOURLY,
            'transactions' => AnalyticsCacheTtl::EVERY_2_DAYS,
            'dealer_subscriptions' => AnalyticsCacheTtl::DAILY,
            'promotion_requests' => AnalyticsCacheTtl::EVERY_6_HOURS,
            'reservations' => AnalyticsCacheTtl::EVERY_6_HOURS,
        ];

        foreach ($customTableTtls as $table => $ttl) {
            $tableName = strtolower(trim((string) $table));
            if ($tableName === '') {
                continue;
            }

            if ($ttl instanceof AnalyticsCacheTtl) {
                $defaults[$tableName] = $ttl;
            } elseif (is_int($ttl) && $ttl > 0) {
                $defaults[$tableName] = AnalyticsCacheTtl::tryFrom($ttl) ?? $this->defaultTtl;
            }
        }

        $this->tableTtls = $defaults;
    }

    public function ttlForTable(string $tableName): AnalyticsCacheTtl
    {
        $cleanTable = strtolower(trim($tableName));
        $shortTable = str_contains($cleanTable, '.') ? explode('.', $cleanTable)[1] : $cleanTable;

        return $this->tableTtls[$shortTable] ?? $this->defaultTtl;
    }

    public function secondsForTable(string $tableName): int
    {
        return $this->ttlForTable($tableName)->seconds();
    }
}
