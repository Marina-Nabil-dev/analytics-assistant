<?php

use Bolbol\AnalyticsAssistant\Drivers\HttpStructuredIntentDriver;
use Bolbol\AnalyticsAssistant\Services\QueryResolverEngine;
use Illuminate\Support\Facades\Http;

it('resolves egyptian arabic compound queries on Laravel 11 using HttpStructuredIntentDriver', function () {
    config()->set('analytics-assistant.ai.driver', 'http');
    config()->set('analytics-assistant.ai.provider', 'gemini');
    config()->set('analytics-assistant.ai.model', 'gemini-2.5-flash');
    config()->set('analytics-assistant.ai.api_key', 'test-key');

    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            [
                                'text' => json_encode([
                                    'status' => 'resolved',
                                    'table' => 'ads',
                                    'scopes' => ['used'],
                                    'conditions' => [
                                        ['column' => 'status', 'operator' => '=', 'value' => 'pending'],
                                    ],
                                    'time_window' => 'this_week',
                                    'clarification_tables' => [],
                                ]),
                            ],
                        ],
                    ],
                ],
            ],
        ], 200),
    ]);

    $tables = [
        'ads' => [
            'model' => new class {
                public static function query()
                {
                    return new class {
                        public function getModel() { return $this; }
                        public function scopeUsed() { return $this; }
                        public function used() { return $this; }
                        public function where($col, $op, $val) { return $this; }
                        public function count() { return 19; }
                    };
                }
            },
            'label_ar' => 'الإعلانات',
            'label_en' => 'Ads',
            'date_column' => 'created_at',
            'scopes' => ['used'],
            'columns' => ['status'],
        ],
    ];

    $engine = new QueryResolverEngine(new HttpStructuredIntentDriver());
    $result = $engine->resolve('كام إعلان مستعمل لسه متراجعتش من أول الأسبوع؟', $tables);

    expect($result['status'])->toBe('resolved')
        ->and($result['table'])->toBe('ads')
        ->and($result['count'])->toBe(19)
        ->and($result['scopes'])->toBe(['used']);
});
