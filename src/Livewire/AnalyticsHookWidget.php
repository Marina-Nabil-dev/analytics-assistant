<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Livewire;

use Bolbol\AnalyticsAssistant\Normalizers\ArabicTextNormalizer;
use Bolbol\AnalyticsAssistant\Support\ModelScopeRelationInspector;
use Bolbol\AnalyticsAssistant\Support\QueryResolverEngine;
use Bolbol\AnalyticsAssistant\Support\QuestionSnapshotService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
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

    /** @var array<int, string> */
    public array $suggestedQuestions = [];

    public function mount(?string $defaultTable = null): void
    {
        $tables = $this->resolveAvailableTables();
        $this->availableTables = $tables;
        $this->tableName = $defaultTable ?: ($tables[0] ?? '');

        $this->messages = [];
        $this->refreshSuggestedQuestions();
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
        ?QueryResolverEngine $engine = null,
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

                $resolver = $engine ?? app(QueryResolverEngine::class);
        $parsed = $resolver->parse($trimmed, $tablesConfig);
        $matchedTables = $parsed['matched_tables'] !== []
            ? $parsed['matched_tables']
            : $this->detectMatchingTables($trimmed, $normalizer, $tablesConfig);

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
        $this->executeQuestionForTable(
            $trimmed,
            $targetTable,
            $tablesConfig[$targetTable],
            $snapshotService,
            $normalizer,
            $parsed['scopes'] ?? [],
            $parsed['filters'] ?? [],
            $parsed['period'] ?? null,
        );
        $this->question = '';
        $this->refreshSuggestedQuestions();
    }

    /**
     * @param array<string, mixed> $tableConfig
     * @param array<int, string> $resolvedScopes
     * @param array<string, mixed> $resolvedFilters
     */
    private function executeQuestionForTable(
        string $question,
        string $targetTable,
        array $tableConfig,
        QuestionSnapshotService $snapshotService,
        ArabicTextNormalizer $normalizer,
        array $resolvedScopes = [],
        array $resolvedFilters = [],
        ?string $resolvedPeriod = null,
    ): void {
        $currentTables = (array) config('analytics-assistant.tables', []);
        if (!isset($currentTables[$targetTable])) {
            $currentTables[$targetTable] = $tableConfig;
            config(['analytics-assistant.tables' => $currentTables]);
        }

        $detectedScopes = $resolvedScopes !== []
            ? $resolvedScopes
            : $this->detectScopesFromQuestion($question, $normalizer, $tableConfig);
        $detectedPeriod = $resolvedPeriod ?? $this->detectPeriodFromQuestion($question, $normalizer);

        try {
            $result = $snapshotService->ask(
                question: $question,
                tableName: $targetTable,
                requestedPeriod: $detectedPeriod ?? 'all',
                scopes: $detectedScopes,
                filters: $resolvedFilters,
            );
        } catch (\Throwable $e) {
            $isArabicErr = str_starts_with(strtolower((string) app()->getLocale()), 'ar');
            $this->messages[] = [
                'role' => 'assistant',
                'type' => 'notice',
                'text' => $isArabicErr
                    ? 'تعذر جلب الإحصائية حالياً: ' . $e->getMessage()
                    : 'Could not fetch count right now: ' . $e->getMessage(),
            ];
            return;
        }

        $cToday = (float) ($result['counts']['today'] ?? 0);
        $c7 = (float) ($result['counts']['7_days'] ?? 0);
        $c30 = (float) ($result['counts']['30_days'] ?? 0);

        $isArabic = str_starts_with(strtolower((string) app()->getLocale()), 'ar');
        $fmt = static fn (float $n): string => floor($n) == $n ? number_format((int) $n) : number_format($n, 2);

        $entitySingularAr = $this->entityLabel($targetTable, $tableConfig, true, false);
        $entityPluralAr = $this->entityLabel($targetTable, $tableConfig, true, true);
        $entitySingularEn = $this->entityLabel($targetTable, $tableConfig, false, false);
        $entityPluralEn = $this->entityLabel($targetTable, $tableConfig, false, true);

        if ($detectedPeriod === 'today') {
            $valStr = $fmt($cToday);
            $text = $isArabic ? "اليوم: {$valStr}" : "Today: {$valStr}";
        } elseif ($detectedPeriod === 'last_7_days') {
            $valStr = $fmt($c7);
            $text = $isArabic ? "آخر 7 أيام: {$valStr}" : "Last 7 days: {$valStr}";
        } elseif ($detectedPeriod === 'last_30_days') {
            $valStr = $fmt($c30);
            $text = $isArabic ? "آخر 30 يوم: {$valStr}" : "Last 30 days: {$valStr}";
        } else {
            $cAll = (float) ($result['counts']['all'] ?? $result['value'] ?? 0);
            $val = (float) ($result['value'] ?? $cAll);
            $valStr = $fmt($val);
            $isSingle = ($val === 1.0);
            $text = $isArabic
                ? "{$valStr} {$entitySingularAr}"
                : ($isSingle ? "{$valStr} {$entitySingularEn}" : "{$valStr} {$entityPluralEn}");
        }

        $this->messages[] = [
            'role' => 'assistant',
            'type' => 'reply',
            'text' => $text,
        ];
    }
    private function detectPeriodFromQuestion(string $question, ArabicTextNormalizer $normalizer): ?string
    {
        $norm = $normalizer->normalize($question)->normalized;
        $lower = mb_strtolower($question, 'UTF-8');

        if (
            str_contains($norm, 'اليوم') ||
            str_contains($norm, 'النهارده') ||
            str_contains($norm, 'انهارده') ||
            str_contains($lower, 'today')
        ) {
            return 'today';
        }

        if (
            str_contains($norm, '7 ايام') ||
            str_contains($norm, '7 يوم') ||
            str_contains($norm, 'اسبوع') ||
            str_contains($lower, '7 days') ||
            str_contains($lower, '7d') ||
            str_contains($lower, 'week')
        ) {
            return 'last_7_days';
        }

        if (
            str_contains($norm, '30 يوم') ||
            str_contains($norm, '30 ايام') ||
            str_contains($norm, 'شهر') ||
            str_contains($lower, '30 days') ||
            str_contains($lower, '30d') ||
            str_contains($lower, 'month')
        ) {
            return 'last_30_days';
        }

        return null;
    }

    /**
     * @param array<string, mixed> $cfg
     */
    private function entityLabel(string $tableName, array $cfg, bool $isArabic, bool $plural): string
    {
        if ($isArabic && !empty($cfg['label_ar'])) {
            return (string) $cfg['label_ar'];
        }
        if (!$isArabic && !empty($cfg['label_en'])) {
            return (string) $cfg['label_en'];
        }
        if (!empty($cfg['label'])) {
            return (string) $cfg['label'];
        }

        $lower = strtolower($tableName);
        if (str_contains($lower, 'product') && (str_contains($lower, 'ad') || str_contains($lower, 'promo'))) {
            return $isArabic
                ? ($plural ? 'إعلانات منتجات' : 'إعلان منتج')
                : ($plural ? 'product ads' : 'product ad');
        }
        if ($lower === 'ads' || str_ends_with($lower, '_ads') || str_starts_with($lower, 'ads_')) {
            return $isArabic
                ? ($plural ? 'إعلان' : 'إعلان')
                : ($plural ? 'ads' : 'ad');
        }

        $clean = str_replace(['_', '-'], ' ', $tableName);
        return $clean;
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
        if (!is_file($keywordsPath)) {
            return [];
        }

        $size = @filesize($keywordsPath);
        $mtime = @filemtime($keywordsPath) ?: 0;
        if (is_int($size) && $size > 1048576) {
            // Avoid loading multi-megabyte keywords.json into PHP memory during web/Livewire requests
            return [];
        }

        $cacheKey = 'analytics_hook_tables:' . md5($keywordsPath . '|' . $mtime . '|' . (string) $size);

        return (array) Cache::remember($cacheKey, 600, static function () use ($keywordsPath): array {
            $raw = @file_get_contents($keywordsPath);
            if (!is_string($raw) || $raw === '') {
                return [];
            }
            $decoded = json_decode($raw, true);
            unset($raw);
            if (is_array($decoded) && isset($decoded['tables']) && is_array($decoded['tables']) && $decoded['tables'] !== []) {
                return array_keys($decoded['tables']);
            }
            return [];
        });
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function buildEffectiveTablesConfig(ModelScopeRelationInspector $inspector): array
    {
        $configured = (array) config('analytics-assistant.tables', []);
        $keywordsPath = (string) config('analytics-assistant.keywords_path', storage_path('app/analytics-assistant/keywords.json'));
        $size = is_file($keywordsPath) ? (@filesize($keywordsPath) ?: 0) : 0;
        $mtime = is_file($keywordsPath) ? (@filemtime($keywordsPath) ?: 0) : 0;
        $cacheKey = 'analytics_hook_effective_cfg:' . md5($keywordsPath . '|' . $mtime . '|' . (string) $size . '|' . serialize(array_keys($configured)));

        $effective = (array) Cache::remember($cacheKey, 600, function () use ($configured, $keywordsPath, $size, $inspector): array {
            $built = [];

            if (is_file($keywordsPath) && (!is_int($size) || $size <= 1048576)) {
                $raw = @file_get_contents($keywordsPath);
                $keywordsData = (is_string($raw) && $raw !== '') ? (json_decode($raw, true) ?? []) : [];
                unset($raw);

                if (isset($keywordsData['tables']) && is_array($keywordsData['tables'])) {
                    foreach ($keywordsData['tables'] as $tbl => $meta) {
                        if (!is_array($meta) || empty($meta['model'])) {
                            continue;
                        }

                        $scopes = [];
                        foreach ((array) ($meta['scopes'] ?? []) as $scopeName => $scopeInfo) {
                            $scopes[(string) $scopeName] = null;
                        }

                        $columnsList = is_array($meta['columns'] ?? null)
                            ? array_keys($meta['columns'])
                            : [];

                        $built[(string) $tbl] = [
                            'model' => (string) $meta['model'],
                            'label_ar' => $meta['label_ar'] ?? null,
                            'label_en' => $meta['label_en'] ?? null,
                            'date_column' => (string) ($meta['date_column'] ?? 'created_at'),
                            'columns' => $columnsList,
                            'scopes' => $scopes,
                            'relations' => $meta['relations'] ?? [],
                            'extra_wheres' => [],
                            'keywords' => array_slice((array) ($meta['keywords'] ?? []), 0, 50),
                            'scope_keywords' => $meta['scopes'] ?? [],
                        ];
                    }
                }
                unset($keywordsData);
            }

            if ($built === []) {
                $modelsDir = (string) config('analytics-assistant.models_directory', app_path('Models'));
                $inspected = $inspector->inspect($modelsDir, $configured);
                foreach ($inspected as $tbl => $info) {
                    $scopes = [];
                    foreach ((array) ($info['scopes'] ?? []) as $scopeName => $scopeInfo) {
                        $scopes[(string) $scopeName] = null;
                    }

                    $built[(string) $tbl] = [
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

            return $built;
        });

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
        if ($isArabic && !empty($cfg['label_ar'])) {
            return (string) $cfg['label_ar'];
        }
        if (!$isArabic && !empty($cfg['label_en'])) {
            return (string) $cfg['label_en'];
        }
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

        $modelClass = (string) ($tableCfg['model'] ?? '');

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
                    $scopeMethod = 'scope' . ucfirst((string) $scopeName);
                    if ($modelClass === '' || !class_exists($modelClass) || method_exists($modelClass, $scopeMethod)) {
                        $matched[] = (string) $scopeName;
                    }
                    break;
                }
            }
        }

        return array_values(array_unique($matched));
    }

    public function askSuggestion(
        string $suggestion,
        QuestionSnapshotService $snapshotService,
        ArabicTextNormalizer $normalizer,
        ModelScopeRelationInspector $inspector,
    ): void {
        $this->question = $suggestion;
        $this->askQuestion($snapshotService, $normalizer, $inspector);
        $this->refreshSuggestedQuestions();
    }

    private function refreshSuggestedQuestions(): void
    {
        $isArabic = str_starts_with(strtolower((string) app()->getLocale()), 'ar');
        $tables = $this->availableTables !== [] ? $this->availableTables : $this->resolveAvailableTables();

        if ($tables === []) {
            $this->suggestedQuestions = $isArabic
                ? ['كم إعلان اليوم؟', 'إحصائيات آخر 7 أيام', 'إجمالي آخر 30 يوم']
                : ['How many ads today?', 'Stats for last 7 days', 'Total in last 30 days'];
            return;
        }

        $suggestions = [];
        foreach (array_slice($tables, 0, 2) as $tbl) {
            $lower = strtolower((string) $tbl);
            if ($isArabic) {
                if (str_contains($lower, 'product') && (str_contains($lower, 'ad') || str_contains($lower, 'promo'))) {
                    $suggestions[] = 'كم إعلان منتجات اليوم؟';
                    $suggestions[] = 'إعلانات المنتجات آخر 7 أيام';
                } elseif ($lower === 'ads' || str_ends_with($lower, '_ads') || str_starts_with($lower, 'ads_')) {
                    $suggestions[] = 'كم إعلان اليوم؟';
                    $suggestions[] = 'إحصائيات الإعلانات آخر 30 يوم';
                } else {
                    $clean = str_replace(['_', '-'], ' ', (string) $tbl);
                    $suggestions[] = "كم عدد {$clean} اليوم؟";
                }
            } else {
                $clean = str_replace(['_', '-'], ' ', (string) $tbl);
                $suggestions[] = "How many {$clean} today?";
                $suggestions[] = "{$clean} last 7 days";
            }
        }

        $this->suggestedQuestions = array_values(array_unique(array_slice($suggestions, 0, 4)));
    }

    public function render(): View
    {
        return view('analytics-assistant::livewire.analytics-hook-widget');
    }
}