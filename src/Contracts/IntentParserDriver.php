<?php

namespace Bolbol\AnalyticsAssistant\Contracts;

interface IntentParserDriver
{
    /**
     * Parse a natural-language question against a compact JSON schema manifest.
     *
     * @return array<string, mixed>
     */
    public function parse(string $question, string $schemaManifestJson): array;
}
