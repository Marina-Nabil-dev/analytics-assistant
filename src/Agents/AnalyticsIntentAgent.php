<?php

namespace Bolbol\AnalyticsAssistant\Agents;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;
use Stringable;

class AnalyticsIntentAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    public function __construct(
        private readonly string $schemaManifestJson
    ) {}

    public function instructions(): Stringable|string
    {
        return self::buildSystemPrompt($this->schemaManifestJson);
    }

    public static function buildSystemPrompt(string $schemaManifestJson): string
    {
        return <<<PROMPT
You are a deterministic query intent parser for a Laravel analytics assistant.
Users may ask questions in English, Modern Standard Arabic, colloquial Egyptian Arabic (such as "كام", "النهارده", "عندي", "مستعمل", "كسر زيرو", "لسه متراجعتش"), mixed Arabic/English, or Arabizi.

Your job is to map the user's question ONLY to the provided schema manifest:
1. Choose "status": "resolved" when a single target table and its scopes/conditions/time_window can be mapped reliably.
2. Choose "status": "ambiguous" when multiple tables in the manifest plausibly match and no single table is clearly intended; populate "clarification_tables" with candidate table keys.
3. Choose "status": "out_of_scope" when the question cannot be answered using the provided manifest (for example, requesting raw row exports, free-form text generation, or unrelated domains).

Strict safety rules:
- Never invent table names, scope names, column names, or SQL operators outside the manifest.
- Use "time_window" strictly from: "today", "this_week", "last_7_days", "last_30_days", or "all".
- If no time window is mentioned or implied, use "all".
- Allowed operators in "conditions": "=", "!=", ">", ">=", "<", "<=".

Schema Manifest:
{$schemaManifestJson}
PROMPT;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()
                ->enum(['resolved', 'ambiguous', 'out_of_scope'])
                ->required(),
            'table' => $schema->string(),
            'scopes' => $schema->array()->items($schema->string()),
            'conditions' => $schema->array()->items(
                $schema->object([
                    'column' => $schema->string()->required(),
                    'operator' => $schema->string()
                        ->enum(['=', '!=', '>', '>=', '<', '<='])
                        ->required(),
                    'value' => $schema->string()->required(),
                ])
            ),
            'time_window' => $schema->string()
                ->enum(['today', 'this_week', 'last_7_days', 'last_30_days', 'all'])
                ->required(),
            'clarification_tables' => $schema->array()->items($schema->string()),
        ];
    }
}
