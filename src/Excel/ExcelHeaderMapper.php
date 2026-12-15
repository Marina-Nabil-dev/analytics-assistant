<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Excel;

use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\Common\Creator\ReaderEntityFactory;

final class ExcelHeaderMapper
{
    /** @var array<string, array<int, string>> */
    public const ALIASES = [
        'created_at' => ['created_at', 'created at', 'date', 'تاريخ الإنشاء', 'تاريخ التسجيل', 'التاريخ'],
        'status' => ['status', 'state', 'الحالة', 'حالة'],
        'dealer_id' => ['dealer_id', 'dealer', 'كود التاجر', 'رقم التاجر', 'معرف التاجر'],
        'amount' => ['amount', 'total', 'price', 'القيمة', 'المبلغ', 'الاجمالي', 'الإجمالي'],
    ];

    /**
     * @param array<int, string> $rawHeaders
     * @return array<string, int> canonical_field => column_index
     */
    public function mapHeaders(array $rawHeaders): array
    {
        $mapped = [];

        foreach ($rawHeaders as $index => $header) {
            $clean = mb_strtolower(trim((string) $header), 'UTF-8');
            $clean = str_replace(['أ', 'إ', 'آ', 'ة'], ['ا', 'ا', 'ا', 'ه'], $clean);

            foreach (self::ALIASES as $canonical => $aliases) {
                foreach ($aliases as $alias) {
                    $normAlias = mb_strtolower(trim($alias), 'UTF-8');
                    $normAlias = str_replace(['أ', 'إ', 'آ', 'ة'], ['ا', 'ا', 'ا', 'ه'], $normAlias);
                    if ($clean === $normAlias && !isset($mapped[$canonical])) {
                        $mapped[$canonical] = $index;
                    }
                }
            }
        }

        return $mapped;
    }

    public static function sanitizeCell(mixed $value): string
    {
        $str = trim((string) ($value ?? ''));
        if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str) === 1) {
            $str = "'" . $str;
        }

        return $str;
    }

    /**
     * @param array<string, int> $columnMapping
     */
    public function streamImportRows(
        int $importId,
        string $absoluteFilePath,
        string $sheetName,
        array $columnMapping,
        int $chunkSize = 500
    ): int {
        $reader = ReaderEntityFactory::createXLSXReader();
        $reader->open($absoluteFilePath);

        $rowCount = 0;
        $batch = [];

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                if ($sheet->getName() !== $sheetName) {
                    continue;
                }

                $isHeader = true;
                foreach ($sheet->getRowIterator() as $row) {
                    if ($isHeader) {
                        $isHeader = false;
                        continue;
                    }

                    $cells = array_map(static fn ($c) => $c->getValue(), $row->getCells());
                    $amountRaw = isset($columnMapping['amount'])
                        ? self::sanitizeCell($cells[$columnMapping['amount']] ?? null)
                        : null;
                    $numericAmount = ($amountRaw !== null && $amountRaw !== '' && is_numeric(str_replace(',', '', $amountRaw)))
                        ? (float) str_replace(',', '', $amountRaw)
                        : null;

                    $batch[] = [
                        'import_id' => $importId,
                        'occurred_at' => isset($columnMapping['created_at'])
                            ? self::sanitizeCell($cells[$columnMapping['created_at']] ?? null)
                            : null,
                        'status' => isset($columnMapping['status'])
                            ? self::sanitizeCell($cells[$columnMapping['status']] ?? null)
                            : null,
                        'dealer_id' => isset($columnMapping['dealer_id'])
                            ? self::sanitizeCell($cells[$columnMapping['dealer_id']] ?? null)
                            : null,
                        'amount' => $numericAmount,
                        'raw_payload' => json_encode($cells, JSON_UNESCAPED_UNICODE),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                    $rowCount++;

                    if (count($batch) >= $chunkSize) {
                        DB::table('analytics_import_rows')->insert($batch);
                        $batch = [];
                    }
                }
            }

            if ($batch !== []) {
                DB::table('analytics_import_rows')->insert($batch);
            }
        } finally {
            $reader->close();
        }

        return $rowCount;
    }
}
