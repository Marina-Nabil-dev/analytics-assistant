<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Support;

use Bolbol\AnalyticsAssistant\DTOs\AnalyticsIntent;
use Bolbol\AnalyticsAssistant\DTOs\DateRange;
use Bolbol\AnalyticsAssistant\DTOs\NormalizedQuestion;
use Bolbol\AnalyticsAssistant\Enums\AnalyticsRunStatus;
use Illuminate\Support\Facades\DB;

final class UniqueReportRunRecorder
{
    /**
     * Stores a question only once when new; if asked again on the same or another day,
     * updates the existing record rather than duplicating the question row.
     *
     * @param array<string, int> $metricVersions
     */
    public function recordOnce(
        ?int $userId,
        NormalizedQuestion $question,
        AnalyticsIntent $intent,
        ?DateRange $range,
        array $metricVersions,
        AnalyticsRunStatus $status,
        ?string $errorMessage = null,
    ): int {
        $questionHash = hash('sha256', $question->normalized);

        $existing = DB::table('analytics_report_runs')
            ->where('question_hash', $questionHash)
            ->where('source', $intent->source->value)
            ->first();

        $now = now();

        if ($existing !== null) {
            DB::table('analytics_report_runs')
                ->where('id', $existing->id)
                ->update([
                    'structured_intent' => json_encode($intent->toArray(), JSON_UNESCAPED_UNICODE),
                    'period_start' => $range?->start->utc()->toDateTimeString(),
                    'period_end' => $range?->end->utc()->toDateTimeString(),
                    'metric_versions' => json_encode($metricVersions, JSON_UNESCAPED_UNICODE),
                    'status' => $status->value,
                    'error_message' => $errorMessage,
                    'completed_at' => $now,
                    'updated_at' => $now,
                ]);

            return (int) $existing->id;
        }

        return (int) DB::table('analytics_report_runs')->insertGetId([
            'user_id' => $userId,
            'original_question' => $question->original,
            'normalized_question' => $question->normalized,
            'question_hash' => $questionHash,
            'locale' => $question->detectedLocale,
            'structured_intent' => json_encode($intent->toArray(), JSON_UNESCAPED_UNICODE),
            'source' => $intent->source->value,
            'period_start' => $range?->start->utc()->toDateTimeString(),
            'period_end' => $range?->end->utc()->toDateTimeString(),
            'metric_versions' => json_encode($metricVersions, JSON_UNESCAPED_UNICODE),
            'status' => $status->value,
            'error_message' => $errorMessage,
            'started_at' => $now,
            'completed_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
