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
     * using AI when configured and falling back deterministically when offline/unconfigured.
     *
     * @param array<string, array<string, mixed>> $inspectedTables
     * @return array<string, mixed>
     */
    public function generate(array $inspectedTables): array
    {
        $aiConfig = (array) config('analytics-assistant.ai', []);
        $enabled = (bool) ($aiConfig['enabled'] ?? false);
        $apiKey = (string) ($aiConfig['api_key'] ?? '');
        $endpoint = (string) ($aiConfig['endpoint'] ?? '');
        $model = (string) ($aiConfig['model'] ?? 'gpt-4o-mini');

        if ($enabled && $apiKey !== '' && $endpoint !== '') {
            try {
                $prompt = $this->buildPrompt($inspectedTables);
                $response = Http::withToken($apiKey)
                    ->timeout((int) ($aiConfig['timeout'] ?? 30))
                    ->post($endpoint, [
                        'model' => $model,
                        'response_format' => ['type' => 'json_object'],
                        'messages' => [
                            [
                                'role' => 'system',
                                'content' => 'You are a Laravel analytics configuration assistant. Return strictly valid JSON mapping tables, scopes, relations, and columns to Arabic and English search keywords.',
                            ],
                            [
                                'role' => 'user',
                                'content' => $prompt,
                            ],
                        ],
                    ]);

                if ($response->successful()) {
                    $rawContent = (string) data_get($response->json(), 'choices.0.message.content', '');
                    $decoded = json_decode($rawContent, true);
                    if (is_array($decoded) && isset($decoded['tables']) && is_array($decoded['tables'])) {
                        $decoded['generated_by'] = 'ai';
                        $decoded['generated_at'] = now()->toIso8601String();
                        return $decoded;
                    }
                }
            } catch (Throwable) {
                // Fall back to deterministic keyword generation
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
Include clear English and Arabic keywords for each table, scope, relation, and column.
PROMPT;
    }

    /**
     * @param array<string, array<string, mixed>> $inspectedTables
     * @return array<string, mixed>
     */
    private function buildFallbackKeywords(array $inspectedTables): array
    {
        $tablesOutput = [];

        foreach ($inspectedTables as $tableName => $info) {
            $humanTable = str_replace('_', ' ', (string) $tableName);
            $tableKeywords = array_values(array_unique([
                (string) $tableName,
                $humanTable,
                Str::singular((string) $tableName),
            ]));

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
                $relationsOutput[$relName] = [
                    'related_table' => $relMeta['related_table'] ?? null,
                    'keywords' => array_values(array_unique([
                        (string) $relName,
                        $relSpaced,
                        (string) ($relMeta['related_table'] ?? ''),
                    ])),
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
