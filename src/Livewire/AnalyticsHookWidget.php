<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Livewire;

use Bolbol\AnalyticsAssistant\Normalizers\ArabicTextNormalizer;
use Bolbol\AnalyticsAssistant\Support\ModelScopeRelationInspector;
use Bolbol\AnalyticsAssistant\Support\QuestionSnapshotService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

final class AnalyticsHookWidget extends Component
{
    public bool $isOpen = false;
    public string $question = '';
    public string $tableName = '';
    public string $period = 'today';

    /** @var array<int, array<string, mixed>> */
    public array $messages = [];

    /** @var array<int, string> */
    public array $availableTables = [];

    public function mount(?string $defaultTable = null): void
    {
        $tables = $this->resolveAvailableTables();
        $this->availableTables = $tables;
        $this->tableName = $defaultTable ?: ($tables[0] ?? '');

        $this->loadRecentSnapshots();
    }

    public function toggleDrawer(): void
    {
        $this->isOpen = !$this->isOpen;
    }

    public function askQuestion(
        QuestionSnapshotService $snapshotService,
        ArabicTextNormalizer $normalizer,
        ModelScopeRelationInspector $inspector,
    ): void {
        $trimmed = trim($this->question);
        if ($trimmed === '') {
            return;
        }

        $tablesConfig = $this->buildEffectiveTablesConfig($inspector);
        $this->availableTables = array_keys($tablesConfig);

        $targetTable = $this->detectTableFromQuestion($trimmed, $normalizer, $tablesConfig)
            ?: ($this->tableName !== '' && isset($tablesConfig[$this->tableName])
                ? $this->tableName
                : (string) (array_key_first($tablesConfig) ?? ''));

        if ($targetTable === '' || !isset($tablesConfig[$targetTable])) {
            $this->messages[] = [
                'role' => 'assistant',
                'text' => str_starts_with(strtolower((string) app()->getLocale()), 'ar') ? 'لم يتم العثور على جداول أو موديلات. شغّل أمر generate-keywords أولاً.' : 'No models or tables found. Run `php artisan analytics-assistant:generate-keywords` first.',
                'meta' => null,
            ];
            return;
        }

        $this->tableName = $targetTable;

        // Temporarily ensure runtime config has the resolved table config so QuestionSnapshotService can query it
        $currentTables = (array) config('analytics-assistant.tables', []);
        if (!isset($currentTables[$targetTable])) {
            $currentTables[$targetTable] = $tablesConfig[$targetTable];
            config(['analytics-assistant.tables' => $currentTables]);
        }

        $detectedScopes = $this->detectScopesFromQuestion($trimmed, $normalizer, $tablesConfig[$targetTable]);

        $this->messages[] = [
            'role' => 'user',
            'text' => $trimmed,
            'meta' => null,
        ];

        $result = $snapshotService->ask(
            question: $trimmed,
            tableName: $targetTable,
            requestedPeriod: $this->period,
            scopes: $detectedScopes,
        );

        $val = $result['value'] ?? 0;
        $cToday = $result['counts']['today'] ?? 0;
        $c7 = $result['counts']['7_days'] ?? 0;
        $c30 = $result['counts']['30_days'] ?? 0;

        $isArabic = str_starts_with(strtolower((string) app()->getLocale()), 'ar');
        $resultText = $isArabic
            ? "النتيجة ({$this->period}): {$val} — (اليوم: {$cToday} | 7 أيام: {$c7} | 30 يوم: {$c30})"
            : "Result ({$this->period}): {$val} — (Today: {$cToday} | 7d: {$c7} | 30d: {$c30})";

        $this->messages[] = [
            'role' => 'assistant',
            'text' => $resultText,
            'meta' => [
                'metric_key' => $result['metric_key'] ?? null,
                'from_cache' => $result['from_cache'] ?? false,
                'synced_at' => $result['synced_at'] ?? null,
            ],
        ];

        $this->question = '';
    }

    /**
     * @return array<int, string>
     */
    private function resolveAvailableTables(): array
    {
        $configTables = array_keys((array) config('analytics-assistant.tables', []));
        if ($configTables !== []) {
            return $configTables;
        }

        $keywordsPath = (string) config('analytics-assistant.keywords_path', storage_path('app/analytics-assistant/keywords.json'));
        if (is_file($keywordsPath)) {
            $decoded = json_decode(file_get_contents($keywordsPath) ?: '', true);
            if (is_array($decoded) && isset($decoded['tables']) && is_array($decoded['tables']) && $decoded['tables'] !== []) {
                return array_keys($decoded['tables']);
            }
        }

        return [];
    }

    /**
     * Builds table configurations from config/analytics-assistant.php,
     * falling back to keywords.json and auto-inspecting Eloquent models if needed.
     *
     * @return array<string, array<string, mixed>>
     */
    private function buildEffectiveTablesConfig(ModelScopeRelationInspector $inspector): array
    {
        $configured = (array) config('analytics-assistant.tables', []);
        $effective = [];

        $keywordsPath = (string) config('analytics-assistant.keywords_path', storage_path('app/analytics-assistant/keywords.json'));
        $keywordsData = is_file($keywordsPath)
            ? (json_decode(file_get_contents($keywordsPath) ?: '', true) ?? [])
            : [];

        if (isset($keywordsData['tables']) && is_array($keywordsData['tables'])) {
            foreach ($keywordsData['tables'] as $tbl => $meta) {
                if (!is_array($meta) || empty($meta['model'])) {
                    continue;
                }

                $scopes = [];
                foreach ((array) ($meta['scopes'] ?? []) as $scopeName => $scopeInfo) {
                    $scopes[(string) $scopeName] = null;
                }

                $effective[(string) $tbl] = [
                    'model' => (string) $meta['model'],
                    'date_column' => (string) ($meta['date_column'] ?? 'created_at'),
                    'scopes' => $scopes,
                    'relations' => [],
                    'extra_wheres' => [],
                    'keywords' => (array) ($meta['keywords'] ?? []),
                    'scope_keywords' => $meta['scopes'] ?? [],
                ];
            }
        }

        if ($effective === []) {
            $modelsDir = (string) config('analytics-assistant.models_directory', app_path('Models'));
            $inspected = $inspector->inspect($modelsDir, $configured);
            foreach ($inspected as $tbl => $info) {
                $scopes = [];
                foreach ((array) ($info['scopes'] ?? []) as $scopeName => $scopeInfo) {
                    $scopes[(string) $scopeName] = null;
                }

                $effective[(string) $tbl] = [
                    'model' => (string) $info['model'],
                    'date_column' => (string) ($info['date_column'] ?? 'created_at'),
                    'scopes' => $scopes,
                    'relations' => [],
                    'extra_wheres' => [],
                    'keywords' => [$tbl, str_replace('_', ' ', (string) $tbl)],
                    'scope_keywords' => [],
                ];
            }
        }

        foreach ($configured as $tbl => $cfg) {
            if (!is_array($cfg) || empty($cfg['model'])) {
                continue;
            }
            $effective[(string) $tbl] = array_merge($effective[(string) $tbl] ?? [], $cfg);
        }

        return $effective;
    }

    /**
     * @param array<string, array<string, mixed>> $tablesConfig
     */
    private function detectTableFromQuestion(string $question, ArabicTextNormalizer $normalizer, array $tablesConfig): ?string
    {
        $normQ = $normalizer->normalize($question)->normalized;
        $lowerQ = mb_strtolower($question, 'UTF-8');

        foreach ($tablesConfig as $tbl => $cfg) {
            $candidates = array_merge(
                [(string) $tbl, str_replace('_', ' ', (string) $tbl)],
                (array) ($cfg['keywords'] ?? [])
            );

            foreach ($candidates as $kw) {
                $kwStr = trim((string) $kw);
                if ($kwStr === '') {
                    continue;
                }
                $normKw = $normalizer->normalize($kwStr)->normalized;
                if (($normKw !== '' && str_contains($normQ, $normKw)) || str_contains($lowerQ, mb_strtolower($kwStr, 'UTF-8'))) {
                    return (string) $tbl;
                }
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $tableCfg
     * @return array<int, string>
     */
    private function detectScopesFromQuestion(string $question, ArabicTextNormalizer $normalizer, array $tableCfg): array
    {
        $allowedScopes = array_keys((array) ($tableCfg['scopes'] ?? []));
        if ($allowedScopes === []) {
            return [];
        }

        $normQ = $normalizer->normalize($question)->normalized;
        $lowerQ = mb_strtolower($question, 'UTF-8');
        $matched = [];
        $scopeKwMap = (array) ($tableCfg['scope_keywords'] ?? []);

        foreach ($allowedScopes as $scopeName) {
            $keywords = [(string) $scopeName, str_replace('_', ' ', (string) $scopeName)];
            if (isset($scopeKwMap[$scopeName]['keywords']) && is_array($scopeKwMap[$scopeName]['keywords'])) {
                $keywords = array_merge($keywords, $scopeKwMap[$scopeName]['keywords']);
            }

            foreach ($keywords as $kw) {
                $kwStr = trim((string) $kw);
                if ($kwStr === '') {
                    continue;
                }
                $normKw = $normalizer->normalize($kwStr)->normalized;
                if (($normKw !== '' && str_contains($normQ, $normKw)) || str_contains($lowerQ, mb_strtolower($kwStr, 'UTF-8'))) {
                    $matched[] = (string) $scopeName;
                    break;
                }
            }
        }

        return array_values(array_unique($matched));
    }

    private function loadRecentSnapshots(): void
    {
        $rows = DB::table('analytics_question_snapshots')
            ->orderByDesc('updated_at')
            ->limit(4)
            ->get();

        foreach ($rows->reverse() as $row) {
            $this->messages[] = [
                'role' => 'assistant',
                'text' => "{$row->normalized_question}: Today {$row->count_today} | 7d {$row->count_7_days} | 30d {$row->count_30_days}",
                'meta' => [
                    'metric_key' => $row->metric_key,
                    'from_cache' => true,
                    'synced_at' => $row->synced_at,
                ],
            ];
        }
    }

    public function render(): View
    {
        return view('analytics-assistant::livewire.analytics-hook-widget');
    }
}
