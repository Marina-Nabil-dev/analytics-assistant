<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Commands;

use Bolbol\AnalyticsAssistant\Support\AiKeywordGenerator;
use Bolbol\AnalyticsAssistant\Support\ModelScopeRelationInspector;
use Illuminate\Console\Command;

final class GenerateKeywordsCommand extends Command
{
    protected $signature = 'analytics-assistant:generate-keywords
        {--output= : Custom output path for keywords.json}';

    protected $description = 'Inspect project models for scopes and relations, and generate keywords.json via AI (with fallback).';

    public function handle(
        ModelScopeRelationInspector $inspector,
        AiKeywordGenerator $generator,
    ): int {
        $modelsDir = (string) config('analytics-assistant.models_directory', app_path('Models'));
        $configuredTables = (array) config('analytics-assistant.tables', []);
        $outputPath = (string) ($this->option('output') ?: config('analytics-assistant.keywords_path', storage_path('app/analytics-assistant/keywords.json')));

        $this->info('Inspecting project models, scopes, and relations...');
        $inspected = $inspector->inspect($modelsDir, $configuredTables);

        if ($inspected === []) {
            $this->warn('No Eloquent models were discovered.');
            return self::SUCCESS;
        }

        $this->info('Generating keywords JSON...');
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
