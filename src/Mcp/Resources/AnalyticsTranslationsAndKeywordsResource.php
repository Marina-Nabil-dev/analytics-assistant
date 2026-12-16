<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Mcp\Resources;

use Bolbol\AnalyticsAssistant\Support\DatabaseSchemaInspector;

/**
 * MCP Resource exposing `keywords.json`, inspected DB schema/scopes/relations,
 * and project translation files (`lang/ar.json`, `lang/en.json`, `lang/ar/*.php`) to MCP clients.
 */
final class AnalyticsTranslationsAndKeywordsResource
{
    public string $uri = 'analytics://keywords-and-translations';

    public string $name = 'analytics_keywords_and_translations';

    public string $description = 'Reads generated keywords.json, database schema/scopes/relations, and project lang files so the AI client can inspect and translate missing Arabic terms.';

    public function read(DatabaseSchemaInspector $inspector): array
    {
        $keywordsPath = (string) config(
            'analytics-assistant.keywords_path',
            storage_path('app/analytics-assistant/keywords.json')
        );

        $keywordsJson = is_file($keywordsPath)
            ? (json_decode((string) file_get_contents($keywordsPath), true) ?? [])
            : [];

        $langEntries = [];
        $langDirs = array_values(array_unique(array_filter([
            function_exists('lang_path') ? lang_path() : null,
            function_exists('base_path') ? base_path('lang') : null,
            function_exists('resource_path') ? resource_path('lang') : null,
        ])));

        foreach ($langDirs as $dir) {
            if (!is_dir((string) $dir)) {
                continue;
            }
            foreach (['ar.json', 'en.json'] as $jsonName) {
                $full = rtrim((string) $dir, '/\\') . DIRECTORY_SEPARATOR . $jsonName;
                if (is_file($full)) {
                    $langEntries[$jsonName] = json_decode((string) file_get_contents($full), true) ?? [];
                }
            }
            foreach (['ar', 'en'] as $loc) {
                $locDir = rtrim((string) $dir, '/\\') . DIRECTORY_SEPARATOR . $loc;
                if (is_dir($locDir)) {
                    foreach (glob($locDir . DIRECTORY_SEPARATOR . '*.php') ?: [] as $phpFile) {
                        $arr = @include $phpFile;
                        if (is_array($arr)) {
                            $langEntries[$loc . '/' . basename($phpFile)] = $arr;
                        }
                    }
                }
            }
        }

        $modelsDir = (string) config('analytics-assistant.models_directory', app_path('Models'));
        $configuredTables = (array) config('analytics-assistant.tables', []);

        return [
            'uri' => $this->uri,
            'keywords_path' => $keywordsPath,
            'keywords' => $keywordsJson,
            'translations' => $langEntries,
            'schema' => $inspector->inspectAll($modelsDir, $configuredTables),
        ];
    }
}
