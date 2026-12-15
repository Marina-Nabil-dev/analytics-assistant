<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

final class AiKeywordGenerator
{
    /**
     * Generates a structured keywords JSON payload from inspected project schemas/scopes/relations,
     * including both English and Arabic search keywords for each table, scope, relation, and column.
     *
     * @param array<string, array<string, mixed>> $inspectedTables
     * @return array<string, mixed>
     */
    public function generate(array $inspectedTables): array
    {
        $aiConfig = (array) config('analytics-assistant.ai', []);
        $enabled = (bool) ($aiConfig['enabled'] ?? false);
        $driver = strtolower((string) ($aiConfig['driver'] ?? 'gemini'));
        $apiKey = (string) ($aiConfig['api_key'] ?? '');
        $endpoint = (string) ($aiConfig['endpoint'] ?? '');
        $model = (string) ($aiConfig['model'] ?? 'gemini-2.5-flash');
        $timeout = (int) ($aiConfig['timeout'] ?? 30);

        if ($enabled && $apiKey !== '') {
            try {
                $prompt = $this->buildPrompt($inspectedTables);
                $systemInstruction = 'You are a Laravel analytics configuration assistant. Return strictly valid JSON mapping tables, scopes, relations, and columns to both English and natural Egyptian/Modern Standard Arabic search keywords.';
                $rawContent = '';

                if ($driver === 'gemini' || str_contains($endpoint, 'generativelanguage.googleapis.com')) {
                    $url = $endpoint !== ''
                        ? $endpoint
                        : "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";

                    if (!str_contains($url, 'key=')) {
                        $separator = str_contains($url, '?') ? '&' : '?';
                        $url .= $separator . 'key=' . urlencode($apiKey);
                    }

                    $response = Http::timeout($timeout)->post($url, [
                        'system_instruction' => [
                            'parts' => [['text' => $systemInstruction]],
                        ],
                        'contents' => [
                            [
                                'parts' => [['text' => $prompt]],
                            ],
                        ],
                        'generationConfig' => [
                            'responseMimeType' => 'application/json',
                        ],
                    ]);

                    if ($response->successful()) {
                        $rawContent = (string) data_get($response->json(), 'candidates.0.content.parts.0.text', '');
                    }
                } elseif ($endpoint !== '') {
                    $response = Http::withToken($apiKey)
                        ->timeout($timeout)
                        ->post($endpoint, [
                            'model' => $model,
                            'response_format' => ['type' => 'json_object'],
                            'messages' => [
                                [
                                    'role' => 'system',
                                    'content' => $systemInstruction,
                                ],
                                [
                                    'role' => 'user',
                                    'content' => $prompt,
                                ],
                            ],
                        ]);

                    if ($response->successful()) {
                        $rawContent = (string) data_get($response->json(), 'choices.0.message.content', '');
                    }
                }

                if ($rawContent !== '') {
                    $decoded = json_decode($rawContent, true);
                    if (is_array($decoded) && isset($decoded['tables']) && is_array($decoded['tables'])) {
                        foreach ($decoded['tables'] as $tblName => &$tblData) {
                            if (!is_array($tblData)) {
                                continue;
                            }
                            $existingKw = (array) ($tblData['keywords'] ?? []);
                            $autoArKw = $this->arabicKeywordsForTable((string) $tblName);
                            $tblData['keywords'] = array_values(array_unique(array_merge($existingKw, $autoArKw)));
                        }
                        unset($tblData);

                        $decoded['generated_by'] = $driver;
                        $decoded['generated_at'] = now()->toIso8601String();
                        return $decoded;
                    }
                }
            } catch (Throwable) {
                // Fall back to deterministic bilingual keyword generation
            }
        }

        return $this->buildFallbackKeywords($inspectedTables);
    }

    /**
     * @param array<string, array<string, mixed>> $inspectedTables
     */
    private function buildPrompt(array $inspectedTables): string
    {
        $jsonContext = json_encode($inspectedTables, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        return <<<PROMPT
Given the following inspected Laravel Eloquent models, tables, scopes, relations, and columns:
{$jsonContext}

Generate a JSON object with this structure:
{
  "tables": {
    "<table_name>": {
      "model": "<ModelClass>",
      "date_column": "<date_column>",
      "keywords": ["..."],
      "scopes": {
        "<scope_name>": {
          "keywords": ["..."],
          "parameters": []
        }
      },
      "relations": {
        "<relation_name>": {
          "related_table": "<related_table>",
          "keywords": ["..."]
        }
      },
      "columns": {
        "<column_name>": ["..."]
      }
    }
  }
}
Important rules:
- Include clear English AND Arabic keywords (singular, plural, and natural Arabic phrasing) for each table, scope, relation, and column.
- Distinguish specific domain tables accurately in Arabic (for example, product ads / product promotions vs general ads, users, orders, cars/vehicles, categories, tenders, etc.).
PROMPT;
    }

    /**
     * Generates Arabic keywords for a given table/model name so users can query in Arabic
     * even without an external AI response or when complementing AI output.
     *
     * @return array<int, string>
     */
    private function arabicKeywordsForTable(string $tableName): array
    {
        $lower = strtolower(trim($tableName));
        $map = [
            'ads' => ['اعلان', 'اعلانات', 'إعلان', 'إعلانات'],
            'product_ads' => ['اعلان منتج', 'اعلانات منتجات', 'اعلان المنتجات', 'اعلانات المنتجات', 'إعلانات المنتجات', 'إعلان منتجات'],
            'ad_products' => ['اعلان منتج', 'اعلانات منتجات', 'اعلان المنتجات', 'إعلانات المنتجات'],
            'products' => ['منتج', 'منتجات', 'المنتجات'],
            'orders' => ['طلب', 'طلبات', 'الطلبات', 'اوردر', 'اوردرات'],
            'users' => ['مستخدم', 'مستخدمين', 'المستخدمين', 'عضو', 'اعضاء'],
            'customers' => ['عميل', 'عملاء', 'العملاء'],
            'dealers' => ['معرض', 'معارض', 'تاجر', 'تجار'],
            'cars' => ['سيارة', 'سيارات', 'السيارات', 'عربية', 'عربيات'],
            'vehicles' => ['مركبة', 'مركبات', 'سيارة', 'سيارات'],
            'categories' => ['قسم', 'اقسام', 'تصنيف', 'تصنيفات'],
            'tenders' => ['مناقصة', 'مناقصات', 'المناقصات'],
            'invoices' => ['فاتورة', 'فواتير', 'الفواتير'],
            'payments' => ['دفعة', 'دفعات', 'مدفوعات'],
        ];

        if (isset($map[$lower])) {
            return $map[$lower];
        }

        if ((str_contains($lower, 'product') || str_contains($lower, 'item')) && (str_contains($lower, 'ad') || str_contains($lower, 'promo'))) {
            return ['اعلان منتج', 'اعلانات منتجات', 'اعلان المنتجات', 'إعلانات المنتجات', 'إعلان منتجات'];
        }

        if ($lower === 'ads' || str_contains($lower, 'ad_') || str_contains($lower, '_ad')) {
            return ['اعلان', 'اعلانات', 'إعلان', 'إعلانات'];
        }

        $clean = str_replace(['_', '-'], ' ', $lower);
        return $clean !== '' ? [$clean] : [];
    }

    /**
     * @param array<string, array<string, mixed>> $inspectedTables
     * @return array<string, mixed>
     */
    private function buildFallbackKeywords(array $inspectedTables): array
    {
        $tablesOutput = [];

        foreach ($inspectedTables as $tableName => $info) {
            $tableStr = (string) $tableName;
            $humanTable = str_replace('_', ' ', $tableStr);
            $tableKeywords = array_values(array_unique(array_merge(
                [
                    $tableStr,
                    $humanTable,
                    Str::singular($tableStr),
                ],
                $this->arabicKeywordsForTable($tableStr)
            )));

            $scopesOutput = [];
            foreach ((array) ($info['scopes'] ?? []) as $scopeName => $scopeMeta) {
                $spaced = strtolower(preg_replace('/([a-z])([A-Z])/', '$1 $2', (string) $scopeName) ?? (string) $scopeName);
                $scopesOutput[$scopeName] = [
                    'keywords' => array_values(array_unique([
                        (string) $scopeName,
                        $spaced,
                        str_replace(' ', '_', $spaced),
                    ])),
                    'parameters' => $scopeMeta['parameters'] ?? [],
                ];
            }

            $relationsOutput = [];
            foreach ((array) ($info['relations'] ?? []) as $relName => $relMeta) {
                $relSpaced = strtolower(preg_replace('/([a-z])([A-Z])/', '$1 $2', (string) $relName) ?? (string) $relName);
                $relTable = (string) ($relMeta['related_table'] ?? '');
                $relationsOutput[$relName] = [
                    'related_table' => $relMeta['related_table'] ?? null,
                    'keywords' => array_values(array_unique(array_filter(array_merge(
                        [
                            (string) $relName,
                            $relSpaced,
                            $relTable,
                        ],
                        $relTable !== '' ? $this->arabicKeywordsForTable($relTable) : []
                    )))),
                ];
            }

            $columnsOutput = [];
            foreach ((array) ($info['columns'] ?? []) as $col) {
                $colStr = (string) $col;
                $columnsOutput[$colStr] = array_values(array_unique([
                    $colStr,
                    str_replace('_', ' ', $colStr),
                ]));
            }

            $tablesOutput[$tableName] = [
                'model' => $info['model'] ?? null,
                'date_column' => $info['date_column'] ?? 'created_at',
                'keywords' => $tableKeywords,
                'scopes' => $scopesOutput,
                'relations' => $relationsOutput,
                'columns' => $columnsOutput,
            ];
        }

        return [
            'generated_by' => 'inspector_fallback',
            'generated_at' => now()->toIso8601String(),
            'tables' => $tablesOutput,
        ];
    }
}
