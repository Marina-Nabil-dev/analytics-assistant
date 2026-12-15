<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Jobs;

use Bolbol\AnalyticsAssistant\Excel\ExcelHeaderMapper;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class ProcessExcelImportJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly int $importId,
        public readonly string $sheetName = 'Sheet1',
    ) {}

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [10, 30, 90];
    }

    public function handle(ExcelHeaderMapper $mapper): void
    {
        $lock = Cache::lock("analytics-assistant:excel-import:{$this->importId}", 120);

        $lock->block(10, function () use ($mapper): void {
            $import = DB::table('analytics_imports')->where('id', $this->importId)->first();
            if ($import === null || $import->status === 'completed') {
                return;
            }

            DB::table('analytics_imports')
                ->where('id', $this->importId)
                ->update(['status' => 'processing', 'updated_at' => now()]);

            try {
                $disk = (string) config('analytics-assistant.excel.disk', 'local');
                $fullPath = Storage::disk($disk)->path((string) $import->disk_path);

                $mapping = is_string($import->column_mapping)
                    ? (json_decode($import->column_mapping, true) ?? [])
                    : [];

                $chunkSize = (int) config('analytics-assistant.excel.chunk_size', 500);

                DB::table('analytics_import_rows')->where('import_id', $this->importId)->delete();

                $count = $mapper->streamImportRows(
                    importId: $this->importId,
                    absoluteFilePath: $fullPath,
                    sheetName: $this->sheetName,
                    columnMapping: $mapping,
                    chunkSize: $chunkSize,
                );

                DB::table('analytics_metric_snapshots')
                    ->where('source', 'excel')
                    ->where('import_id', $this->importId)
                    ->delete();

                DB::table('analytics_imports')
                    ->where('id', $this->importId)
                    ->update([
                        'status' => 'completed',
                        'row_count' => $count,
                        'imported_at' => now(),
                        'updated_at' => now(),
                    ]);
            } catch (Throwable $e) {
                DB::table('analytics_imports')
                    ->where('id', $this->importId)
                    ->update([
                        'status' => 'failed',
                        'validation_errors' => json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE),
                        'updated_at' => now(),
                    ]);

                throw $e;
            }
        });
    }
}
