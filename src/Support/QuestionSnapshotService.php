<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Support;

use Bolbol\AnalyticsAssistant\Normalizers\ArabicTextNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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
        string $requestedPeriod = 'today',
        array $scopes = [],
        array $filters = [],
        array $extraPayload = [],
        bool $forceRefresh = false,
    ): array {
        $normalized = $this->normalizer->normalize($question)->normalized;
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

            $existing = DB::table($snapshotTable)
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
        (app(QueryResolverEngine::class))->applyToBuilder($baseQuery, $tableCfg, $scopes, $filters);

        $countAll = (float) (clone $baseQuery)->count();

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
        $mergedPayload = array_merge($extraPayload, ['count_all' => $countAll]);
        $payloadJson = json_encode($mergedPayload, JSON_UNESCAPED_UNICODE);

        $snapshotTable = (string) config('analytics-assistant.snapshot_table', 'analytics_question_snapshots');
        $upsertValues = [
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
        ];

        if (Schema::hasColumn($snapshotTable, 'count_all')) {
            $upsertValues['count_all'] = $countAll;
        }

        DB::table($snapshotTable)->updateOrInsert(
            ['question_hash' => $questionHash],
            $upsertValues
        );

        $saved = (array) DB::table($snapshotTable)
            ->where('question_hash', $questionHash)
            ->first();

        Cache::put($cacheKey, $saved, $ttlSeconds);

        return $this->formatResponse($saved, $requestedPeriod, false);
    }

    /**
     * @param array<string, mixed> $record
     * @return array<string, mixed>
     */
    private function formatResponse(array $record, string $requestedPeriod, bool $fromCache): array
    {
        $decodedPayload = [];
        if (isset($record['payload']) && is_string($record['payload']) && $record['payload'] !== '') {
            $tmp = json_decode($record['payload'], true);
            if (is_array($tmp)) {
                $decodedPayload = $tmp;
            }
        } elseif (isset($record['payload']) && is_array($record['payload'])) {
            $decodedPayload = $record['payload'];
        }

        $countAll = (float) ($record['count_all'] ?? $decodedPayload['count_all'] ?? $record['count_30_days'] ?? 0);

        $selectedValue = match ($requestedPeriod) {
            'today' => (float) ($record['count_today'] ?? 0),
            'last_7_days' => (float) ($record['count_7_days'] ?? 0),
            'last_30_days' => (float) ($record['count_30_days'] ?? 0),
            default => $countAll,
        };

        return [
            'question_hash' => $record['question_hash'] ?? null,
            'table_name' => $record['table_name'] ?? null,
            'metric_key' => $record['metric_key'] ?? null,
            'period' => $requestedPeriod,
            'value' => $selectedValue,
            'counts' => [
                'all' => $countAll,
                'today' => (float) ($record['count_today'] ?? 0),
                '7_days' => (float) ($record['count_7_days'] ?? 0),
                '30_days' => (float) ($record['count_30_days'] ?? 0),
            ],
            'from_cache' => $fromCache,
            'synced_at' => $record['synced_at'] ?? null,
        ];
    }
}
