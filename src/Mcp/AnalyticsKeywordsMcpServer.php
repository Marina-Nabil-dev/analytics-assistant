<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Mcp;

use Bolbol\AnalyticsAssistant\Mcp\Tools\GenerateDatabaseKeywordsTool;

/**
 * Laravel MCP 1.4 server definition for inspecting database schema + translations
 * and generating Arabic/English analytics keywords.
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
        ];
    }
}
