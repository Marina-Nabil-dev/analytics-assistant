<?php

namespace Bolbol\AnalyticsAssistant;

use Bolbol\AnalyticsAssistant\Contracts\IntentParserDriver;
use Bolbol\AnalyticsAssistant\Drivers\HttpStructuredIntentDriver;
use Bolbol\AnalyticsAssistant\Drivers\LaravelAiSdkIntentDriver;
use Bolbol\AnalyticsAssistant\Services\QueryResolverEngine;
use Illuminate\Support\ServiceProvider;

class AnalyticsAssistantServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/analytics-assistant.php', 'analytics-assistant');

        $this->app->bind(IntentParserDriver::class, function () {
            $driver = (string) config('analytics-assistant.ai.driver', 'auto');

            if ($driver === 'laravel-ai') {
                return new LaravelAiSdkIntentDriver();
            }

            if ($driver === 'http') {
                return new HttpStructuredIntentDriver();
            }

            return LaravelAiSdkIntentDriver::isAvailable()
                ? new LaravelAiSdkIntentDriver()
                : new HttpStructuredIntentDriver();
        });

        $this->app->singleton(QueryResolverEngine::class, fn ($app) => new QueryResolverEngine(
            $app->make(IntentParserDriver::class)
        ));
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
