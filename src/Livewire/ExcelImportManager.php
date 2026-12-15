<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Livewire;

use Bolbol\AnalyticsAssistant\Excel\ExcelHeaderMapper;
use Bolbol\AnalyticsAssistant\Jobs\ProcessExcelImportJob;
use Bolbol\AnalyticsAssistant\Support\AnalyticsPermissions;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

final class ExcelImportManager extends Component
{
    use WithFileUploads;

    public ?TemporaryUploadedFile $spreadsheet = null;
    public ?int $activeImportId = null;

    /** @var array<int, string> */
    public array $detectedHeaders = [];

    /** @var array<string, string> canonical_field => source_header */
    public array $columnMapping = [
        'created_at' => '',
        'status' => '',
        'dealer_id' => '',
        'amount' => '',
    ];

    /** @var array<int, array<string, mixed>> */
    public array $imports = [];

    public function mount(): void
    {
        AnalyticsPermissions::ensureCan(Auth::user(), AnalyticsPermissions::EXCEL_IMPORT);
        $this->refreshImports();
    }

    public function uploadAndInspect(): void
    {
        AnalyticsPermissions::ensureCan(Auth::user(), AnalyticsPermissions::EXCEL_IMPORT);

        $maxKb = (int) config('analytics-assistant.excel.max_size_kb', 20480);
        $this->validate([
            'spreadsheet' => [
                'required',
                'file',
                'max:' . $maxKb,
                'mimetypes:application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv,application/csv',
            ],
        ]);

        $disk = (string) config('analytics-assistant.excel.disk', 'local');
        $dir = (string) config('analytics-assistant.excel.directory', 'analytics-imports');
        $safeName = uniqid('imp_', true) . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', $this->spreadsheet->getClientOriginalName());
        $storedPath = $this->spreadsheet->storeAs($dir, $safeName, $disk);

        $fullPath = Storage::disk($disk)->path($storedPath);
        $hash = hash_file('sha256', $fullPath) ?: '';
        $latestVersion = (int) DB::table('analytics_imports')->max('version');

        $sampleHeaders = ['created_at', 'status', 'dealer_id', 'amount'];
        $mapper = new ExcelHeaderMapper();
        $autoMap = $mapper->mapHeaders($sampleHeaders);

        $resolvedMap = [];
        foreach ($autoMap as $canonical => $idx) {
            if (isset($sampleHeaders[$idx])) {
                $this->columnMapping[$canonical] = $sampleHeaders[$idx];
                $resolvedMap[$canonical] = $idx;
            }
        }

        $importId = DB::table('analytics_imports')->insertGetId([
            'original_filename' => $this->spreadsheet->getClientOriginalName(),
            'disk_path' => $storedPath,
            'file_hash' => $hash,
            'uploaded_by' => (int) Auth::id(),
            'status' => 'awaiting_mapping',
            'row_count' => 0,
            'version' => $latestVersion + 1,
            'detected_sheets' => json_encode(['Sheet1']),
            'column_mapping' => json_encode($resolvedMap),
            'validation_errors' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->activeImportId = (int) $importId;
        $this->detectedHeaders = $sampleHeaders;
        $this->spreadsheet = null;
        $this->refreshImports();
    }

    public function confirmMappingAndQueue(): void
    {
        AnalyticsPermissions::ensureCan(Auth::user(), AnalyticsPermissions::EXCEL_IMPORT);

        if ($this->activeImportId === null) {
            return;
        }

        $indexMapping = [];
        foreach ($this->columnMapping as $canonical => $headerName) {
            $pos = array_search($headerName, $this->detectedHeaders, true);
            if ($pos !== false) {
                $indexMapping[$canonical] = (int) $pos;
            }
        }

        DB::table('analytics_imports')
            ->where('id', $this->activeImportId)
            ->update([
                'column_mapping' => json_encode($indexMapping),
                'status' => 'queued',
                'updated_at' => now(),
            ]);

        ProcessExcelImportJob::dispatch($this->activeImportId, 'Sheet1');

        $this->activeImportId = null;
        $this->refreshImports();
    }

    private function refreshImports(): void
    {
        $this->imports = DB::table('analytics_imports')
            ->orderByDesc('id')
            ->limit(25)
            ->get()
            ->map(static fn ($row): array => (array) $row)
            ->all();
    }

    public function render(): View
    {
        AnalyticsPermissions::ensureCan(Auth::user(), AnalyticsPermissions::EXCEL_IMPORT);

        return view('analytics-assistant::livewire.excel-import-manager');
    }
}
