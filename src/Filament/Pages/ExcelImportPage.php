<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Filament\Pages;

use Bolbol\AnalyticsAssistant\Support\AnalyticsPermissions;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;

final class ExcelImportPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-arrow-up-tray';
    protected static string $view = 'analytics-assistant::filament.pages.excel-import-page';

    public static function canAccess(): bool
    {
        return AnalyticsPermissions::can(Auth::user(), AnalyticsPermissions::EXCEL_IMPORT);
    }

    public function mount(): void
    {
        AnalyticsPermissions::ensureCan(Auth::user(), AnalyticsPermissions::EXCEL_IMPORT);
    }
}
