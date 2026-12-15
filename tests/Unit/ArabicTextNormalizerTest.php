<?php

declare(strict_types=1);

use Bolbol\AnalyticsAssistant\Normalizers\ArabicTextNormalizer;

it('normalizes Egyptian Arabic phrases and digits cleanly', function () {
    $normalizer = new ArabicTextNormalizer();
    $res = $normalizer->normalize('كام إعلان اتنشر الشهر ده في ٢٠٢٦؟');

    expect($res->detectedLocale)->toBe('ar-EG')
        ->and($res->normalized)->toContain('اعلان', 'الشهر ده', '2026');
});
