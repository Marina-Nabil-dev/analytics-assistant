<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant;

use Bolbol\AnalyticsAssistant\Commands\GenerateKeywordsCommand;
use Bolbol\AnalyticsAssistant\Commands\InstallAnalyticsAssistantCommand;
use Bolbol\AnalyticsAssistant\Commands\SyncMorningQuestionSnapshotsCommand;
use Bolbol\AnalyticsAssistant\Normalizers\ArabicTextNormalizer;
use Bolbol\AnalyticsAssistant\Support\AiKeywordGenerator;
use Bolbol\AnalyticsAssistant\Support\GenericQueryApplier;
use Bolbol\AnalyticsAssistant\Support\MetricKeyBuilder;
use Bolbol\AnalyticsAssistant\Mcp\AnalyticsKeywordsMcpServer;
use Bolbol\AnalyticsAssistant\Mcp\Tools\GenerateDatabaseKeywordsTool;
use Bolbol\AnalyticsAssistant\Support\DatabaseSchemaInspector;
use Bolbol\AnalyticsAssistant\Support\ModelScopeRelationInspector;
use Bolbol\AnalyticsAssistant\Support\QueryResolverEngine;
use Bolbol\AnalyticsAssistant\Support\QuestionSnapshotService;
use Illuminate\Console\Scheduling\Schedule;
use Bolbol\AnalyticsAssistant\Livewire\AnalyticsHookWidget;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

final class AnalyticsAssistantServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/analytics-assistant.php', 'analytics-assistant');

        $this->app->singleton(ArabicTextNormalizer::class);
        $this->app->singleton(MetricKeyBuilder::class);
        $this->app->singleton(GenericQueryApplier::class);
        $this->app->singleton(ModelScopeRelationInspector::class);
        $this->app->singleton(DatabaseSchemaInspector::class);
        $this->app->singleton(AnalyticsKeywordsMcpServer::class);
        $this->app->singleton(GenerateDatabaseKeywordsTool::class);
        $this->app->singleton(AiKeywordGenerator::class);
        $this->app->singleton(QueryResolverEngine::class);
        $this->app->singleton(QuestionSnapshotService::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'analytics-assistant');

        if (class_exists(\Laravel\Mcp\Server::class) && class_exists(\Laravel\Mcp\Facades\Mcp::class)) {
            try {
                \Laravel\Mcp\Facades\Mcp::local('analytics-keywords', AnalyticsKeywordsMcpServer::class);
            } catch (\Throwable) {
                // Skip if MCP routes/server registrar is not active in current context
            }
        }


        if (class_exists(Livewire::class)) {
            Livewire::component('analytics-assistant.hook', AnalyticsHookWidget::class);
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/analytics-assistant.php' => config_path('analytics-assistant.php'),
            ], 'analytics-assistant-config');

            $this->publishes([
                __DIR__ . '/../database/migrations/' => database_path('migrations'),
            ], 'analytics-assistant-migrations');

            $this->commands([
                InstallAnalyticsAssistantCommand::class,
                GenerateKeywordsCommand::class,
                SyncMorningQuestionSnapshotsCommand::class,
            ]);

            $this->app->booted(function (): void {
                if (!(bool) config('analytics-assistant.morning_sync.enabled', true)) {
                    return;
                }

                $schedule = $this->app->make(Schedule::class);
                $time = (string) config('analytics-assistant.morning_sync.time', '07:00');
                $tz = (string) config(
                    'analytics-assistant.morning_sync.timezone',
                    config('analytics-assistant.timezone', 'Africa/Cairo')
                );

                $schedule->command('analytics-assistant:sync-morning-counts')
                    ->dailyAt($time)
                    ->timezone($tz)
                    ->withoutOverlapping();
            });
        }
    }
}
