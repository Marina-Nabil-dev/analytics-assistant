<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Filament\Pages;

use Bolbol\AnalyticsAssistant\Contracts\TextNormalizer;
use Bolbol\AnalyticsAssistant\Support\AnalyticsPermissions;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final class IntentDatasetPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-sparkles';
    protected static string $view = 'analytics-assistant::filament.pages.intent-dataset';

    public string $newIntentKey = '';
    public string $newIntentMetric = '';
    public string $newIntentReportType = 'single_metric';
    public ?int $selectedIntentId = null;

    public string $newExamplePhrase = '';
    public string $newExampleLocale = 'ar-EG';

    public string $newKeyword = '';
    public float $newKeywordWeight = 1.5;
    public bool $isNegativeKeyword = false;

    public static function canAccess(): bool
    {
        return AnalyticsPermissions::can(Auth::user(), AnalyticsPermissions::INTENTS_MANAGE);
    }

    public function mount(): void
    {
        AnalyticsPermissions::ensureCan(Auth::user(), AnalyticsPermissions::INTENTS_MANAGE);

        $firstIntent = DB::table('analytics_intents')->orderBy('key')->first();
        if ($firstIntent !== null) {
            $this->selectedIntentId = (int) $firstIntent->id;
        }
    }

    public function createIntent(): void
    {
        AnalyticsPermissions::ensureCan(Auth::user(), AnalyticsPermissions::INTENTS_MANAGE);

        $this->validate([
            'newIntentKey' => ['required', 'string', 'max:100'],
            'newIntentMetric' => ['required', 'string', 'max:100'],
            'newIntentReportType' => ['required', 'string'],
        ]);

        $id = DB::table('analytics_intents')->insertGetId([
            'key' => $this->newIntentKey,
            'metric' => $this->newIntentMetric,
            'report_type' => $this->newIntentReportType,
            'supported_sources' => json_encode(['database', 'excel']),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->selectedIntentId = (int) $id;
        $this->newIntentKey = '';
    }

    public function addExample(TextNormalizer $normalizer): void
    {
        AnalyticsPermissions::ensureCan(Auth::user(), AnalyticsPermissions::INTENTS_MANAGE);

        $this->validate([
            'selectedIntentId' => ['required', 'integer'],
            'newExamplePhrase' => ['required', 'string', 'max:500'],
            'newExampleLocale' => ['required', 'in:ar-EG,en'],
        ]);

        $norm = $normalizer->normalize($this->newExamplePhrase);

        DB::table('analytics_intent_examples')->insert([
            'intent_id' => $this->selectedIntentId,
            'locale' => $this->newExampleLocale,
            'original_phrase' => $norm->original,
            'normalized_phrase' => $norm->normalized,
            'usage_count' => 0,
            'source' => 'manual',
            'is_approved' => true,
            'approved_by' => (int) Auth::id(),
            'approved_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->newExamplePhrase = '';
    }

    public function addKeyword(TextNormalizer $normalizer): void
    {
        AnalyticsPermissions::ensureCan(Auth::user(), AnalyticsPermissions::INTENTS_MANAGE);

        $this->validate([
            'selectedIntentId' => ['required', 'integer'],
            'newKeyword' => ['required', 'string', 'max:120'],
            'newExampleLocale' => ['required', 'in:ar-EG,en'],
            'newKeywordWeight' => ['required', 'numeric', 'min:0.1', 'max:5'],
        ]);

        $normKeyword = $normalizer->normalize($this->newKeyword)->normalized;
        if ($normKeyword === '') {
            return;
        }

        DB::table('analytics_intent_keywords')->updateOrInsert(
            [
                'intent_id' => $this->selectedIntentId,
                'locale' => $this->newExampleLocale,
                'keyword' => $normKeyword,
            ],
            [
                'weight' => $this->newKeywordWeight,
                'is_negative' => $this->isNegativeKeyword,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        $this->newKeyword = '';
        $this->isNegativeKeyword = false;
    }

    public function deleteExample(int $exampleId): void
    {
        AnalyticsPermissions::ensureCan(Auth::user(), AnalyticsPermissions::INTENTS_MANAGE);
        DB::table('analytics_intent_examples')->where('id', $exampleId)->delete();
    }

    public function deleteKeyword(int $keywordId): void
    {
        AnalyticsPermissions::ensureCan(Auth::user(), AnalyticsPermissions::INTENTS_MANAGE);
        DB::table('analytics_intent_keywords')->where('id', $keywordId)->delete();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $intents = DB::table('analytics_intents')->orderBy('key')->get();

        $examples = $this->selectedIntentId !== null
            ? DB::table('analytics_intent_examples')
                ->where('intent_id', $this->selectedIntentId)
                ->whereIn('locale', ['ar-EG', 'en'])
                ->orderByDesc('id')
                ->get()
            : collect();

        $keywords = $this->selectedIntentId !== null
            ? DB::table('analytics_intent_keywords')
                ->where('intent_id', $this->selectedIntentId)
                ->whereIn('locale', ['ar-EG', 'en'])
                ->orderByDesc('weight')
                ->get()
            : collect();

        $datasetJsonPreview = json_encode([
            'intents' => $intents,
            'selected_intent_keywords' => $keywords,
            'selected_intent_examples' => $examples,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        return [
            'intents' => $intents,
            'examples' => $examples,
            'keywords' => $keywords,
            'datasetJsonPreview' => $datasetJsonPreview ?: '{}',
        ];
    }
}
