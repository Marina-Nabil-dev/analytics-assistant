<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Mcp\Tools;

use Bolbol\AnalyticsAssistant\Support\AiKeywordGenerator;
use Bolbol\AnalyticsAssistant\Support\DatabaseSchemaInspector;

/**
 * MCP Tool (`generate_database_keywords`) that inspects the database schema, models,
 * and project lang files (`lang/ar.json`, `lang/ar/*.php`) and writes `keywords.json`.
 */
final class GenerateDatabaseKeywordsTool
{
    public string $name = 'generate_database_keywords';

    public string $description = 'Inspects database tables, columns, Eloquent models, scopes, relations, and lang translations, then generates keywords.json with Arabic & English keywords.';

    public function handle(
        DatabaseSchemaInspector $inspector,
        AiKeywordGenerator $generator,
        ?string $outputPath = null,
    ): array {
        $modelsDir = (string) config('analytics-assistant.models_directory', app_path('Models'));
        $configuredTables = (array) config('analytics-assistant.tables', []);
        $targetPath = (string) ($outputPath ?: config('analytics-assistant.keywords_path', storage_path('app/analytics-assistant/keywords.json')));

        $inspected = $inspector->inspectAll($modelsDir, $configuredTables);
        $payload = $generator->generate($inspected);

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
            'generated_by' => $payload['generated_by'] ?? 'inspector_ar_fallback',
            'tables_count' => count($payload['tables'] ?? []),
            'tables' => $payload['tables'] ?? [],
        ];
    }
}
