<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Tests\Unit;

use Bolbol\AnalyticsAssistant\Normalizers\ArabicTextNormalizer;
use Bolbol\AnalyticsAssistant\Support\MetricKeyBuilder;
use PHPUnit\Framework\TestCase;

final class PackageCoreTest extends TestCase
{
    public function test_metric_key_builder_prefixes_table_and_sorts_tokens(): void
    {
        $key1 = MetricKeyBuilder::build('ads', ['used', 'published']);
        $key2 = MetricKeyBuilder::build('ads', ['published', 'used']);

        $this->assertSame('ads_published_used', $key1);
        $this->assertSame($key1, $key2);
        $this->assertSame('products', MetricKeyBuilder::build('products'));
    }

    public function test_arabic_normalizer_standardizes_variants(): void
    {
        $normalizer = new ArabicTextNormalizer();
        $normalized = $normalizer->normalize('  إعلانات منشورة؟  ');

        $this->assertSame('اعلانات منشوره', $normalized);
    }
}
