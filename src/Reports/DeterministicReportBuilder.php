<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Reports;

use Bolbol\AnalyticsAssistant\Contracts\ReportBuilder;
use Bolbol\AnalyticsAssistant\DTOs\AnalyticsIntent;
use Bolbol\AnalyticsAssistant\DTOs\MetricQueryResult;
use Bolbol\AnalyticsAssistant\DTOs\ReportPayload;

final class DeterministicReportBuilder implements ReportBuilder
{
    public function build(AnalyticsIntent $intent, array $results, array $meta = []): ReportPayload
    {
        $isArabic = str_starts_with($intent->locale, 'ar');
        $direction = $isArabic ? 'rtl' : 'ltr';

        if ($intent->clarificationRequired) {
            $prompt = $intent->clarificationPrompt
                ?? ($isArabic
                    ? 'يرجى توضيح المؤشر أو الفترة الزمنية المطلوبة.'
                    : 'Please clarify which metric or date period you want.');

            return new ReportPayload(
                locale: $intent->locale,
                direction: $direction,
                headline: $prompt,
                items: $results,
                clarificationRequired: true,
                clarificationPrompt: $prompt,
                clarificationChoices: $intent->clarificationChoices,
            );
        }

        $hasStale = false;
        $hasFailure = false;
        $headlines = [];

        foreach ($results as $item) {
            /** @var MetricQueryResult $item */
            if ($item->staleSnapshot) {
                $hasStale = true;
            }
            if ($item->error !== null) {
                $hasFailure = true;
                continue;
            }

            $headlines[] = $this->formatSingleItem($item, $isArabic);
        }

        $headline = $headlines !== []
            ? implode($isArabic ? ' — ' : ' | ', $headlines)
            : ($isArabic ? 'لا توجد بيانات متاحة للفترة المحددة.' : 'No analytics data available for the selected period.');

        return new ReportPayload(
            locale: $intent->locale,
            direction: $direction,
            headline: $headline,
            items: $results,
            lastUpdatedAt: $meta['last_updated_at'] ?? null,
            hasStaleData: $hasStale,
            partialFailure: $hasFailure && $headlines !== [],
        );
    }

    private function formatSingleItem(MetricQueryResult $item, bool $isArabic): string
    {
        $formattedValue = number_format((float) $item->value, is_float($item->value) ? 2 : 0);

        if ($item->previousValue !== null && $item->previousValue > 0 && $item->percentageChange !== null) {
            $pct = abs(round($item->percentageChange, 1));
            $increased = $item->percentageChange >= 0;

            if ($isArabic) {
                $trend = $increased
                    ? "بزيادة {$pct}% مقارنةً بالفترة السابقة"
                    : "بانخفاض {$pct}% مقارنةً بالفترة السابقة";

                return "{$item->metricLabel} خلال {$item->periodLabel} هو {$formattedValue}، {$trend}.";
            }

            $trend = $increased
                ? "a {$pct}% increase compared with the previous period"
                : "a {$pct}% decrease compared with the previous period";

            return "{$formattedValue} for {$item->metricLabel} during {$item->periodLabel}, {$trend}.";
        }

        if ($isArabic) {
            return "{$item->metricLabel} خلال {$item->periodLabel} هو {$formattedValue}.";
        }

        return "{$formattedValue} for {$item->metricLabel} during {$item->periodLabel}.";
    }
}
