<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Jobs;

use Bolbol\AnalyticsAssistant\Intent\SchemaKeywordBootstrapService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class BootstrapSchemaKeywordsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 2;

    /** @param array<int, string> $allowedTables */
    public function __construct(
        public readonly array $allowedTables = [],
        public readonly bool $force = false,
        public readonly ?int $actorId = null,
    ) {}

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [15, 60];
    }

    public function handle(SchemaKeywordBootstrapService $bootstrapService): void
    {
        $bootstrapService->bootstrapOnce(
            allowedTables: $this->allowedTables,
            force: $this->force,
            actorId: $this->actorId,
        );
    }
}
