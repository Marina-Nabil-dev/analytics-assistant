<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Support;

use Bolbol\AnalyticsAssistant\Normalizers\ArabicTextNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

final class QueryResolverEngine
{
    public function __construct(
        private readonly ArabicTextNormalizer $normalizer,
    ) {}

    /**
     * Breaks a question into tokens/keywords, resolves the primary counted table/model
     * (treating secondary related entity words like "التجار" in "منتجات التجار" as relation filters
     * rather than ambiguous competing models), and maps remaining terms into scopes and filters.
     *
     * @param array<string, array<string, mixed>> $tablesConfig
     * @return array{
     *     matched_tables: array<int, string>,
     *     tokens: array<int, string>,
     *     scopes: array<int, string>,
     *     filters: array<string, mixed>,
     *     period: ?string
     * }
     */
    public function parse(string $question, array $tablesConfig): array
    {
        $normResult = $this->normalizer->normalize($question);
        $normQ = $normResult->normalized;
        $lowerQ = mb_strtolower($question, 'UTF-8');

        $tokens = $this->extractKeywords($normQ, $lowerQ);
        $scoredTables = $this->scoreTables($normQ, $lowerQ, $tokens, $tablesConfig);
        $period = $this->detectPeriod($normQ, $lowerQ);

        $primaryTable = $this->pickPrimaryTable($normQ, $lowerQ, $scoredTables, $tablesConfig);
        $matchedTables = $primaryTable !== '' ? [$primaryTable] : [];

        $tableCfg = $primaryTable !== '' ? ($tablesConfig[$primaryTable] ?? []) : [];

        $scopes = $this->resolveScopes($normQ, $lowerQ, $tokens, $tableCfg);
        $filters = $this->resolveFilters($normQ, $lowerQ, $tokens, $tableCfg, $scopes, $scoredTables, $primaryTable);

        return [
            'matched_tables' => $matchedTables,
            'tokens' => $tokens,
            'scopes' => $scopes,
            'filters' => $filters,
            'period' => $period,
        ];
    }

    /**
     * Applies resolved scopes and column/relation filters safely onto an Eloquent builder.
     *
     * @param array<string, mixed> $tableConfig
     * @param array<int, string> $scopes
     * @param array<string, mixed> $filters
     */
    public function applyToBuilder(
        Builder $query,
        array $tableConfig,
        array $scopes = [],
        array $filters = [],
    ): Builder {
        $modelClass = (string) ($tableConfig['model'] ?? '');
        $allowedScopes = (array) ($tableConfig['scopes'] ?? []);
        $relationsConfig = (array) ($tableConfig['relations'] ?? []);
        $extraWheres = (array) ($tableConfig['extra_wheres'] ?? []);

        foreach ($scopes as $scopeName) {
            $scopeKey = (string) $scopeName;
            if (!array_key_exists($scopeKey, $allowedScopes)) {
                continue;
            }

            $scopeMethod = 'scope' . Str::studly($scopeKey);
            if ($modelClass !== '' && class_exists($modelClass) && !method_exists($modelClass, $scopeMethod)) {
                continue;
            }

            $scopeDefinition = $allowedScopes[$scopeKey];
            if (is_string($scopeDefinition)) {
                $query->{$scopeDefinition}();
            } elseif (is_array($scopeDefinition)) {
                $query->{$scopeKey}(...array_values($scopeDefinition));
            } else {
                $query->{$scopeKey}();
            }
        }

        foreach ($extraWheres as $where) {
            if (!is_array($where) || empty($where['column'])) {
                continue;
            }
            $query->where(
                (string) $where['column'],
                (string) ($where['operator'] ?? '='),
                $where['value'] ?? null
            );
        }

        $tableColumns = $this->resolveTableColumns($modelClass, $tableConfig);

        foreach ($filters as $filterKey => $filterValue) {
            if ($filterValue === null || $filterValue === '') {
                continue;
            }

            if (str_starts_with((string) $filterKey, '__relation_has:')) {
                $relationName = substr((string) $filterKey, strlen('__relation_has:'));
                if ($relationName !== '' && $this->modelHasRelation($modelClass, $relationName)) {
                    $query->has($relationName);
                }
                continue;
            }

            if (isset($relationsConfig[$filterKey]) && is_array($relationsConfig[$filterKey])) {
                $rel = $relationsConfig[$filterKey];
                $relationName = (string) ($rel['relation'] ?? '');
                $relationColumn = (string) ($rel['column'] ?? '');
                if ($relationName !== '' && $relationColumn !== '') {
                    $query->whereHas($relationName, static function (Builder $relQuery) use ($relationColumn, $filterValue): void {
                        if (is_array($filterValue)) {
                            $relQuery->whereIn($relationColumn, $filterValue);
                        } else {
                            $relQuery->where($relationColumn, $filterValue);
                        }
                    });
                }
                continue;
            }

            if ($tableColumns !== [] && !in_array((string) $filterKey, $tableColumns, true)) {
                continue;
            }

            if (is_array($filterValue)) {
                $query->whereIn((string) $filterKey, $filterValue);
            } else {
                $query->where((string) $filterKey, $filterValue);
            }
        }

        return $query;
    }

    /**
     * @return array<int, string>
     */
    private function extractKeywords(string $normQ, string $lowerQ): array
    {
        $stopWords = [
            'كم', 'كام', 'عدد', 'اعرف', 'عايز', 'عايزة', 'عاوز', 'عاوزة', 'ما', 'هو', 'هي',
            'في', 'من', 'على', 'عن', 'الى', 'إلى', 'عندي', 'عنا', 'لدينا', 'اللي', 'التي', 'الذي',
            'ده', 'دي', 'دا', 'هذا', 'هذه', 'تلك', 'بتاع', 'بتاعة', 'بتاعت', 'خاص', 'خاصة',
            'how', 'many', 'much', 'count', 'of', 'the', 'a', 'an', 'in', 'on', 'for', 'at', 'to', 'is', 'are', 'my',
        ];

        $combined = preg_replace('/[^\p{L}\p{N}\s_]+/u', ' ', $normQ . ' ' . $lowerQ) ?? '';
        $parts = preg_split('/\s+/u', trim($combined)) ?: [];

        $keywords = [];
        foreach ($parts as $part) {
            $clean = trim($part);
            if ($clean === '' || mb_strlen($clean, 'UTF-8') < 2) {
                continue;
            }
            if (in_array($clean, $stopWords, true)) {
                continue;
            }
            $keywords[] = $clean;
        }

        return array_values(array_unique($keywords));
    }

    /**
     * @param array<string, array<string, mixed>> $tablesConfig
     * @param array<int, string> $tokens
     * @return array<string, int>
     */
    private function scoreTables(string $normQ, string $lowerQ, array $tokens, array $tablesConfig): array
    {
        $scored = [];

        foreach ($tablesConfig as $tbl => $cfg) {
            $candidates = array_merge(
                [
                    (string) $tbl,
                    str_replace('_', ' ', (string) $tbl),
                    Str::singular((string) $tbl),
                    (string) ($cfg['label_ar'] ?? ''),
                    (string) ($cfg['label_en'] ?? ''),
                ],
                (array) ($cfg['keywords'] ?? [])
            );

            $bestScore = 0;
            foreach ($candidates as $kw) {
                $kwStr = trim((string) $kw);
                if ($kwStr === '') {
                    continue;
                }
                $normKw = $this->normalizer->normalize($kwStr)->normalized;
                $lowerKw = mb_strtolower($kwStr, 'UTF-8');

                $matched = ($normKw !== '' && $this->containsTerm($normQ, $tokens, $normKw))
                    || ($lowerKw !== '' && $this->containsTerm($lowerQ, $tokens, $lowerKw));

                if ($matched) {
                    $bestScore = max($bestScore, mb_strlen($kwStr, 'UTF-8'));
                }
            }

            if ($bestScore > 0) {
                $scored[(string) $tbl] = $bestScore;
            }
        }

        arsort($scored);

        return $scored;
    }

    /**
     * Picks the primary counted table from scored matches.
     * When multiple tables appear (e.g. "منتجات التجار" -> products + dealers),
     * the first mentioned counted entity in the question (or highest-scoring primary entity) wins.
     *
     * @param array<string, int> $scoredTables
     * @param array<string, array<string, mixed>> $tablesConfig
     */
    private function pickPrimaryTable(string $normQ, string $lowerQ, array $scoredTables, array $tablesConfig): string
    {
        if ($scoredTables === []) {
            return (string) (array_key_first($tablesConfig) ?? '');
        }

        $earliestPos = [];
        foreach ($scoredTables as $tbl => $score) {
            $cfg = $tablesConfig[$tbl] ?? [];
            $candidates = array_merge(
                [(string) $tbl, str_replace('_', ' ', (string) $tbl), (string) ($cfg['label_ar'] ?? '')],
                (array) ($cfg['keywords'] ?? [])
            );

            $minPos = null;
            foreach ($candidates as $kw) {
                $kwStr = trim((string) $kw);
                if ($kwStr === '') {
                    continue;
                }
                $normKw = $this->normalizer->normalize($kwStr)->normalized;
                if ($normKw !== '') {
                    $pos = mb_strpos($normQ, $normKw, 0, 'UTF-8');
                    if ($pos !== false && ($minPos === null || $pos < $minPos)) {
                        $minPos = $pos;
                    }
                }
                $lowerKw = mb_strtolower($kwStr, 'UTF-8');
                $posEn = mb_strpos($lowerQ, $lowerKw, 0, 'UTF-8');
                if ($posEn !== false && ($minPos === null || $posEn < $minPos)) {
                    $minPos = $posEn;
                }
            }

            if ($minPos !== null) {
                $earliestPos[$tbl] = $minPos;
            }
        }

        if ($earliestPos !== []) {
            asort($earliestPos);
            $firstTable = (string) array_key_first($earliestPos);
            if ($firstTable !== '') {
                return $firstTable;
            }
        }

        return (string) array_key_first($scoredTables);
    }

    /**
     * @param array<int, string> $tokens
     */
    private function containsTerm(string $haystack, array $tokens, string $needle): bool
    {
        if ($needle === '') {
            return false;
        }

        if (str_contains($haystack, $needle)) {
            return true;
        }

        foreach ($tokens as $tok) {
            if ($tok === $needle || str_starts_with($tok, $needle) || str_starts_with($needle, $tok)) {
                if (mb_strlen($tok, 'UTF-8') >= 3) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $tableCfg
     * @param array<int, string> $tokens
     * @return array<int, string>
     */
    private function resolveScopes(string $normQ, string $lowerQ, array $tokens, array $tableCfg): array
    {
        $allowedScopes = array_keys((array) ($tableCfg['scopes'] ?? []));
        if ($allowedScopes === []) {
            return [];
        }

        $modelClass = (string) ($tableCfg['model'] ?? '');
        $scopeKwMap = (array) ($tableCfg['scope_keywords'] ?? []);
        $matched = [];

        foreach ($allowedScopes as $scopeName) {
            $scopeStr = (string) $scopeName;
            $scopeMethod = 'scope' . Str::studly($scopeStr);
            if ($modelClass !== '' && class_exists($modelClass) && !method_exists($modelClass, $scopeMethod)) {
                continue;
            }

            $keywords = array_merge(
                [$scopeStr, str_replace('_', ' ', $scopeStr)],
                $this->defaultAttributeSynonyms($scopeStr),
                (array) ($scopeKwMap[$scopeStr]['keywords'] ?? [])
            );

            foreach ($keywords as $kw) {
                $kwStr = trim((string) $kw);
                if ($kwStr === '') {
                    continue;
                }
                $normKw = $this->normalizer->normalize($kwStr)->normalized;
                $lowerKw = mb_strtolower($kwStr, 'UTF-8');

                if (($normKw !== '' && $this->containsTerm($normQ, $tokens, $normKw))
                    || ($lowerKw !== '' && $this->containsTerm($lowerQ, $tokens, $lowerKw))) {
                    $matched[] = $scopeStr;
                    break;
                }
            }
        }

        return array_values(array_unique($matched));
    }

    /**
     * Maps secondary related tables (like "التجار" in "عدد منتجات التجار") to relations on the primary model,
     * and maps remaining attribute words (used/new/published/etc.) to columns.
     *
     * @param array<string, mixed> $tableCfg
     * @param array<int, string> $tokens
     * @param array<int, string> $alreadyMatchedScopes
     * @param array<string, int> $scoredTables
     * @return array<string, mixed>
     */
    private function resolveFilters(
        string $normQ,
        string $lowerQ,
        array $tokens,
        array $tableCfg,
        array $alreadyMatchedScopes,
        array $scoredTables = [],
        string $primaryTable = '',
    ): array {
        $modelClass = (string) ($tableCfg['model'] ?? '');
        $filters = [];

        // Secondary tables mentioned in the same question -> apply `whereHas(<relation>)` if relation exists on primary model
        foreach (array_keys($scoredTables) as $otherTable) {
            if ($otherTable === $primaryTable) {
                continue;
            }
            $relName = $this->findRelationForTable($modelClass, $otherTable);
            if ($relName !== null) {
                $filters['__relation_has:' . $relName] = true;
            }
        }

        $columns = $this->resolveTableColumns($modelClass, $tableCfg);
        if ($columns === []) {
            return $filters;
        }

        $hasScope = static fn (string $needle): bool => in_array($needle, $alreadyMatchedScopes, true);

        $conditionCol = $this->pickColumn($columns, [
            'condition',
            'product_condition',
            'item_condition',
            'usage_type',
            'usage_status',
            'is_used',
            'used',
            'type',
            'state',
        ]);

        if ($conditionCol === null) {
            foreach ($columns as $col) {
                $colLower = strtolower((string) $col);
                if (str_contains($colLower, 'condition') || str_contains($colLower, 'used') || str_contains($colLower, 'usage')) {
                    $conditionCol = (string) $col;
                    break;
                }
            }
        }

        if ($conditionCol !== null && !$hasScope('used') && !$hasScope('new')) {
            if ($this->hasAnyKeyword($normQ, $lowerQ, $tokens, ['used', 'مستعمل', 'مستعملة', 'مستعمله', 'مستخدم'])) {
                if (in_array(strtolower($conditionCol), ['is_used', 'used'], true)) {
                    $filters[$conditionCol] = 1;
                } else {
                    $filters[$conditionCol] = ['used', 'مستعمل', 'مستعملة', 'مستعمله'];
                }
            } elseif ($this->hasAnyKeyword($normQ, $lowerQ, $tokens, ['new', 'جديد', 'جديدة', 'جديده', 'زيرو'])) {
                if (in_array(strtolower($conditionCol), ['is_new', 'new'], true)) {
                    $filters[$conditionCol] = 1;
                } else {
                    $filters[$conditionCol] = ['new', 'جديد', 'جديدة', 'جديده'];
                }
            }
        }

        $statusCol = $this->pickColumn($columns, ['status', 'publish_status', 'state']);
        $isPublishedCol = $this->pickColumn($columns, ['is_published', 'published', 'is_active', 'active']);

        if (!$hasScope('published') && !$hasScope('active')) {
            if ($this->hasAnyKeyword($normQ, $lowerQ, $tokens, ['published', 'publish', 'منشور', 'منشورة', 'منشوره', 'مفعل', 'نشط'])) {
                if ($isPublishedCol !== null) {
                    $filters[$isPublishedCol] = 1;
                } elseif ($statusCol !== null) {
                    $filters[$statusCol] = 'published';
                }
            } elseif ($this->hasAnyKeyword($normQ, $lowerQ, $tokens, ['draft', 'مسودة', 'مسوده', 'غير منشور'])) {
                if ($isPublishedCol !== null) {
                    $filters[$isPublishedCol] = 0;
                } elseif ($statusCol !== null) {
                    $filters[$statusCol] = 'draft';
                }
            }
        }

        return $filters;
    }

    private function findRelationForTable(string $modelClass, string $relatedTable): ?string
    {
        if ($modelClass === '' || !class_exists($modelClass) || !is_subclass_of($modelClass, Model::class)) {
            return null;
        }

        $candidates = array_values(array_unique([
            Str::singular($relatedTable),
            Str::camel(Str::singular($relatedTable)),
            $relatedTable,
            Str::camel($relatedTable),
        ]));

        foreach ($candidates as $rel) {
            if ($rel !== '' && method_exists($modelClass, $rel)) {
                return $rel;
            }
        }

        return null;
    }

    private function modelHasRelation(string $modelClass, string $relationName): bool
    {
        return $modelClass !== ''
            && class_exists($modelClass)
            && is_subclass_of($modelClass, Model::class)
            && method_exists($modelClass, $relationName);
    }

    /**
     * @param array<int, string> $columns
     * @param array<int, string> $candidates
     */
    private function pickColumn(array $columns, array $candidates): ?string
    {
        foreach ($candidates as $col) {
            if (in_array($col, $columns, true)) {
                return $col;
            }
        }
        return null;
    }

    /**
     * @param array<int, string> $keywords
     * @param array<int, string> $tokens
     */
    private function hasAnyKeyword(string $normQ, string $lowerQ, array $tokens, array $keywords): bool
    {
        foreach ($keywords as $kw) {
            $normKw = $this->normalizer->normalize($kw)->normalized;
            $lowerKw = mb_strtolower($kw, 'UTF-8');
            if (($normKw !== '' && $this->containsTerm($normQ, $tokens, $normKw))
                || ($lowerKw !== '' && $this->containsTerm($lowerQ, $tokens, $lowerKw))) {
                return true;
            }
        }
        return false;
    }

    /**
     * @return array<int, string>
     */
    private function defaultAttributeSynonyms(string $name): array
    {
        return match (strtolower($name)) {
            'published', 'publish' => ['published', 'publish', 'منشور', 'منشورة', 'منشوره'],
            'active' => ['active', 'نشط', 'مفعل', 'فعال'],
            'used' => ['used', 'مستعمل', 'مستعملة', 'مستعمله'],
            'new' => ['new', 'جديد', 'جديدة', 'جديده'],
            default => [],
        };
    }

    private function detectPeriod(string $normQ, string $lowerQ): ?string
    {
        if (
            str_contains($normQ, 'اليوم') ||
            str_contains($normQ, 'النهارده') ||
            str_contains($normQ, 'انهارده') ||
            str_contains($lowerQ, 'today')
        ) {
            return 'today';
        }

        if (
            str_contains($normQ, '7 ايام') ||
            str_contains($normQ, '7 يوم') ||
            str_contains($normQ, 'اسبوع') ||
            str_contains($lowerQ, '7 days') ||
            str_contains($lowerQ, '7d') ||
            str_contains($lowerQ, 'week')
        ) {
            return 'last_7_days';
        }

        if (
            str_contains($normQ, '30 يوم') ||
            str_contains($normQ, '30 ايام') ||
            str_contains($normQ, 'شهر') ||
            str_contains($lowerQ, '30 days') ||
            str_contains($lowerQ, '30d') ||
            str_contains($lowerQ, 'month')
        ) {
            return 'last_30_days';
        }

        return null;
    }

    /**
     * @param array<string, mixed> $tableCfg
     * @return array<int, string>
     */
    private function resolveTableColumns(string $modelClass, array $tableCfg): array
    {
        if (!empty($tableCfg['columns']) && is_array($tableCfg['columns'])) {
            return array_map(static fn ($c): string => (string) $c, $tableCfg['columns']);
        }

        if ($modelClass === '' || !class_exists($modelClass) || !is_subclass_of($modelClass, Model::class)) {
            return [];
        }

        try {
            /** @var Model $model */
            $model = new $modelClass();
            return Schema::getColumnListing($model->getTable());
        } catch (Throwable) {
            return [];
        }
    }
}
