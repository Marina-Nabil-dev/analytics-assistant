<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

final class AiKeywordGenerator
{
    /**
     * Generates a structured keywords JSON payload from inspected project schemas/scopes/relations,
     * guaranteeing Arabic translations/labels and search keywords for every model/table.
     *
     * @param array<string, array<string, mixed>> $inspectedTables
     * @return array<string, mixed>
     */
    public function generate(array $inspectedTables): array
    {
        $aiConfig = (array) config('analytics-assistant.ai', []);
        $enabled = (bool) ($aiConfig['enabled'] ?? false);
        $driver = strtolower((string) ($aiConfig['driver'] ?? 'gemini'));
        $apiKey = (string) ($aiConfig['api_key'] ?? '');
        $endpoint = (string) ($aiConfig['endpoint'] ?? '');
        $model = (string) ($aiConfig['model'] ?? 'gemini-2.5-flash');
        $timeout = (int) ($aiConfig['timeout'] ?? 30);

        $translations = $this->loadProjectTranslations();
        $aiTables = [];
        $usedAi = false;

        if ($enabled && $apiKey !== '') {
            try {
                $prompt = $this->buildPrompt($inspectedTables, $translations);
                $systemInstruction = 'You are a Laravel analytics assistant. Return strictly valid JSON with Arabic translations (label_ar, label_en) and rich Arabic + English search keywords for every model/table, scope, relation, and column.';
                $rawContent = '';

                if ($driver === 'gemini' || str_contains($endpoint, 'generativelanguage.googleapis.com')) {
                    $url = $endpoint !== ''
                        ? $endpoint
                        : "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";

                    if (!str_contains($url, 'key=')) {
                        $separator = str_contains($url, '?') ? '&' : '?';
                        $url .= $separator . 'key=' . urlencode($apiKey);
                    }

                    $response = Http::timeout($timeout)->post($url, [
                        'system_instruction' => [
                            'parts' => [['text' => $systemInstruction]],
                        ],
                        'contents' => [
                            [
                                'parts' => [['text' => $prompt]],
                            ],
                        ],
                        'generationConfig' => [
                            'responseMimeType' => 'application/json',
                        ],
                    ]);

                    if ($response->successful()) {
                        $rawContent = (string) data_get($response->json(), 'candidates.0.content.parts.0.text', '');
                    }
                } elseif ($endpoint !== '') {
                    $response = Http::withToken($apiKey)
                        ->timeout($timeout)
                        ->post($endpoint, [
                            'model' => $model,
                            'response_format' => ['type' => 'json_object'],
                            'messages' => [
                                [
                                    'role' => 'system',
                                    'content' => $systemInstruction,
                                ],
                                [
                                    'role' => 'user',
                                    'content' => $prompt,
                                ],
                            ],
                        ]);

                    if ($response->successful()) {
                        $rawContent = (string) data_get($response->json(), 'choices.0.message.content', '');
                    }
                }

                if ($rawContent !== '') {
                    $decoded = json_decode($rawContent, true);
                    if (is_array($decoded) && isset($decoded['tables']) && is_array($decoded['tables'])) {
                        $aiTables = $decoded['tables'];
                        $usedAi = true;
                    }
                }
            } catch (Throwable) {
                $usedAi = false;
            }
        }

        $tablesOutput = [];

        foreach ($inspectedTables as $tableName => $info) {
            $tableStr = (string) $tableName;
            $modelClass = (string) ($info['model'] ?? '');
            $aiEntry = is_array($aiTables[$tableStr] ?? null) ? $aiTables[$tableStr] : [];

            $fallbackAr = $this->arabicBundleForTable($tableStr, $modelClass);
            $langMatches = $this->matchTranslationTerms($tableStr, $modelClass, $translations);

            $labelAr = trim((string) ($aiEntry['label_ar'] ?? ''));
            if ($labelAr === '' && $langMatches !== []) {
                $labelAr = $langMatches[0];
            }
            if ($labelAr === '') {
                $labelAr = $fallbackAr['label_ar'];
            }

            $labelEn = trim((string) ($aiEntry['label_en'] ?? ''));
            if ($labelEn === '') {
                $labelEn = $this->humanizeEnglish($tableStr, $modelClass);
            }

            $humanTable = str_replace(['_', '-'], ' ', $tableStr);
            $modelShort = $modelClass !== '' ? class_basename($modelClass) : '';
            $modelSpaced = $modelShort !== ''
                ? strtolower(preg_replace('/([a-z])([A-Z])/', '$1 $2', $modelShort) ?? $modelShort)
                : '';

            $mergedKeywords = array_values(array_unique(array_filter(array_merge(
                [
                    $tableStr,
                    $humanTable,
                    Str::singular($tableStr),
                    $modelSpaced,
                    $labelAr,
                    $labelEn,
                ],
                $fallbackAr['keywords'],
                $this->expandArabicVariants($labelAr),
                $langMatches,
                (array) ($aiEntry['keywords'] ?? [])
            ))));

            $scopesOutput = [];
            $aiScopes = (array) ($aiEntry['scopes'] ?? []);
            foreach ((array) ($info['scopes'] ?? []) as $scopeName => $scopeMeta) {
                $scopeStr = (string) $scopeName;
                $spaced = strtolower(preg_replace('/([a-z])([A-Z])/', '$1 $2', $scopeStr) ?? $scopeStr);
                $aiScopeKw = (array) ($aiScopes[$scopeStr]['keywords'] ?? []);
                $scopesOutput[$scopeStr] = [
                    'keywords' => array_values(array_unique(array_merge(
                        [$scopeStr, $spaced, str_replace(' ', '_', $spaced)],
                        $this->arabicKeywordsForScope($scopeStr),
                        $aiScopeKw
                    ))),
                    'parameters' => $scopeMeta['parameters'] ?? [],
                ];
            }

            $relationsOutput = [];
            $aiRelations = (array) ($aiEntry['relations'] ?? []);
            foreach ((array) ($info['relations'] ?? []) as $relName => $relMeta) {
                $relStr = (string) $relName;
                $relSpaced = strtolower(preg_replace('/([a-z])([A-Z])/', '$1 $2', $relStr) ?? $relStr);
                $relTable = (string) ($relMeta['related_table'] ?? '');
                $relAr = $relTable !== '' ? $this->arabicBundleForTable($relTable, (string) ($relMeta['related_model'] ?? ''))['keywords'] : [];
                $aiRelKw = (array) ($aiRelations[$relStr]['keywords'] ?? []);
                $relationsOutput[$relStr] = [
                    'related_table' => $relMeta['related_table'] ?? null,
                    'keywords' => array_values(array_unique(array_filter(array_merge(
                        [$relStr, $relSpaced, $relTable],
                        $relAr,
                        $aiRelKw
                    )))),
                ];
            }

            $columnsOutput = [];
            $aiCols = (array) ($aiEntry['columns'] ?? []);
            foreach ((array) ($info['columns'] ?? []) as $col) {
                $colStr = (string) $col;
                $colBundle = $this->arabicBundleForTable($colStr, '');
                $colAr = $colBundle['label_ar'] !== $colStr ? [$colBundle['label_ar']] : [];
                $columnsOutput[$colStr] = array_values(array_unique(array_filter(array_merge(
                    [$colStr],
                    $this->arabicKeywordsForColumn($colStr, $translations),
                    $colAr,
                    (array) ($aiCols[$colStr] ?? [])
                ))));
            }

            $tablesOutput[$tableStr] = [
                'model' => $info['model'] ?? null,
                'label_ar' => $labelAr,
                'label_en' => $labelEn,
                'date_column' => $info['date_column'] ?? 'created_at',
                'keywords' => $mergedKeywords,
                'scopes' => $scopesOutput,
                'relations' => $relationsOutput,
                'columns' => $columnsOutput,
            ];
        }


        if ($enabled && $apiKey !== '') {
            $untranslatedTerms = [];
            foreach ($tablesOutput as $tblKey => $tblVal) {
                $lbl = (string) ($tblVal['label_ar'] ?? '');
                if ($lbl === '' || !preg_match('/\p{Arabic}/u', $lbl)) {
                    $untranslatedTerms[$tblKey] = [
                        'label_ar' => $lbl,
                        'label_en' => $tblVal['label_en'] ?? $tblKey,
                    ];
                }
            }

            if ($untranslatedTerms !== []) {
                try {
                    $extraPrompt = "Translate these table/model names into natural Arabic (label_ar) and provide Arabic search keywords (keywords) for each:\n"
                        . json_encode($untranslatedTerms, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
                        . "\nReturn strictly JSON: {\"tables\": {\"<table_name>\": {\"label_ar\": \"...\", \"keywords\": [\"...\"]}}}";

                    $rawExtra = '';
                    if ($driver === 'gemini' || str_contains($endpoint, 'generativelanguage.googleapis.com')) {
                        $url = $endpoint !== ''
                            ? $endpoint
                            : "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";
                        if (!str_contains($url, 'key=')) {
                            $sep = str_contains($url, '?') ? '&' : '?';
                            $url .= $sep . 'key=' . urlencode($apiKey);
                        }
                        $resp = Http::timeout($timeout)->post($url, [
                            'contents' => [['parts' => [['text' => $extraPrompt]]]],
                            'generationConfig' => ['responseMimeType' => 'application/json'],
                        ]);
                        if ($resp->successful()) {
                            $rawExtra = (string) data_get($resp->json(), 'candidates.0.content.parts.0.text', '');
                        }
                    } elseif ($endpoint !== '') {
                        $resp = Http::withToken($apiKey)->timeout($timeout)->post($endpoint, [
                            'model' => $model,
                            'response_format' => ['type' => 'json_object'],
                            'messages' => [['role' => 'user', 'content' => $extraPrompt]],
                        ]);
                        if ($resp->successful()) {
                            $rawExtra = (string) data_get($resp->json(), 'choices.0.message.content', '');
                        }
                    }

                    if ($rawExtra !== '') {
                        $decExtra = json_decode($rawExtra, true);
                        if (is_array($decExtra) && isset($decExtra['tables']) && is_array($decExtra['tables'])) {
                            foreach ($decExtra['tables'] as $tName => $tPatch) {
                                if (!isset($tablesOutput[$tName]) || !is_array($tPatch)) {
                                    continue;
                                }
                                $newLbl = trim((string) ($tPatch['label_ar'] ?? ''));
                                if ($newLbl !== '' && preg_match('/\p{Arabic}/u', $newLbl)) {
                                    $tablesOutput[$tName]['label_ar'] = $newLbl;
                                    $tablesOutput[$tName]['keywords'] = array_values(array_unique(array_merge(
                                        (array) ($tablesOutput[$tName]['keywords'] ?? []),
                                        [$newLbl],
                                        $this->expandArabicVariants($newLbl),
                                        (array) ($tPatch['keywords'] ?? [])
                                    )));
                                    $usedAi = true;
                                }
                            }
                        }
                    }
                } catch (Throwable) {
                    // Ignore secondary pass failure
                }
            }
        }

        return [
            'generated_by' => $usedAi ? $driver : 'inspector_ar_fallback',
            'generated_at' => now()->toIso8601String(),
            'tables' => $tablesOutput,
        ];
    }

    /**
     * @param array<string, array<string, mixed>> $inspectedTables
     * @param array<string, array<string, string>> $translations
     */
    private function buildPrompt(array $inspectedTables, array $translations = []): string
    {
        $jsonContext = json_encode($inspectedTables, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        $arSample = array_slice($translations['ar'] ?? [], 0, 120, true);
        $langContext = $arSample !== []
            ? json_encode($arSample, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
            : '{}';

        return <<<PROMPT
Given the following inspected Laravel Eloquent models, tables, scopes, relations, and columns:
{$jsonContext}

And these existing Arabic translations from the project's lang files (ar.json / lang/ar/*.php):
{$langContext}

Prefer matching translations from the project's lang files first, and translate/suggest clear Arabic names and search keywords for EVERY table/model so nothing is left untranslated.

Translate and suggest clear Arabic names and search keywords for EVERY table/model so nothing is left untranslated.
Return strictly valid JSON with this structure:
{
  "tables": {
    "<table_name>": {
      "model": "<ModelClass>",
      "label_ar": "الاسم العربي الواضح للجدول/الموديل (مثال: المنتجات، التجار، الإعلانات، الطلبات)",
      "label_en": "Clear English Name",
      "date_column": "<date_column>",
      "keywords": ["كلمة عربية 1", "كلمة عربية 2", "english keyword"],
      "scopes": {
        "<scope_name>": {
          "keywords": ["كلمة عربية للـ scope", "english keyword"],
          "parameters": []
        }
      },
      "relations": {
        "<relation_name>": {
          "related_table": "<related_table>",
          "keywords": ["كلمة عربية للعلاقة", "english keyword"]
        }
      },
      "columns": {
        "<column_name>": ["كلمة عربية للعمود", "english keyword"]
      }
    }
  }
}
PROMPT;
    }

    /**
     * @return array{label_ar: string, keywords: array<int, string>}
     */
    private function arabicBundleForTable(string $tableName, string $modelClass = ''): array
    {
        $lower = strtolower(trim($tableName));
        $dict = [
            'products' => ['label_ar' => 'المنتجات', 'keywords' => ['منتج', 'منتجات', 'المنتج', 'المنتجات', 'سلعة', 'سلع']],
            'product' => ['label_ar' => 'المنتجات', 'keywords' => ['منتج', 'منتجات', 'المنتج', 'المنتجات']],
            'dealers' => ['label_ar' => 'التجار', 'keywords' => ['تاجر', 'التاجر', 'تجار', 'التجار', 'معرض', 'معارض', 'المعارض']],
            'merchants' => ['label_ar' => 'التجار', 'keywords' => ['تاجر', 'التاجر', 'تجار', 'التجار']],
            'vendors' => ['label_ar' => 'البائعين', 'keywords' => ['بائع', 'البائع', 'بائعين', 'البائعين', 'تاجر', 'تجار']],
            'ads' => ['label_ar' => 'الإعلانات', 'keywords' => ['اعلان', 'إعلان', 'الإعلان', 'اعلانات', 'إعلانات', 'الإعلانات']],
            'product_ads' => ['label_ar' => 'إعلانات المنتجات', 'keywords' => ['اعلان منتج', 'إعلان منتج', 'اعلانات منتجات', 'إعلانات منتجات', 'اعلان المنتجات', 'إعلانات المنتجات']],
            'orders' => ['label_ar' => 'الطلبات', 'keywords' => ['طلب', 'الطلب', 'طلبات', 'الطلبات', 'اوردر', 'اوردرات']],
            'users' => ['label_ar' => 'المستخدمين', 'keywords' => ['مستخدم', 'المستخدم', 'مستخدمين', 'المستخدمين', 'عضو', 'اعضاء']],
            'customers' => ['label_ar' => 'العملاء', 'keywords' => ['عميل', 'العميل', 'عملاء', 'العملاء']],
            'cars' => ['label_ar' => 'السيارات', 'keywords' => ['سيارة', 'السيارة', 'سيارات', 'السيارات', 'عربية', 'عربيات']],
            'categories' => ['label_ar' => 'الأقسام', 'keywords' => ['قسم', 'القسم', 'اقسام', 'أقسام', 'الأقسام', 'تصنيف', 'تصنيفات']],
            'tenders' => ['label_ar' => 'المناقصات', 'keywords' => ['مناقصة', 'مناقصات', 'المناقصات']],
            'invoices' => ['label_ar' => 'الفواتير', 'keywords' => ['فاتورة', 'فواتير', 'الفواتير']],
            'payments' => ['label_ar' => 'المدفوعات', 'keywords' => ['دفعة', 'دفعات', 'مدفوعات']],
            'brands' => ['label_ar' => 'الماركات', 'keywords' => ['ماركة', 'الماركة', 'ماركات', 'الماركات', 'براند', 'براندات']],
            'reviews' => ['label_ar' => 'التقييمات', 'keywords' => ['تقييم', 'تقييمات', 'التقييمات']],
            'notifications' => ['label_ar' => 'الإشعارات', 'keywords' => ['اشعار', 'إشعار', 'اشعارات', 'إشعارات', 'الإشعارات']],
            'auctions' => ['label_ar' => 'المزادات', 'keywords' => ['مزاد', 'المزاد', 'مزادات', 'المزادات']],
            'auction' => ['label_ar' => 'المزادات', 'keywords' => ['مزاد', 'المزاد', 'مزادات', 'المزادات']],
            'bids' => ['label_ar' => 'المزايدات', 'keywords' => ['مزايدة', 'المزايدة', 'مزايدات', 'المزايدات']],
            'bid' => ['label_ar' => 'المزايدات', 'keywords' => ['مزايدة', 'المزايدة', 'مزايدات', 'المزايدات']],
            'carts' => ['label_ar' => 'سلات التسوق', 'keywords' => ['سلة', 'السلة', 'سلات', 'عربة التسوق']],
            'cart_items' => ['label_ar' => 'عناصر السلة', 'keywords' => ['عنصر السلة', 'عناصر السلة']],
            'order_items' => ['label_ar' => 'عناصر الطلبات', 'keywords' => ['عنصر طلب', 'عناصر الطلب', 'عناصر الطلبات']],
            'coupons' => ['label_ar' => 'كوبونات الخصم', 'keywords' => ['كوبون', 'كوبونات', 'خصم', 'خصومات']],
            'discounts' => ['label_ar' => 'الخصومات', 'keywords' => ['خصم', 'الخصم', 'خصومات', 'الخصومات']],
            'wallets' => ['label_ar' => 'المحافظ', 'keywords' => ['محفظة', 'المحفظة', 'محافظ', 'المحافظ']],
            'transactions' => ['label_ar' => 'المعاملات', 'keywords' => ['معاملة', 'المعاملة', 'معاملات', 'المعاملات', 'عملية', 'عمليات']],
            'addresses' => ['label_ar' => 'العناوين', 'keywords' => ['عنوان', 'العنوان', 'عناوين', 'العناوين']],
            'cities' => ['label_ar' => 'المدن', 'keywords' => ['مدينة', 'المدينة', 'مدن', 'المدن']],
            'countries' => ['label_ar' => 'الدول', 'keywords' => ['دولة', 'الدولة', 'دول', 'الدول', 'بلد', 'بلاد']],
            'attributes' => ['label_ar' => 'الخصائص', 'keywords' => ['خاصية', 'الخاصية', 'خصائص', 'الخصائص', 'مواصفات']],
            'tags' => ['label_ar' => 'الوسوم', 'keywords' => ['وسم', 'الوسم', 'وسوم', 'الوسوم', 'تاج', 'تاجات']],
            'banners' => ['label_ar' => 'البانرات', 'keywords' => ['بانر', 'البانر', 'بانرات', 'البانرات']],
            'sliders' => ['label_ar' => 'السلايدر', 'keywords' => ['سلايدر', 'السلايدر', 'بنرات']],
            'messages' => ['label_ar' => 'الرسائل', 'keywords' => ['رسالة', 'الرسالة', 'رسائل', 'الرسائل']],
            'tickets' => ['label_ar' => 'التذاكر', 'keywords' => ['تذكرة', 'التذكرة', 'تذاكر', 'الدعم الفني']],
            'reports' => ['label_ar' => 'البلاغات', 'keywords' => ['بلاغ', 'البلاغ', 'بلاغات', 'تقارير']],
            'favorites' => ['label_ar' => 'المفضلة', 'keywords' => ['مفضل', 'المفضلة', 'مفضلات']],
            'wishlists' => ['label_ar' => 'قوائم الأمنيات', 'keywords' => ['مفضلة', 'قائمة الأمنيات', 'أمنيات']],
            'media' => ['label_ar' => 'الوسائط', 'keywords' => ['وسائط', 'الوسائط', 'ملف', 'ملفات', 'صور', 'صورة']],
            'activity_log' => ['label_ar' => 'سجل النشاطات', 'keywords' => ['سجل النشاط', 'سجل النشاطات', 'نشاطات']],
            'audit_logs' => ['label_ar' => 'سجلات التدقيق', 'keywords' => ['سجل التدقيق', 'سجلات التدقيق']],
        ];

        if (isset($dict[$lower])) {
            return $dict[$lower];
        }

        // Tokenize table / model words and translate part-by-part so any custom table gets an Arabic name
        $sourceWords = $tableName !== ''
            ? preg_split('/[_\-]+/', $lower) ?: []
            : [];
        if ($sourceWords === [] && $modelClass !== '') {
            $base = class_basename($modelClass);
            $spaced = strtolower(preg_replace('/([a-z])([A-Z])/', '$1 $2', $base) ?? $base);
            $sourceWords = preg_split('/\s+/', $spaced) ?: [];
        }

        $wordMap = [
            'product' => 'منتج',
            'products' => 'منتجات',
            'dealer' => 'تاجر',
            'dealers' => 'تجار',
            'merchant' => 'تاجر',
            'merchants' => 'تجار',
            'vendor' => 'بائع',
            'vendors' => 'بائعين',
            'ad' => 'إعلان',
            'ads' => 'إعلانات',
            'order' => 'طلب',
            'orders' => 'طلبات',
            'user' => 'مستخدم',
            'users' => 'مستخدمين',
            'customer' => 'عميل',
            'customers' => 'عملاء',
            'car' => 'سيارة',
            'cars' => 'سيارات',
            'category' => 'قسم',
            'categories' => 'أقسام',
            'brand' => 'ماركة',
            'brands' => 'ماركات',
            'tender' => 'مناقصة',
            'tenders' => 'مناقصات',
            'auction' => 'مزاد',
            'auctions' => 'مزادات',
            'bid' => 'مزايدة',
            'bids' => 'مزايدات',
            'item' => 'عنصر',
            'items' => 'عناصر',
            'role' => 'صلاحية',
            'roles' => 'صلاحيات',
            'permission' => 'إذن',
            'permissions' => 'أذونات',
            'setting' => 'إعداد',
            'settings' => 'إعدادات',
            'log' => 'سجل',
            'logs' => 'سجلات',
            'auction' => 'مزاد',
            'auctions' => 'مزادات',
            'bid' => 'مزايدة',
            'bids' => 'مزايدات',
            'cart' => 'سلة',
            'carts' => 'سلات',
            'coupon' => 'كوبون',
            'coupons' => 'كوبونات',
            'discount' => 'خصم',
            'discounts' => 'خصومات',
            'wallet' => 'محفظة',
            'wallets' => 'محافظ',
            'transaction' => 'معاملة',
            'transactions' => 'معاملات',
            'address' => 'عنوان',
            'addresses' => 'عناوين',
            'city' => 'مدينة',
            'cities' => 'مدن',
            'country' => 'دولة',
            'countries' => 'دول',
            'attribute' => 'خاصية',
            'attributes' => 'خصائص',
            'tag' => 'وسم',
            'tags' => 'وسوم',
            'banner' => 'بانر',
            'banners' => 'بانرات',
            'message' => 'رسالة',
            'messages' => 'رسائل',
            'ticket' => 'تذكرة',
            'tickets' => 'تذاكر',
            'report' => 'بلاغ',
            'reports' => 'بلاغات',
            'favorite' => 'مفضلة',
            'favorites' => 'مفضلات',
            'wishlist' => 'مفضلة',
            'wishlists' => 'مفضلات',
            'media' => 'وسائط',
            'image' => 'صورة',
            'images' => 'صور',
            'file' => 'ملف',
            'files' => 'ملفات',
            'review' => 'تقييم',
            'reviews' => 'تقييمات',
            'notification' => 'إشعار',
            'notifications' => 'إشعارات',
            'payment' => 'دفعة',
            'payments' => 'مدفوعات',
            'invoice' => 'فاتورة',
            'invoices' => 'فواتير',
            'active' => 'نشط',
            'published' => 'منشور',
            'draft' => 'مسودة',
            'status' => 'حالة',
            'type' => 'نوع',
            'name' => 'اسم',
            'title' => 'عنوان',
            'description' => 'وصف',
            'price' => 'سعر',
            'amount' => 'مبلغ',
            'total' => 'إجمالي',
            'count' => 'عدد',
            'date' => 'تاريخ',
            'created' => 'إنشاء',
            'updated' => 'تحديث',
            'deleted' => 'حذف',
            'approved' => 'مقبول',
            'pending' => 'قيد الانتظار',
            'rejected' => 'مرفوض',
            'cancelled' => 'ملغي',
            'completed' => 'مكتمل',
        ];

        $translatedParts = [];
        foreach ($sourceWords as $w) {
            $wClean = trim((string) $w);
            if ($wClean === '') {
                continue;
            }
            if (isset($wordMap[$wClean])) {
                $translatedParts[] = $wordMap[$wClean];
            } elseif (isset($wordMap[Str::plural($wClean)])) {
                $translatedParts[] = $wordMap[Str::plural($wClean)];
            } else {
                $translatedParts[] = $wClean;
            }
        }

        $arPhrase = trim(implode(' ', $translatedParts));
        if ($arPhrase === '') {
            $arPhrase = $tableName;
        }

        return [
            'label_ar' => $arPhrase,
            'keywords' => array_values(array_unique([$arPhrase])),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function arabicKeywordsForScope(string $scopeName): array
    {
        return match (strtolower($scopeName)) {
            'published', 'publish' => ['منشور', 'منشورة', 'منشوره', 'منشوره'],
            'active' => ['نشط', 'مفعل', 'فعال'],
            'used' => ['مستعمل', 'مستعملة', 'مستعمله'],
            'new' => ['جديد', 'جديدة', 'جديده'],
            'featured' => ['مميز', 'مميزة', 'مميزه'],
            'approved' => ['مقبول', 'معتمد', 'موافق عليه'],
            'pending' => ['قيد الانتظار', 'معلق'],
            default => [],
        };
    }

    /**
     * @return array<int, string>
     */
    /**
     * @param array<string, array<string, string>> $translations
     * @return array<int, string>
     */
    private function arabicKeywordsForColumn(string $col, array $translations = []): array
    {
        $lower = strtolower(trim($col));
        if ($lower === '') {
            return [];
        }

        $exactMap = [
            'id' => ['المعرف', 'رقم', 'الرقم'],
            'uuid' => ['المعرف', 'رمز'],
            'slug' => ['الرابط', 'رمز'],
            'code' => ['الكود', 'الرمز', 'كود'],
            'email' => ['البريد الالكتروني', 'البريد الإلكتروني', 'ايميل'],
            'phone', 'mobile', 'tel' => ['رقم الهاتف', 'الهاتف', 'الموبايل', 'الجوال', 'رقم التليفون'],
            'address' => ['العنوان', 'عنوان'],
            'city' => ['المدينة', 'المدينة', 'مدينة'],
            'country' => ['الدولة', 'البلد'],
            'state' => ['المحافظة', 'الحالة'],
            'price' => ['السعر', 'سعر'],
            'original_price', 'regular_price' => ['السعر الأصلي', 'السعر الاصلي'],
            'sale_price', 'offer_price', 'discounted_price' => ['سعر العرض', 'سعر الخصم', 'سعر البيع'],
            'discount' => ['الخصم', 'خصم'],
            'tax' => ['الضريبة', 'الضرائب'],
            'total' => ['الإجمالي', 'الاجمالي', 'المجموع'],
            'amount' => ['المبلغ', 'القيمة'],
            'quantity', 'qty' => ['الكمية', 'الكميه', 'العدد'],
            'stock' => ['المخزون', 'الكمية'],
            'status' => ['الحالة', 'حالة'],
            'condition' => ['الحالة', 'حالة', 'مستعمل', 'جديد'],
            'type' => ['النوع', 'نوع'],
            'role' => ['الدور', 'الصلاحية'],
            'is_active', 'active' => ['نشط', 'مفعل', 'فعال', 'الحالة'],
            'is_published', 'published' => ['منشور', 'منشورة', 'النشر'],
            'is_featured', 'featured' => ['مميز', 'مميزة'],
            'is_verified', 'verified' => ['موثق', 'مؤكد'],
            'is_used', 'used' => ['مستعمل', 'مستعملة'],
            'is_new', 'new' => ['جديد', 'جديدة'],
            'is_approved', 'approved' => ['مقبول', 'معتمد'],
            'created_at' => ['تاريخ الانشاء', 'تاريخ الإنشاء', 'تاريخ الإضافة'],
            'updated_at' => ['تاريخ التحديث', 'تاريخ التعديل'],
            'deleted_at' => ['تاريخ الحذف'],
            'published_at' => ['تاريخ النشر'],
            'expires_at', 'expired_at' => ['تاريخ الانتهاء', 'تاريخ الإنتهاء'],
            'starts_at', 'start_date' => ['تاريخ البداية', 'تاريخ البدء'],
            'ends_at', 'end_date' => ['تاريخ النهاية', 'تاريخ الانتهاء'],
            'description', 'desc' => ['الوصف', 'وصف', 'التفاصيل'],
            'notes', 'note' => ['الملاحظات', 'ملاحظات', 'ملاحظة'],
            'title' => ['العنوان', 'عنوان', 'الاسم'],
            'name' => ['الاسم', 'اسم'],
            'image', 'avatar', 'photo', 'thumbnail' => ['الصورة', 'صورة', 'الصور'],
            'url', 'link' => ['الرابط', 'رابط'],
            'order', 'sort_order', 'position' => ['الترتيب', 'ترتيب'],
        ];

        $result = [];

        if (isset($exactMap[$lower])) {
            $result = array_merge($result, $exactMap[$lower]);
        }

        // Foreign key pattern like `user_id`, `dealer_id`, `product_id`, `category_id`
        if (str_ends_with($lower, '_id') && strlen($lower) > 3) {
            $baseEntity = substr($lower, 0, -3);
            $bundle = $this->arabicBundleForTable($baseEntity, '');
            if ($bundle['label_ar'] !== '' && $bundle['label_ar'] !== $baseEntity) {
                $result[] = $bundle['label_ar'];
                $result[] = 'معرف ' . $bundle['label_ar'];
            }
        }

        // Token-by-token translation for snake_case column names
        $parts = preg_split('/[_\-]+/', $lower) ?: [];
        if (count($parts) > 1) {
            $translatedParts = [];
            foreach ($parts as $part) {
                if ($part === '' || $part === 'is' || $part === 'id') {
                    continue;
                }
                if (isset($exactMap[$part])) {
                    $translatedParts[] = $exactMap[$part][0];
                } else {
                    $b = $this->arabicBundleForTable($part, '');
                    if ($b['label_ar'] !== '' && $b['label_ar'] !== $part) {
                        $translatedParts[] = $b['label_ar'];
                    }
                }
            }
            if ($translatedParts !== []) {
                $result[] = implode(' ', $translatedParts);
            }
        }

        // Also pull matching Arabic terms from project lang files
        if ($translations !== []) {
            $langCols = $this->matchTranslationTerms($col, '', $translations);
            if ($langCols !== []) {
                $result = array_merge($result, $langCols);
            }
        }

        return array_values(array_unique(array_filter($result)));
    }

    private function humanizeEnglish(string $tableName, string $modelClass): string
    {
        if ($tableName !== '') {
            return ucwords(str_replace(['_', '-'], ' ', $tableName));
        }
        return $modelClass !== '' ? class_basename($modelClass) : 'Model';
    }

    /**
     * Loads translation entries from project language files (`lang/ar.json`, `lang/en.json`,
     * `resources/lang/ar.json`, `resources/lang/en.json`, and `lang/{locale}/*.php` / `resources/lang/{locale}/*.php`).
     *
     * @return array<string, array<string, string>>
     */
    private function loadProjectTranslations(): array
    {
        $arMap = [];
        $enMap = [];

        $candidateDirs = array_values(array_unique(array_filter([
            function_exists('lang_path') ? lang_path() : null,
            function_exists('base_path') ? base_path('lang') : null,
            function_exists('resource_path') ? resource_path('lang') : null,
            dirname(__DIR__, 2) . '/resources/lang',
        ])));

        foreach ($candidateDirs as $dir) {
            if (!is_dir((string) $dir)) {
                continue;
            }

            // JSON translation files: ar.json, en.json
            foreach (['ar' => &$arMap, 'en' => &$enMap] as $locale => &$targetMap) {
                $jsonFile = rtrim((string) $dir, '/') . '/' . $locale . '.json';
                if (is_file($jsonFile)) {
                    $decoded = json_decode(file_get_contents($jsonFile) ?: '', true);
                    if (is_array($decoded)) {
                        foreach ($decoded as $k => $v) {
                            if (is_scalar($v)) {
                                $targetMap[mb_strtolower(trim((string) $k), 'UTF-8')] = trim((string) $v);
                            }
                        }
                    }
                }

                // PHP translation files under {dir}/{locale}/*.php
                $localeDir = rtrim((string) $dir, '/') . '/' . $locale;
                if (is_dir($localeDir)) {
                    foreach (glob($localeDir . '/*.php') ?: [] as $phpFile) {
                        $arr = @include $phpFile;
                        if (is_array($arr)) {
                            $this->flattenTranslations($arr, '', $targetMap);
                        }
                    }
                }
            }
            unset($targetMap);
        }

        return [
            'ar' => $arMap,
            'en' => $enMap,
        ];
    }

    /**
     * @param array<mixed, mixed> $items
     * @param array<string, string> $out
     */
    private function flattenTranslations(array $items, string $prefix, array &$out): void
    {
        foreach ($items as $k => $v) {
            $key = $prefix !== '' ? $prefix . '.' . (string) $k : (string) $k;
            if (is_array($v)) {
                $this->flattenTranslations($v, $key, $out);
            } elseif (is_scalar($v)) {
                $cleanVal = trim((string) $v);
                if ($cleanVal !== '') {
                    $out[mb_strtolower($key, 'UTF-8')] = $cleanVal;
                    $lastSegment = (string) Str::afterLast($key, '.');
                    if ($lastSegment !== '') {
                        $out[mb_strtolower($lastSegment, 'UTF-8')] = $cleanVal;
                    }
                }
            }
        }
    }

    /**
     * Finds matching Arabic translation from loaded lang files for a table/model name.
     *
     * @param array<string, array<string, string>> $translations
     * @return array<int, string>
     */
    private function matchTranslationTerms(string $needle, string $modelClass, array $translations): array
    {
        $arMap = $translations['ar'] ?? [];
        if ($arMap === []) {
            return [];
        }

        $candidates = array_values(array_unique(array_filter([
            mb_strtolower(trim($needle), 'UTF-8'),
            mb_strtolower(Str::singular(trim($needle)), 'UTF-8'),
            mb_strtolower(str_replace('_', ' ', trim($needle)), 'UTF-8'),
            $modelClass !== '' ? mb_strtolower(class_basename($modelClass), 'UTF-8') : '',
        ])));

        $found = [];
        foreach ($candidates as $cand) {
            if ($cand === '') {
                continue;
            }
            if (isset($arMap[$cand]) && $arMap[$cand] !== '') {
                $found[] = $arMap[$cand];
            }
            foreach ($arMap as $tKey => $tVal) {
                $tKeyStr = (string) $tKey;
                $tValStr = trim((string) $tVal);
                if ($tKeyStr === '' || $tValStr === '') {
                    continue;
                }
                if (
                    $tKeyStr === $cand
                    || str_ends_with($tKeyStr, '.' . $cand)
                    || str_starts_with($tKeyStr, $cand . '.')
                ) {
                    $found[] = $tValStr;
                }
            }
        }

        return array_values(array_unique(array_slice($found, 0, 8)));
    }

    /**
     * Expands an Arabic noun/phrase into common Arabic/Egyptian variants (singular, plural, definite al-).
     *
     * @return array<int, string>
     */
    private function expandArabicVariants(string $term): array
    {
        $clean = trim($term);
        if ($clean === '') {
            return [];
        }

        $variants = [$clean];

        // Add definite "ال" if not already present on words
        $words = preg_split('/\s+/u', $clean) ?: [];
        $defWords = [];
        foreach ($words as $w) {
            if (mb_strlen($w, 'UTF-8') >= 2 && !str_starts_with((string) $w, 'ال')) {
                $defWords[] = 'ال' . $w;
            } else {
                $defWords[] = $w;
            }
        }
        $defPhrase = trim(implode(' ', $defWords));
        if ($defPhrase !== '' && $defPhrase !== $clean) {
            $variants[] = $defPhrase;
        }

        // Common plural <-> singular Arabic patterns
        $pluralMap = [
            'منتج' => ['منتجات', 'المنتج', 'المنتجات', 'سلعة', 'سلع', 'السلع'],
            'منتجات' => ['منتج', 'المنتج', 'المنتجات', 'سلعة', 'سلع'],
            'تاجر' => ['تجار', 'التاجر', 'التجار', 'معرض', 'معارض', 'المعارض'],
            'تجار' => ['تاجر', 'التاجر', 'التجار', 'معرض', 'معارض'],
            'اعلان' => ['إعلان', 'اعلانات', 'إعلانات', 'الإعلانات'],
            'إعلان' => ['اعلان', 'اعلانات', 'إعلانات', 'الإعلانات'],
            'إعلانات' => ['اعلان', 'إعلان', 'اعلانات', 'الإعلانات'],
            'طلب' => ['طلبات', 'الطلب', 'الطلبات', 'اوردر', 'اوردرات', 'أوردر', 'أوردرات'],
            'طلبات' => ['طلب', 'الطلب', 'الطلبات', 'اوردر', 'اوردرات'],
            'مستخدم' => ['مستخدمين', 'المستخدم', 'المستخدمين', 'عضو', 'اعضاء', 'أعضاء'],
            'عميل' => ['عملاء', 'العميل', 'العملاء', 'زبون', 'زباين', 'زبائن'],
            'سيارة' => ['سيارات', 'السيارة', 'السيارات', 'عربية', 'عربيات', 'العربية', 'العربيات'],
            'سيارات' => ['سيارة', 'السيارة', 'السيارات', 'عربية', 'عربيات'],
            'قسم' => ['اقسام', 'أقسام', 'الأقسام', 'تصنيف', 'تصنيفات', 'التصنيفات'],
            'ماركة' => ['ماركات', 'الماركة', 'الماركات', 'براند', 'براندات', 'البراندات'],
            'مناقصة' => ['مناقصات', 'المناقصة', 'المناقصات'],
            'فاتورة' => ['فواتير', 'الفاتورة', 'الفواتير'],
            'دفعة' => ['دفعات', 'مدفوعات', 'المدفوعات'],
            'تقييم' => ['تقييمات', 'التقييمات'],
            'اشعار' => ['إشعار', 'اشعارات', 'إشعارات', 'الإشعارات'],
            'إشعار' => ['اشعار', 'اشعارات', 'إشعارات', 'الإشعارات'],
        ];

        foreach ($words as $w) {
            $wNoAl = str_starts_with((string) $w, 'ال') ? mb_substr($w, 2, null, 'UTF-8') : $w;
            if (isset($pluralMap[$w])) {
                $variants = array_merge($variants, $pluralMap[$w]);
            }
            if (isset($pluralMap[$wNoAl])) {
                $variants = array_merge($variants, $pluralMap[$wNoAl]);
            }
        }

        return array_values(array_unique(array_filter($variants)));
    }
}
