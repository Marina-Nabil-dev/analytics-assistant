<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Mcp\Tools;

/**
 * MCP Tool (`apply_arabic_translations`) allowing an MCP AI client (Copilot / Cursor / Claude)
 * to save Arabic translations (`label_ar` and `keywords`) directly into `keywords.json`
 * using the client's own AI without needing an external API key in `.env`.
 */
final class ApplyArabicTranslationsTool
{
    public string $name = 'apply_arabic_translations';

    public string $description = 'Writes Arabic labels (label_ar) and search keywords (keywords) per table/scope/column into keywords.json.';

    /**
     * @param array<string, array<string, mixed>> $translationsByTable
     */
    public function handle(array $translationsByTable, ?string $outputPath = null): array
    {
        $targetPath = (string) ($outputPath ?: config(
            'analytics-assistant.keywords_path',
            storage_path('app/analytics-assistant/keywords.json')
        ));

        $payload = is_file($targetPath)
            ? (json_decode((string) file_get_contents($targetPath), true) ?? [])
            : [];

        if (!is_array($payload)) {
            $payload = [];
        }

        $tables = is_array($payload['tables'] ?? null) ? $payload['tables'] : [];

        foreach ($translationsByTable as $tableName => $patch) {
            $tKey = (string) $tableName;
            if (!is_array($patch)) {
                continue;
            }

            $existing = is_array($tables[$tKey] ?? null) ? $tables[$tKey] : [];

            if (!empty($patch['label_ar'])) {
                $existing['label_ar'] = trim((string) $patch['label_ar']);
            }

            if (!empty($patch['keywords']) && is_array($patch['keywords'])) {
                $existing['keywords'] = array_values(array_unique(array_filter(array_merge(
                    (array) ($existing['keywords'] ?? []),
                    array_map(static fn ($k): string => trim((string) $k), $patch['keywords'])
                ))));
            }

            if (!empty($patch['columns']) && is_array($patch['columns'])) {
                $existingCols = is_array($existing['columns'] ?? null) ? $existing['columns'] : [];
                foreach ($patch['columns'] as $colName => $colKw) {
                    if (is_array($colKw)) {
                        $existingCols[(string) $colName] = array_values(array_unique(array_filter(array_merge(
                            (array) ($existingCols[(string) $colName] ?? []),
                            array_map(static fn ($k): string => trim((string) $k), $colKw)
                        ))));
                    }
                }
                $existing['columns'] = $existingCols;
            }

            if (!empty($patch['scopes']) && is_array($patch['scopes'])) {
                $existingScopes = is_array($existing['scopes'] ?? null) ? $existing['scopes'] : [];
                foreach ($patch['scopes'] as $scName => $scMeta) {
                    $scKey = (string) $scName;
                    $scKw = is_array($scMeta) ? (array) ($scMeta['keywords'] ?? $scMeta) : [];
                    $currentKw = (array) ($existingScopes[$scKey]['keywords'] ?? []);
                    $existingScopes[$scKey] = array_merge(
                        (array) ($existingScopes[$scKey] ?? []),
                        [
                            'keywords' => array_values(array_unique(array_filter(array_merge(
                                $currentKw,
                                array_map(static fn ($k): string => trim((string) $k), $scKw)
                            )))),
                        ]
                    );
                }
                $existing['scopes'] = $existingScopes;
            }

            $tables[$tKey] = $existing;
        }

        $payload['generated_by'] = 'mcp_ai_client';
        $payload['generated_at'] = now()->toIso8601String();
        $payload['tables'] = $tables;

        $dir = dirname($targetPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        file_put_contents(
            $targetPath,
            json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL
        );

        return [
            'status' => 'ok',
            'output_path' => $targetPath,
            'updated_tables' => array_keys($translationsByTable),
        ];
    }
}
