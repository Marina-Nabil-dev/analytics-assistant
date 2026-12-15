<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Intent;

use Bolbol\AnalyticsAssistant\Contracts\IntentExampleSearch;
use Bolbol\AnalyticsAssistant\DTOs\IntentMatchResult;
use Bolbol\AnalyticsAssistant\DTOs\NormalizedQuestion;
use Bolbol\AnalyticsAssistant\Enums\AnalyticsReportType;
use Illuminate\Support\Facades\DB;

final class DatasetIntentMatcher implements IntentExampleSearch
{
    public function __construct(
        private readonly float $minimumConfidence = 0.72,
    ) {}

    public function match(NormalizedQuestion $question): ?IntentMatchResult
    {
        $needle = $question->normalized;
        if ($needle === '') {
            return null;
        }

        $exact = DB::table('analytics_intent_examples as ex')
            ->join('analytics_intents as i', 'i.id', '=', 'ex.intent_id')
            ->where('i.is_active', true)
            ->where('ex.is_approved', true)
            ->where('ex.normalized_phrase', $needle)
            ->select('ex.id', 'i.key as intent_key', 'i.metric as metric_key', 'i.report_type')
            ->first();

        if ($exact !== null) {
            DB::table('analytics_intent_examples')->where('id', $exact->id)->increment('usage_count');

            return new IntentMatchResult(
                intentKey: $exact->intent_key,
                metricKey: $exact->metric_key,
                reportType: AnalyticsReportType::from($exact->report_type),
                confidence: 0.99,
                strategy: 'exact_example',
            );
        }

        $examples = DB::table('analytics_intent_examples as ex')
            ->join('analytics_intents as i', 'i.id', '=', 'ex.intent_id')
            ->where('i.is_active', true)
            ->where('ex.is_approved', true)
            ->select('ex.id', 'ex.normalized_phrase', 'i.key as intent_key', 'i.metric as metric_key', 'i.report_type')
            ->get();

        foreach ($examples as $row) {
            if ($row->normalized_phrase !== '' && str_contains($needle, $row->normalized_phrase)) {
                DB::table('analytics_intent_examples')->where('id', $row->id)->increment('usage_count');

                return new IntentMatchResult(
                    intentKey: $row->intent_key,
                    metricKey: $row->metric_key,
                    reportType: AnalyticsReportType::from($row->report_type),
                    confidence: 0.88,
                    strategy: 'phrase_match',
                );
            }
        }

        $keywords = DB::table('analytics_intent_keywords as kw')
            ->join('analytics_intents as i', 'i.id', '=', 'kw.intent_id')
            ->where('i.is_active', true)
            ->select('i.key as intent_key', 'i.metric as metric_key', 'i.report_type', 'kw.keyword', 'kw.weight', 'kw.is_negative')
            ->get();

        $scores = [];
        foreach ($keywords as $kw) {
            $token = mb_strtolower(trim($kw->keyword), 'UTF-8');
            if ($token === '') {
                continue;
            }

            if (str_contains($needle, $token)) {
                $key = $kw->intent_key;
                $scores[$key] ??= [
                    'score' => 0.0,
                    'metric_key' => $kw->metric_key,
                    'report_type' => $kw->report_type,
                ];
                $scores[$key]['score'] += $kw->is_negative ? -abs((float) $kw->weight) : (float) $kw->weight;
            }
        }

        if ($scores !== []) {
            uasort($scores, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);
            $topKey = array_key_first($scores);
            $top = $scores[$topKey];
            $normalizedConfidence = min(0.95, max(0.0, $top['score'] / 3.0));

            if ($normalizedConfidence >= $this->minimumConfidence) {
                return new IntentMatchResult(
                    intentKey: $topKey,
                    metricKey: $top['metric_key'],
                    reportType: AnalyticsReportType::from($top['report_type']),
                    confidence: round($normalizedConfidence, 4),
                    strategy: 'weighted_keywords',
                );
            }
        }

        $bestPercent = 0.0;
        $bestRow = null;
        foreach ($examples as $row) {
            similar_text($needle, $row->normalized_phrase, $percent);
            if ($percent > $bestPercent) {
                $bestPercent = $percent;
                $bestRow = $row;
            }
        }

        $simConfidence = round($bestPercent / 100, 4);
        if ($bestRow !== null && $simConfidence >= $this->minimumConfidence) {
            return new IntentMatchResult(
                intentKey: $bestRow->intent_key,
                metricKey: $bestRow->metric_key,
                reportType: AnalyticsReportType::from($bestRow->report_type),
                confidence: $simConfidence,
                strategy: 'string_similarity',
            );
        }

        return null;
    }
}
