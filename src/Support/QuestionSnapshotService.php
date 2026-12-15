<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Support;

use Bolbol\AnalyticsAssistant\Enums\AnalyticsPeriod;
use Bolbol\AnalyticsAssistant\Normalizers\ArabicTextNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class QuestionSnapshotService
{
    public function __construct(
        private readonly GenericQueryApplier $queryApplier,
        private readonly ArabicTextNormalizer $normalizer,
    ) {}

    /**
     * Resolves a question against the single `analytics_question_snapshots` table.
     * Creates or updates one single record per normalized question with today, 7-day, and 30-day counts.
     *
     * @param array<int, string> $scopes
     * @param array<string, mixed> $filters
     * @param array<string, mixed> $extraPayload
     * @return array<string, mixed>
     */
    public function ask(
        string $question,
        string $tableName,
        AnalyticsPeriod $requestedPeriod = AnalyticsPeriod::TODAY,
        array $scopes = [],
        array $filters = [],
        array $extraPayload = [],
        bool $forceRefresh = false,
    ): array {
        $normalized = $this->normalizer->normalize($question);
        $metricKey = MetricKeyBuilder::build($tableName, array_merge($scopes, $filters));

        $canonicalSignature = json_encode([
            'q' => $normalized,
            'table' => $tableName,
            'metric_key' => $metricKey,
            'scopes' => $scopes,
            'filters' => $filters,
        ], JSON_UNESCAPED_UNICODE) ?: $normalized;

        $questionHash = hash('sha256', $canonicalSignature);
        $cacheKey = 'analytics_snapshot:' . $questionHash;
        $ttlSeconds = (int) config('analytics-assistant.cache_ttl_seconds', 3600);

        if (!$forceRefresh) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                return $this->formatResponse($cached, $requestedPeriod, true);
            }

            $existing = DB::table('analytics_question_snapshots')
                ->where('question_hash', $questionHash)
                ->first();

            if ($existing !== null && $existing->synced_at !== null) {
                $syncedAt = CarbonImmutable::parse((string) $existing->synced_at);
                if ($syncedAt->addSeconds($ttlSeconds)->isFuture()) {
                    $record = (array) $existing;
                    Cache::put($cacheKey, $record, $ttlSeconds);
                    return $this->formatResponse($record, $requestedPeriod, true);
                }
            }
        }

        $tablesConfig = (array) config('analytics-assistant.tables', []);
        $tableCfg = $tablesConfig[$tableName] ?? null;

        if (!is_array($tableCfg) || empty($tableCfg['model'])) {
            throw new InvalidArgumentException("Table [{$tableName}] is not configured in analytics-assistant.tables.");
        }

        $modelClass = (string) $tableCfg['model'];
        if (!class_exists($modelClass) || !is_subclass_of($modelClass, Model::class)) {
            throw new InvalidArgumentException("Configured model [{$modelClass}] for table [{$tableName}] is invalid.");
        }

        $tz = (string) config('analytics-assistant.timezone', 'Africa/Cairo');
        $dateColumn = (string) ($tableCfg['date_column'] ?? 'created_at');

        $nowTz = CarbonImmutable::now($tz);
        $todayStart = $nowTz->startOfDay();
        $todayEnd = $nowTz->endOfDay();
        $sevenDaysStart = $nowTz->subDays(7)->startOfDay();
        $thirtyDaysStart = $nowTz->subDays(30)->startOfDay();

        /** @var Builder $baseQuery */
        $baseQuery = $modelClass::query();
        $this->queryApplier->apply($baseQuery, $tableCfg, $scopes, $filters);

        $countToday = (float) (clone $baseQuery)
            ->whereBetween($dateColumn, [$todayStart->utc(), $todayEnd->utc()])
            ->count();

        $count7Days = (float) (clone $baseQuery)
            ->whereBetween($dateColumn, [$sevenDaysStart->utc(), $todayEnd->utc()])
            ->count();

        $count30Days = (float) (clone $baseQuery)
            ->whereBetween($dateColumn, [$thirtyDaysStart->utc(), $todayEnd->utc()])
            ->count();

        $nowUtc = now();
        $payloadJson = json_encode($extraPayload, JSON_UNESCAPED_UNICODE);

        DB::table('analytics_question_snapshots')->updateOrInsert(
            ['question_hash' => $questionHash],
            [
                'normalized_question' => $normalized,
                'table_name' => $tableName,
                'metric_key' => $metricKey,
                'source' => 'database',
                'scopes' => json_encode(array_values($scopes), JSON_UNESCAPED_UNICODE),
                'filters' => json_encode($filters, JSON_UNESCAPED_UNICODE),
                'count_today' => $countToday,
                'count_7_days' => $count7Days,
                'count_30_days' => $count30Days,
                'payload' => $payloadJson,
                'synced_at' => $nowUtc,
                'updated_at' => $nowUtc,
                'created_at' => $nowUtc,
            ]
        );

        $saved = (array) DB::table('analytics_question_snapshots')
            ->where('question_hash', $questionHash)
            ->first();

        Cache::put($cacheKey, $saved, $ttlSeconds);

        return $this->formatResponse($saved, $requestedPeriod, false);
    }

    /**
     * @param array<string, mixed> $record
     * @return array<string, mixed>
     */
    private function formatResponse(array $record, AnalyticsPeriod $requestedPeriod, bool $fromCache): array
    {
        $selectedValue = match ($requestedPeriod) {
            AnalyticsPeriod::TODAY => (float) ($record['count_today'] ?? 0),
            AnalyticsPeriod::LAST_7_DAYS => (float) ($record['count_7_days'] ?? 0),
            default => (float) ($record['count_30_days'] ?? 0),
        };

        return [
            'question_hash' => $record['question_hash'] ?? null,
            'table_name' => $record['table_name'] ?? null,
            'metric_key' => $record['metric_key'] ?? null,
            'period' => $requestedPeriod->value,
            'value' => $selectedValue,
            'counts' => [
                'today' => (float) ($record['count_today'] ?? 0),
                '7_days' => (float) ($record['count_7_days'] ?? 0),
                '30_days' => (float) ($record['count_30_days'] ?? 0),
            ],
            'from_cache' => $fromCache,
            'synced_at' => $record['synced_at'] ?? null,
        ];
    }
}
