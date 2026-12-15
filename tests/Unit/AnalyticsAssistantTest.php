<?php

declare(strict_types=1);

use Bolbol\AnalyticsAssistant\Enums\AnalyticsCacheTtl;
use Bolbol\AnalyticsAssistant\Enums\AnalyticsPeriod;
use Bolbol\AnalyticsAssistant\Normalizers\ArabicTextNormalizer;
use Bolbol\AnalyticsAssistant\Support\CairoPeriodResolver;
use Bolbol\AnalyticsAssistant\Support\TableCacheTtlPolicy;
use Carbon\CarbonImmutable;

it('normalizes Egyptian Arabic phrases and digits cleanly', function () {
    $normalizer = new ArabicTextNormalizer();
    $res = $normalizer->normalize('كام إعلان اتنشر الشهر ده في ٢٠٢٦؟');

    expect($res->detectedLocale)->toBe('ar-EG')
        ->and($res->normalized)->toContain('اعلان', 'الشهر ده', '2026');
});

it('resolves per-table cache TTLs using AnalyticsCacheTtl enum', function () {
    $policy = new TableCacheTtlPolicy([
        'products' => AnalyticsCacheTtl::HOURLY,
        'transactions' => AnalyticsCacheTtl::EVERY_2_DAYS,
    ]);

    expect($policy->ttlForTable('products'))->toBe(AnalyticsCacheTtl::HOURLY)
        ->and($policy->secondsForTable('products'))->toBe(3600)
        ->and($policy->ttlForTable('transactions'))->toBe(AnalyticsCacheTtl::EVERY_2_DAYS)
        ->and($policy->secondsForTable('transactions'))->toBe(172800)
        ->and($policy->ttlForTable('unlisted_table'))->toBe(AnalyticsCacheTtl::DAILY);
});

it('resolves Cairo timezone boundaries accurately', function () {
    $resolver = new CairoPeriodResolver(defaultTimezone: 'Africa/Cairo');
    CarbonImmutable::setTestNow(CarbonImmutable::create(2024, 2, 29, 14, 30, 0, 'Africa/Cairo'));

    $febRange = $resolver->resolve(AnalyticsPeriod::CURRENT_MONTH);

    expect($febRange->start->toDateTimeString())->toBe('2024-02-01 00:00:00')
        ->and($febRange->end->toDateTimeString())->toBe('2024-02-29 23:59:59');

    CarbonImmutable::setTestNow();
});
