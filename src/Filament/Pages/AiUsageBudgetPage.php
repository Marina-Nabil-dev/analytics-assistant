<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Filament\Pages;

use Bolbol\AnalyticsAssistant\Support\AnalyticsPermissions;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final class AiUsageBudgetPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-currency-dollar';
    protected static string $view = 'analytics-assistant::filament.pages.ai-usage-budget';

    public static function canAccess(): bool
    {
        return AnalyticsPermissions::can(Auth::user(), AnalyticsPermissions::AI_BUDGET_VIEW);
    }

    public function mount(): void
    {
        AnalyticsPermissions::ensureCan(Auth::user(), AnalyticsPermissions::AI_BUDGET_VIEW);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $dailySpend = (float) DB::table('analytics_ai_usage')
            ->whereDate('created_at', now()->toDateString())
            ->sum('estimated_cost');

        $monthlySpend = (float) DB::table('analytics_ai_usage')
            ->whereYear('created_at', now()->year)
            ->whereMonth('created_at', now()->month)
            ->sum('estimated_cost');

        return [
            'dailySpend' => round($dailySpend, 4),
            'monthlySpend' => round($monthlySpend, 4),
            'dailyBudget' => (float) config('analytics-assistant.ai.daily_budget', 5.0),
            'monthlyBudget' => (float) config('analytics-assistant.ai.monthly_budget', 100.0),
            'recentUsage' => DB::table('analytics_ai_usage')->orderByDesc('id')->limit(50)->get(),
        ];
    }
}
