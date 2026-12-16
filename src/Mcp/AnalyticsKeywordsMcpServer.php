<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Mcp;

use Bolbol\AnalyticsAssistant\Mcp\Resources\AnalyticsTranslationsAndKeywordsResource;
use Bolbol\AnalyticsAssistant\Mcp\Tools\ApplyArabicTranslationsTool;
use Bolbol\AnalyticsAssistant\Mcp\Tools\GenerateDatabaseKeywordsTool;

/**
 * Laravel MCP server definition exposing schema/keyword generation tools,
 * translation application tool, and keywords/translations resource.
 */
final class AnalyticsKeywordsMcpServer
{
    /**
     * @return array<int, class-string>
     */
    public function tools(): array
    {
        return [
            GenerateDatabaseKeywordsTool::class,
            ApplyArabicTranslationsTool::class,
        ];
    }

    /**
     * @return array<int, class-string>
     */
    public function resources(): array
    {
        return [
            AnalyticsTranslationsAndKeywordsResource::class,
        ];
    }
}
