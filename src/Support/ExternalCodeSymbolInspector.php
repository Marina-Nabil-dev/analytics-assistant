<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Support;

use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;

final class ExternalCodeSymbolInspector
{
    /**
     * Scans PHP files in given directories for local scopes (`scopeFoo`) and relation methods
     * (`hasOne`, `hasMany`, `belongsTo`, `belongsToMany`, `morphOne`, `morphMany`, `morphTo`, `morphToMany`).
     *
     * @param array<int, string> $directories
     * @return array{scopes: array<string, array<string, mixed>>, relations: array<string, array<string, mixed>>}
     */
    public function scanDirectories(array $directories): array
    {
        $scopes = [];
        $relations = [];

        foreach ($directories as $dir) {
            if (!is_string($dir) || $dir === '' || !is_dir($dir)) {
                continue;
            }

            try {
                $iterator = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)
                );

                foreach ($iterator as $fileInfo) {
                    if (!$fileInfo->isFile() || strtolower($fileInfo->getExtension()) !== 'php') {
                        continue;
                    }

                    $path = $fileInfo->getPathname();
                    $content = @file_get_contents($path);
                    if (!is_string($content) || $content === '') {
                        continue;
                    }

                    // Quick pre-filter so we only parse files that mention `function scope` or relation builders
                    if (!str_contains($content, 'function scope')
                        && !str_contains($content, 'hasMany')
                        && !str_contains($content, 'belongsTo')
                        && !str_contains($content, 'hasOne')
                        && !str_contains($content, 'morph')) {
                        continue;
                    }

                    $parsed = $this->parsePhpSource($content, $path);
                    foreach ($parsed['scopes'] as $sName => $sMeta) {
                        $scopes[$sName] = $sMeta;
                    }
                    foreach ($parsed['relations'] as $rName => $rMeta) {
                        $relations[$rName] = $rMeta;
                    }
                }
            } catch (Throwable) {
                // Ignore unreadable directories
            }
        }

        return [
            'scopes' => $scopes,
            'relations' => $relations,
        ];
    }

    /**
     * @return array{scopes: array<string, array<string, mixed>>, relations: array<string, array<string, mixed>>}
     */
    public function parsePhpSource(string $code, string $sourceFile = ''): array
    {
        $scopes = [];
        $relations = [];

        // Match `public function scopePublished($query, ...)` or `public function scopeUsed(Builder $query)`
        if (preg_match_all('/function\s+scope([A-Za-z_][A-Za-z0-9_]*)\s*\(([^)]*)\)/', $code, $scopeMatches, PREG_SET_ORDER)) {
            foreach ($scopeMatches as $m) {
                $rawSuffix = $m[1];
                $scopeName = Str::camel($rawSuffix);
                $paramsRaw = trim($m[2]);
                $params = [];
                if ($paramsRaw !== '') {
                    $parts = explode(',', $paramsRaw);
                    // Skip first parameter ($query / Builder)
                    array_shift($parts);
                    foreach ($parts as $p) {
                        $pClean = trim((string) preg_replace('/^[^\s$]+\s+/', '', trim($p)));
                        $pName = ltrim(explode('=', $pClean)[0], '$');
                        if ($pName !== '') {
                            $params[] = $pName;
                        }
                    }
                }

                $scopes[$scopeName] = [
                    'parameters' => $params,
                    'source_file' => $sourceFile,
                    'external' => true,
                ];
            }
        }

        // Match methods returning Eloquent relations (`return $this->hasMany(RelatedModel::class...)`, etc.)
        if (preg_match_all('/function\s+([A-Za-z_][A-Za-z0-9_]*)\s*\([^)]*\)\s*(?::\s*[^{]+)?\{([\s\S]*?)\n\s*\}/', $code, $methodMatches, PREG_SET_ORDER)) {
            $relTypes = 'hasOne|hasMany|belongsTo|belongsToMany|morphOne|morphMany|morphTo|morphToMany|hasManyThrough|hasOneThrough';
            foreach ($methodMatches as $m) {
                $methodName = $m[1];
                if (str_starts_with($methodName, 'scope') || str_starts_with($methodName, '__')) {
                    continue;
                }
                $body = $m[2];
                if (preg_match('/->(?:' . $relTypes . ')\s*\(\s*([A-Za-z0-9_\\\\]+)::class/', $body, $relMatch)) {
                    $relatedModel = ltrim($relMatch[1], '\\');
                    $relatedShort = class_basename($relatedModel);
                    $relatedTable = Str::plural(Str::snake($relatedShort));

                    $relations[$methodName] = [
                        'related_model' => $relatedModel,
                        'related_table' => $relatedTable,
                        'source_file' => $sourceFile,
                        'external' => true,
                    ];
                }
            }
        }

        return [
            'scopes' => $scopes,
            'relations' => $relations,
        ];
    }
}
