<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Normalizers;

use Bolbol\AnalyticsAssistant\Contracts\TextNormalizer;
use Bolbol\AnalyticsAssistant\DTOs\NormalizedQuestion;

final class ArabicTextNormalizer implements TextNormalizer
{
    private const DIGIT_MAP = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    public function normalize(string $question): NormalizedQuestion
    {
        $trimmed = trim(preg_replace('/\s+/u', ' ', $question) ?? $question);
        $noDiacritics = preg_replace('/[\x{064B}-\x{065F}\x{0670}]/u', '', $trimmed) ?? $trimmed;
        $alefNormalized = str_replace(['أ', 'إ', 'آ', 'ـ', 'ة'], ['ا', 'ا', 'ا', '', 'ه'], $noDiacritics);
        $yehNormalized = preg_replace('/ى(?=\s|$|[؟?!.,])/u', 'ي', $alefNormalized) ?? $alefNormalized;
        $digitsNormalized = strtr($yehNormalized, self::DIGIT_MAP);
        $punctNormalized = preg_replace('/[؟?!.,،؛:()\[\]"\']+/u', ' ', $digitsNormalized) ?? $digitsNormalized;
        $collapsed = trim(preg_replace('/\s+/u', ' ', mb_strtolower($punctNormalized, 'UTF-8')) ?? $punctNormalized);

        $locale = preg_match('/\p{Arabic}/u', $collapsed) === 1 ? 'ar-EG' : 'en';

        return new NormalizedQuestion(
            original: $trimmed,
            normalized: $collapsed,
            detectedLocale: $locale,
        );
    }
}
