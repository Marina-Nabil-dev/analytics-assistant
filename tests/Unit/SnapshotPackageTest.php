<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Tests\Unit;

use Bolbol\AnalyticsAssistant\Normalizers\ArabicTextNormalizer;
use Bolbol\AnalyticsAssistant\Support\MetricKeyBuilder;
use PHPUnit\Framework\TestCase;

final class SnapshotPackageTest extends TestCase
{
    public function test_metric_key_builder_prefixes_table_and_sorts_tokens(): void
    {
        $this->assertSame('ads_published_used', MetricKeyBuilder::build('ads', ['used', 'published']));
        $this->assertSame('products', MetricKeyBuilder::build('products'));
    }

    public function test_arabic_normalizer_standardizes_variants(): void
    {
        $normalizer = new ArabicTextNormalizer();
        $res = $normalizer->normalize('  إعلانات منشورة؟  ');

        $this->assertSame('اعلانات منشوره', $res->normalized);
    }
}
