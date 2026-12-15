<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use Throwable;

final class ModelScopeRelationInspector
{
    /**
     * Inspects project Eloquent models to extract tables, local scopes,
     * relations, and columns for keyword generation and generic query execution.
     *
     * @return array<string, array<string, mixed>>
     */
    public function inspect(string $modelsDirectory, array $configuredTables = []): array
    {
        $models = $this->discoverModels($modelsDirectory, $configuredTables);
        $result = [];

        foreach ($models as $modelClass) {
            try {
                if (!class_exists($modelClass) || !is_subclass_of($modelClass, Model::class)) {
                    continue;
                }

                $reflection = new ReflectionClass($modelClass);
                if ($reflection->isAbstract()) {
                    continue;
                }

                /** @var Model $instance */
                $instance = $reflection->newInstanceWithoutConstructor();
                $table = $instance->getTable();
                $dateColumn = method_exists($instance, 'getCreatedAtColumn')
                    ? ($instance->getCreatedAtColumn() ?? 'created_at')
                    : 'created_at';

                $columns = [];
                try {
                    $columns = Schema::getColumnListing($table);
                } catch (Throwable) {
                    $columns = [];
                }

                $scopes = [];
                $relations = [];

                foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                    if ($method->getDeclaringClass()->getName() !== $modelClass) {
                        continue;
                    }

                    $methodName = $method->getName();

                    // Local scopes: scopePublished($query, ...)
                    if (str_starts_with($methodName, 'scope') && strlen($methodName) > 5) {
                        $scopeName = Str::camel(substr($methodName, 5));
                        $params = [];
                        foreach (array_slice($method->getParameters(), 1) as $param) {
                            $params[] = [
                                'name' => $param->getName(),
                                'required' => !$param->isOptional(),
                            ];
                        }

                        $scopes[$scopeName] = [
                            'method' => $methodName,
                            'parameters' => $params,
                        ];
                        continue;
                    }

                    // Zero-argument public methods returning an Eloquent Relation
                    if ($method->getNumberOfRequiredParameters() === 0) {
                        $returnType = $method->getReturnType();
                        $isRelationReturn = $returnType instanceof ReflectionNamedType
                            && !$returnType->isBuiltin()
                            && is_subclass_of($returnType->getName(), Relation::class);

                        if ($isRelationReturn) {
                            try {
                                $relObj = $method->invoke($instance);
                                if ($relObj instanceof Relation) {
                                    $relatedModel = $relObj->getRelated();
                                    $relations[$methodName] = [
                                        'relation' => $methodName,
                                        'type' => class_basename($relObj),
                                        'related_model' => get_class($relatedModel),
                                        'related_table' => $relatedModel->getTable(),
                                    ];
                                }
                            } catch (Throwable) {
                                // Skip dynamic relations requiring runtime state
                            }
                        }
                    }
                }

                $result[$table] = [
                    'table' => $table,
                    'model' => $modelClass,
                    'date_column' => $dateColumn,
                    'columns' => $columns,
                    'scopes' => $scopes,
                    'relations' => $relations,
                ];
            } catch (Throwable) {
                continue;
            }
        }

        ksort($result);

        return $result;
    }

    /**
     * @param array<string, mixed> $configuredTables
     * @return array<int, string>
     */
    private function discoverModels(string $modelsDirectory, array $configuredTables): array
    {
        $classes = [];

        foreach ($configuredTables as $tableCfg) {
            if (!empty($tableCfg['model']) && is_string($tableCfg['model'])) {
                $classes[] = $tableCfg['model'];
            }
        }

        if (is_dir($modelsDirectory)) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($modelsDirectory));
            foreach ($iterator as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }

                $content = file_get_contents($file->getPathname()) ?: '';
                if (!preg_match('/namespace\s+([^;]+);/', $content, $nsMatch)) {
                    continue;
                }
                if (!preg_match('/class\s+([A-Za-z0-9_]+)/', $content, $clsMatch)) {
                    continue;
                }

                $classes[] = trim($nsMatch[1]) . '\\' . trim($clsMatch[1]);
            }
        }

        return array_values(array_unique($classes));
    }
}
