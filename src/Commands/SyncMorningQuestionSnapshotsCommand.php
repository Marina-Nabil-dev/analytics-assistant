<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Commands;

use Bolbol\AnalyticsAssistant\Support\GenericQueryApplier;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

final class SyncMorningQuestionSnapshotsCommand extends Command
{
    protected $signature = 'analytics-assistant:sync-morning-counts';

    protected $description = 'Every morning, recalculate today, 7-day, and 30-day counts into a single record per question.';

    public function handle(GenericQueryApplier $queryApplier): int
    {
        $lockSeconds = (int) config('analytics-assistant.morning_sync.lock_seconds', 300);
        $lock = Cache::lock('analytics-assistant:sync-morning-counts', $lockSeconds);

        if (!$lock->get()) {
            $this->warn('Morning count sync is already running.');
            return self::SUCCESS;
        }

        try {
            $tz = (string) config(
                'analytics-assistant.morning_sync.timezone',
                config('analytics-assistant.timezone', 'Africa/Cairo')
            );
            $tablesConfig = (array) config('analytics-assistant.tables', []);

            $nowTz = CarbonImmutable::now($tz);
            $todayStart = $nowTz->startOfDay();
            $todayEnd = $nowTz->endOfDay();
            $sevenDaysStart = $nowTz->subDays(7)->startOfDay();
            $thirtyDaysStart = $nowTz->subDays(30)->startOfDay();

            $snapshots = DB::table('analytics_question_snapshots')
                ->where('source', 'database')
                ->orderBy('id')
                ->get();

            $updatedCount = 0;
            $nowUtc = now();

            foreach ($snapshots as $row) {
                $tableName = (string) $row->table_name;
                $tableCfg = $tablesConfig[$tableName] ?? null;

                if (!is_array($tableCfg) || empty($tableCfg['model'])) {
                    continue;
                }

                $modelClass = (string) $tableCfg['model'];
                if (!class_exists($modelClass) || !is_subclass_of($modelClass, Model::class)) {
                    continue;
                }

                $dateColumn = (string) ($tableCfg['date_column'] ?? 'created_at');
                $scopes = is_string($row->scopes) ? (json_decode($row->scopes, true) ?? []) : [];
                $filters = is_string($row->filters) ? (json_decode($row->filters, true) ?? []) : [];
                $payload = is_string($row->payload) ? (json_decode($row->payload, true) ?? []) : [];

                try {
                    /** @var Builder $baseQuery */
                    $baseQuery = $modelClass::query();
                    $queryApplier->apply($baseQuery, $tableCfg, (array) $scopes, (array) $filters);

                    $countToday = (float) (clone $baseQuery)
                        ->whereBetween($dateColumn, [$todayStart->utc(), $todayEnd->utc()])
                        ->count();

                    $count7Days = (float) (clone $baseQuery)
                        ->whereBetween($dateColumn, [$sevenDaysStart->utc(), $todayEnd->utc()])
                        ->count();

                    $count30Days = (float) (clone $baseQuery)
                        ->whereBetween($dateColumn, [$thirtyDaysStart->utc(), $todayEnd->utc()])
                        ->count();

                    DB::table('analytics_question_snapshots')
                        ->where('id', $row->id)
                        ->update([
                            'count_today' => $countToday,
                            'count_7_days' => $count7Days,
                            'count_30_days' => $count30Days,
                            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                            'synced_at' => $nowUtc,
                            'updated_at' => $nowUtc,
                        ]);

                    $updatedCount++;
                } catch (Throwable $e) {
                    $this->warn("Failed syncing snapshot #{$row->id} ({$row->metric_key}): {$e->getMessage()}");
                }
            }

            $this->info("Synced {$updatedCount} question snapshot record(s).");

            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }
}
