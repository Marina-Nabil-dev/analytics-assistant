<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Commands;

use Bolbol\AnalyticsAssistant\Support\AiKeywordGenerator;
use Bolbol\AnalyticsAssistant\Support\DatabaseSchemaInspector;
use Illuminate\Console\Command;

final class GenerateKeywordsCommand extends Command
{
    protected $signature = 'analytics-assistant:generate-keywords
        {--output= : Custom output path for keywords.json}';

    protected $description = 'Inspect database schema and Eloquent models, and generate Arabic/English keywords.json via AI (with lang & fallback).';

    public function handle(
        DatabaseSchemaInspector $inspector,
        AiKeywordGenerator $generator,
    ): int {
        $modelsDir = (string) config('analytics-assistant.models_directory', app_path('Models'));
        $configuredTables = (array) config('analytics-assistant.tables', []);
        $outputPath = (string) ($this->option('output') ?: config('analytics-assistant.keywords_path', storage_path('app/analytics-assistant/keywords.json')));

        $this->info('Inspecting database tables, columns, models, scopes, and relations...');
        $inspected = $inspector->inspectAll($modelsDir, $configuredTables);

        if ($inspected === []) {
            $this->warn('No database tables or Eloquent models were discovered.');
            return self::SUCCESS;
        }

        $this->info('Generating Arabic & English keywords JSON...');
        $keywordsPayload = $generator->generate($inspected);

        $dir = dirname($outputPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        file_put_contents(
            $outputPath,
            json_encode($keywordsPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL
        );

        $this->info("Keywords JSON written to: {$outputPath} (mode: {$keywordsPayload['generated_by']})");

        return self::SUCCESS;
    }
}
