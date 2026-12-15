<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Intent;

use Bolbol\AnalyticsAssistant\Contracts\AiProvider;
use Bolbol\AnalyticsAssistant\Contracts\MetricRegistry;
use Bolbol\AnalyticsAssistant\Contracts\TextNormalizer;
use Bolbol\AnalyticsAssistant\Support\SafeSchemaInspector;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class SchemaKeywordBootstrapService
{
    public function __construct(
        private readonly SafeSchemaInspector $inspector,
        private readonly MetricRegistry $registry,
        private readonly AiProvider $aiProvider,
        private readonly TextNormalizer $normalizer,
    ) {}

    /**
     * @param array<int, string> $allowedTables
     * @return array{intents_created: int, keywords_added: int, examples_added: int}
     */
    public function bootstrapOnce(array $allowedTables = [], bool $force = false, ?int $actorId = null): array
    {
        $lock = Cache::lock('analytics-assistant:schema-bootstrap', 120);

        return $lock->block(10, function () use ($allowedTables, $force, $actorId): array {
            $alreadyBootstrapped = DB::table('analytics_intent_keywords')->exists();
            if ($alreadyBootstrapped && !$force) {
                return ['intents_created' => 0, 'keywords_added' => 0, 'examples_added' => 0];
            }

            $sanitizedSchema = $this->inspector->inspect($allowedTables);
            $registeredMetrics = [];

            foreach ($this->registry->all() as $metric) {
                $registeredMetrics[] = [
                    'key' => $metric->key(),
                    'label_en' => $metric->label('en'),
                    'label_ar' => $metric->label('ar'),
                    'description' => $metric->description('en'),
                ];
            }

            $systemPrompt = <<<'PROMPT'
You are an analytics taxonomy generator for an Egyptian business platform.
Given sanitized database table/column metadata and registered business metrics, generate manager search keywords and sample questions ONLY in:
- Egyptian Arabic (ar-EG)
- English (en)

Do NOT generate Modern Standard Arabic (MSA).

Return ONLY valid JSON matching:
{
  "intents": [
    {
      "key": "published_ads_count",
      "metric": "published_ads",
      "report_type": "single_metric",
      "keywords": [
        {"locale": "ar-EG", "keyword": "اعلانات اتنشرت", "weight": 2.0, "is_negative": false},
        {"locale": "en", "keyword": "published ads", "weight": 2.0, "is_negative": false}
      ],
      "examples": [
        {"locale": "ar-EG", "phrase": "كام إعلان اتنشر الشهر ده؟"},
        {"locale": "en", "phrase": "How many ads were published this month?"}
      ]
    }
  ]
}
Never generate SQL. Map intents only to valid business concepts from the provided metadata and metrics.
PROMPT;

            $startedAt = microtime(true);
            $aiResponse = $this->aiProvider->chatJson($systemPrompt, [
                'tables' => $sanitizedSchema,
                'registered_metrics' => $registeredMetrics,
                'allowed_locales' => ['ar-EG', 'en'],
            ], timeoutSeconds: 30);
            $elapsedMs = (int) round((microtime(true) - $startedAt) * 1000);

            DB::table('analytics_ai_usage')->insert([
                'user_id' => $actorId,
                'provider' => $this->aiProvider->providerName(),
                'model' => $this->aiProvider->modelName(),
                'input_tokens' => $aiResponse['input_tokens'],
                'output_tokens' => $aiResponse['output_tokens'],
                'estimated_cost' => $aiResponse['estimated_cost'],
                'response_time_ms' => $elapsedMs,
                'status' => 'success',
                'intent_confidence' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $decoded = json_decode($aiResponse['content'], true, 512, JSON_THROW_ON_ERROR);
            $intentsCreated = 0;
            $keywordsAdded = 0;
            $examplesAdded = 0;
            $now = now();

            foreach ((array) ($decoded['intents'] ?? []) as $item) {
                $metricKey = (string) ($item['metric'] ?? '');
                if ($metricKey === '' || ($this->registry->all() !== [] && !$this->registry->has($metricKey))) {
                    continue;
                }

                $intentKey = (string) ($item['key'] ?? $metricKey);
                $existingIntent = DB::table('analytics_intents')->where('key', $intentKey)->first();

                if ($existingIntent === null) {
                    $intentId = DB::table('analytics_intents')->insertGetId([
                        'key' => $intentKey,
                        'metric' => $metricKey,
                        'report_type' => (string) ($item['report_type'] ?? 'single_metric'),
                        'supported_sources' => json_encode(['database', 'excel']),
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $intentsCreated++;
                } else {
                    $intentId = (int) $existingIntent->id;
                }

                foreach ((array) ($item['keywords'] ?? []) as $kw) {
                    $locale = (string) ($kw['locale'] ?? 'ar-EG');
                    if (!in_array($locale, ['ar-EG', 'en'], true)) {
                        $locale = 'ar-EG';
                    }

                    $normKw = $this->normalizer->normalize((string) ($kw['keyword'] ?? ''))->normalized;
                    if ($normKw === '') {
                        continue;
                    }

                    DB::table('analytics_intent_keywords')->updateOrInsert(
                        [
                            'intent_id' => $intentId,
                            'locale' => $locale,
                            'keyword' => $normKw,
                        ],
                        [
                            'weight' => min(5.0, max(0.1, (float) ($kw['weight'] ?? 1.5))),
                            'is_negative' => (bool) ($kw['is_negative'] ?? false),
                            'updated_at' => $now,
                            'created_at' => $now,
                        ]
                    );
                    $keywordsAdded++;
                }

                foreach ((array) ($item['examples'] ?? []) as $ex) {
                    $normEx = $this->normalizer->normalize((string) ($ex['phrase'] ?? ''));
                    if ($normEx->normalized === '') {
                        continue;
                    }

                    $locale = $normEx->detectedLocale === 'en' ? 'en' : 'ar-EG';

                    DB::table('analytics_intent_examples')->insert([
                        'intent_id' => $intentId,
                        'locale' => $locale,
                        'original_phrase' => $normEx->original,
                        'normalized_phrase' => $normEx->normalized,
                        'usage_count' => 0,
                        'source' => 'ai',
                        'is_approved' => true,
                        'approved_by' => $actorId,
                        'approved_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $examplesAdded++;
                }
            }

            return [
                'intents_created' => $intentsCreated,
                'keywords_added' => $keywordsAdded,
                'examples_added' => $examplesAdded,
            ];
        });
    }
}
