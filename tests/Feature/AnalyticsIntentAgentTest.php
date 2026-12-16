<?php

use Bolbol\AnalyticsAssistant\Agents\AnalyticsIntentAgent;
use Bolbol\AnalyticsAssistant\Services\QueryResolverEngine;

it('resolves egyptian arabic compound intent using Laravel AI SDK structured output', function () {
    AnalyticsIntentAgent::fake([
        [
            'status' => 'resolved',
            'table' => 'ads',
            'scopes' => ['used'],
            'conditions' => [
                ['column' => 'status', 'operator' => '=', 'value' => 'pending'],
            ],
            'time_window' => 'this_week',
            'clarification_tables' => [],
        ],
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
                        public function count() { return 42; }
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

    $engine = new QueryResolverEngine();
    $result = $engine->resolve('كام إعلان مستعمل لسه متراجعتش من أول الأسبوع؟', $tables);

    expect($result['status'])->toBe('resolved')
        ->and($result['table'])->toBe('ads')
        ->and($result['count'])->toBe(42);
});
