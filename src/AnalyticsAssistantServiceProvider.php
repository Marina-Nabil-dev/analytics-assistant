<?php

namespace Bolbol\AnalyticsAssistant;

use Bolbol\AnalyticsAssistant\Services\QueryResolverEngine;
use Illuminate\Support\ServiceProvider;

class AnalyticsAssistantServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/analytics-assistant.php', 'analytics-assistant');

        $this->app->singleton(QueryResolverEngine::class, fn () => new QueryResolverEngine());
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/analytics-assistant.php' => config_path('analytics-assistant.php'),
            ], 'analytics-assistant-config');
        }
    }
}
