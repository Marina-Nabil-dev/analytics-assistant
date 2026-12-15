<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Support;

use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

final class GenericQueryApplier
{
    /**
     * Applies configured Eloquent scopes, fixed constraints, relation filters,
     * and direct column filters onto a query builder for any project.
     *
     * @param array<string, mixed> $tableConfig
     * @param array<int, string> $requestedScopes
     * @param array<string, mixed> $filters
     */
    public function apply(
        Builder $query,
        array $tableConfig,
        array $requestedScopes = [],
        array $filters = [],
    ): Builder {
        $allowedScopes = (array) ($tableConfig['scopes'] ?? []);
        $relationsConfig = (array) ($tableConfig['relations'] ?? []);
        $extraWheres = (array) ($tableConfig['extra_wheres'] ?? []);

        foreach ($requestedScopes as $scopeKey) {
            if (!array_key_exists($scopeKey, $allowedScopes)) {
                throw new InvalidArgumentException("Scope [{$scopeKey}] is not allowed for this table.");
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
            $query->where(
                (string) $where['column'],
                (string) ($where['operator'] ?? '='),
                $where['value'] ?? null
            );
        }

        foreach ($filters as $filterKey => $filterValue) {
            if ($filterValue === null || $filterValue === '') {
                continue;
            }

            if (isset($relationsConfig[$filterKey])) {
                $rel = $relationsConfig[$filterKey];
                $relationName = (string) $rel['relation'];
                $relationColumn = (string) $rel['column'];

                $query->whereHas($relationName, static function (Builder $relQuery) use ($relationColumn, $filterValue): void {
                    if (is_array($filterValue)) {
                        $relQuery->whereIn($relationColumn, $filterValue);
                    } else {
                        $relQuery->where($relationColumn, $filterValue);
                    }
                });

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
}
