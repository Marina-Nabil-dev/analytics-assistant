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

    /** @var string|null */
    public ?string $pendingQuestion = null;

    /** @var array<int, string> */
    public array $candidateTables = [];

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

    public function selectCandidateTable(
        string $chosenTable,
        QuestionSnapshotService $snapshotService,
        ArabicTextNormalizer $normalizer,
        ModelScopeRelationInspector $inspector,
    ): void {
        $questionToRun = trim((string) ($this->pendingQuestion ?? ''));
        $this->pendingQuestion = null;
        $this->candidateTables = [];

        if ($questionToRun === '') {
            return;
        }

        $tablesConfig = $this->buildEffectiveTablesConfig($inspector);
        if (!isset($tablesConfig[$chosenTable])) {
            return;
        }

        $this->tableName = $chosenTable;
        $this->executeQuestionForTable($questionToRun, $chosenTable, $tablesConfig[$chosenTable], $snapshotService, $normalizer);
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
        $isArabic = str_starts_with(strtolower((string) app()->getLocale()), 'ar');

        $this->messages[] = [
            'role' => 'user',
            'text' => $trimmed,
        ];

        $matchedTables = $this->detectMatchingTables($trimmed, $normalizer, $tablesConfig);

        if (count($matchedTables) > 1) {
            $this->pendingQuestion = $trimmed;
            $this->candidateTables = $matchedTables;

            $options = [];
            foreach ($matchedTables as $tbl) {
                $options[] = [
                    'table' => $tbl,
                    'label' => $this->humanizeTableLabel($tbl, $tablesConfig[$tbl] ?? [], $isArabic),
                ];
            }

            $this->messages[] = [
                'role' => 'assistant',
                'type' => 'clarification',
                'text' => $isArabic
                    ? 'يوجد أكثر من مصدر مطابق لسؤالك، تحب نقصد أي واحد؟'
                    : 'Multiple tables match your question. Which one do you mean?',
                'options' => $options,
            ];

            $this->question = '';
            return;
        }

        $targetTable = $matchedTables[0]
            ?? ($this->tableName !== '' && isset($tablesConfig[$this->tableName])
                ? $this->tableName
                : (string) (array_key_first($tablesConfig) ?? ''));

        if ($targetTable === '' || !isset($tablesConfig[$targetTable])) {
            $this->messages[] = [
                'role' => 'assistant',
                'type' => 'notice',
                'text' => $isArabic
                    ? 'لم يتم العثور على جداول أو موديلات. شغّل أمر generate-keywords أولاً.'
                    : 'No models or tables found. Run `php artisan analytics-assistant:generate-keywords` first.',
            ];
            $this->question = '';
            return;
        }

        $this->tableName = $targetTable;
        $this->executeQuestionForTable($trimmed, $targetTable, $tablesConfig[$targetTable], $snapshotService, $normalizer);
        $this->question = '';
    }

    /**
     * @param array<string, mixed> $tableConfig
     */
    private function executeQuestionForTable(
        string $question,
        string $targetTable,
        array $tableConfig,
        QuestionSnapshotService $snapshotService,
        ArabicTextNormalizer $normalizer,
    ): void {
        $currentTables = (array) config('analytics-assistant.tables', []);
        if (!isset($currentTables[$targetTable])) {
            $currentTables[$targetTable] = $tableConfig;
            config(['analytics-assistant.tables' => $currentTables]);
        }

        $detectedScopes = $this->detectScopesFromQuestion($question, $normalizer, $tableConfig);

        $result = $snapshotService->ask(
            question: $question,
            tableName: $targetTable,
            requestedPeriod: $this->period,
            scopes: $detectedScopes,
        );

        $cToday = (float) ($result['counts']['today'] ?? 0);
        $c7 = (float) ($result['counts']['7_days'] ?? 0);
        $c30 = (float) ($result['counts']['30_days'] ?? 0);
        $selectedVal = (float) ($result['value'] ?? $cToday);

        $this->messages[] = [
            'role' => 'assistant',
            'type' => 'stats',
            'period' => $this->period,
            'value' => $selectedVal,
            'counts' => [
                'today' => $cToday,
                '7_days' => $c7,
                '30_days' => $c30,
            ],
        ];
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
     * Returns all matching table names sorted by specificity so overlapping terms (like "ads" vs "product_ads")
     * can be disambiguated when both match.
     *
     * @param array<string, array<string, mixed>> $tablesConfig
     * @return array<int, string>
     */
    private function detectMatchingTables(string $question, ArabicTextNormalizer $normalizer, array $tablesConfig): array
    {
        $normQ = $normalizer->normalize($question)->normalized;
        $lowerQ = mb_strtolower($question, 'UTF-8');
        $scored = [];

        foreach ($tablesConfig as $tbl => $cfg) {
            $candidates = array_merge(
                [(string) $tbl, str_replace('_', ' ', (string) $tbl)],
                (array) ($cfg['keywords'] ?? [])
            );

            $bestScore = 0;
            foreach ($candidates as $kw) {
                $kwStr = trim((string) $kw);
                if ($kwStr === '') {
                    continue;
                }
                $normKw = $normalizer->normalize($kwStr)->normalized;
                $lowerKw = mb_strtolower($kwStr, 'UTF-8');

                $matched = ($normKw !== '' && str_contains($normQ, $normKw)) || str_contains($lowerQ, $lowerKw);
                if ($matched) {
                    $bestScore = max($bestScore, mb_strlen($kwStr, 'UTF-8'));
                }
            }

            if ($bestScore > 0) {
                $scored[(string) $tbl] = $bestScore;
            }
        }

        arsort($scored);

        return array_keys($scored);
    }

    /**
     * @param array<string, mixed> $cfg
     */
    private function humanizeTableLabel(string $tableName, array $cfg, bool $isArabic): string
    {
        if (!empty($cfg['label'])) {
            return (string) $cfg['label'];
        }

        $lower = strtolower($tableName);
        if (str_contains($lower, 'product') && (str_contains($lower, 'ad') || str_contains($lower, 'promo'))) {
            return $isArabic ? 'إعلانات المنتجات' : 'Product Ads';
        }
        if ($lower === 'ads' || str_ends_with($lower, '_ads') || str_starts_with($lower, 'ads_')) {
            return $isArabic ? 'الإعلانات' : 'Ads';
        }

        return str_replace(['_', '-'], ' ', $tableName);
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
            ->limit(2)
            ->get();

        foreach ($rows->reverse() as $row) {
            $this->messages[] = [
                'role' => 'user',
                'text' => (string) $row->normalized_question,
            ];
            $this->messages[] = [
                'role' => 'assistant',
                'type' => 'stats',
                'period' => 'today',
                'value' => (float) $row->count_today,
                'counts' => [
                    'today' => (float) $row->count_today,
                    '7_days' => (float) $row->count_7_days,
                    '30_days' => (float) $row->count_30_days,
                ],
            ];
        }
    }

    public function render(): View
    {
        return view('analytics-assistant::livewire.analytics-hook-widget');
    }
}
