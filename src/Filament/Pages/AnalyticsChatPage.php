<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Filament\Pages;

use Bolbol\AnalyticsAssistant\Support\AnalyticsPermissions;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;

final class AnalyticsChatPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-chat-bubble-left-right';
    protected static string $view = 'analytics-assistant::filament.pages.analytics-chat-page';

    public static function canAccess(): bool
    {
        return AnalyticsPermissions::can(Auth::user(), AnalyticsPermissions::CHAT);
    }

    public function mount(): void
    {
        AnalyticsPermissions::ensureCan(Auth::user(), AnalyticsPermissions::CHAT);
    }
}
