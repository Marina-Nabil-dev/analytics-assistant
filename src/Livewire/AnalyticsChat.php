<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Livewire;

use Bolbol\AnalyticsAssistant\Contracts\MetricRegistry;
use Bolbol\AnalyticsAssistant\Enums\AnalyticsPeriod;
use Bolbol\AnalyticsAssistant\Enums\AnalyticsSource;
use Bolbol\AnalyticsAssistant\Support\AnalyticsPermissions;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

final class AnalyticsChat extends Component
{
    public string $uiLocale = 'ar-EG';
    public ?int $conversationId = null;
    public string $question = '';
    public string $selectedSource = 'database';
    public ?int $selectedImportId = null;
    public ?string $fallbackMetric = null;
    public ?string $fallbackPeriod = 'current_month';

    /** @var array<int, array<string, mixed>> */
    public array $conversations = [];

    /** @var array<int, array<string, mixed>> */
    public array $messages = [];

    /** @var array<int, array{label: string, locale: string}> */
    public array $nextQuestionChips = [
        ['label' => 'كام عدد الإعلانات المنشورة (published ads) الشهر ده؟', 'locale' => 'ar-EG'],
        ['label' => 'إجمالي المعاملات (transactions) الشهر ده كام؟', 'locale' => 'ar-EG'],
        ['label' => 'قارن اشتراكات التجار الشهر ده بالشهر اللي فات', 'locale' => 'ar-EG'],
        ['label' => 'عندنا كام طلب ترويج مستني؟', 'locale' => 'ar-EG'],
        ['label' => 'Compare subscriptions this month with last month', 'locale' => 'en'],
    ];

    public function mount(): void
    {
        AnalyticsPermissions::ensureCan(Auth::user(), AnalyticsPermissions::CHAT);
        $this->loadConversations();

        if ($this->conversations !== []) {
            $this->selectConversation((int) $this->conversations[0]['id']);
        } else {
            $this->createConversation();
        }
    }

    public function createConversation(): void
    {
        AnalyticsPermissions::ensureCan(Auth::user(), AnalyticsPermissions::CHAT);

        $id = DB::table('analytics_conversations')->insertGetId([
            'user_id' => (int) Auth::id(),
            'title' => str_starts_with($this->uiLocale, 'ar') ? 'محادثة تحليلات جديدة' : 'New Analytics Chat',
            'locale' => $this->uiLocale,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->loadConversations();
        $this->selectConversation((int) $id);
    }

    public function selectConversation(int $id): void
    {
        AnalyticsPermissions::ensureCan(Auth::user(), AnalyticsPermissions::CHAT);

        $conv = DB::table('analytics_conversations')
            ->where('id', $id)
            ->where('user_id', (int) Auth::id())
            ->first();

        if ($conv === null) {
            return;
        }

        $this->conversationId = (int) $conv->id;
        $this->uiLocale = (string) $conv->locale;
        $this->loadMessages();
    }

    public function applyFollowUpChip(string $prompt, string $locale): void
    {
        $this->uiLocale = $locale;
        $this->question = $prompt;
        $this->sendQuestion();
    }

    public function selectClarificationChoice(string $choice): void
    {
        $this->question = $choice;
        $this->sendQuestion();
    }

    public function runFallbackSelection(): void
    {
        AnalyticsPermissions::ensureCan(Auth::user(), AnalyticsPermissions::CHAT);

        $this->validate([
            'fallbackMetric' => ['required', 'string'],
            'fallbackPeriod' => ['required', 'string'],
        ]);

        $this->question = "metric:{$this->fallbackMetric} period:{$this->fallbackPeriod}";
        $this->sendQuestion();
    }

    public function sendQuestion(): void
    {
        AnalyticsPermissions::ensureCan(Auth::user(), AnalyticsPermissions::CHAT);

        $trimmed = trim($this->question);
        if ($trimmed === '' || $this->conversationId === null) {
            return;
        }

        $this->validate([
            'question' => ['required', 'string', 'max:1000'],
            'selectedSource' => ['required', 'in:database,excel'],
        ]);

        DB::table('analytics_messages')->insert([
            'conversation_id' => $this->conversationId,
            'role' => 'user',
            'body' => $trimmed,
            'payload' => json_encode([
                'source' => $this->selectedSource,
                'import_id' => $this->selectedImportId,
            ], JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $assistantBody = str_starts_with($this->uiLocale, 'ar')
            ? 'تم تجهيز التقرير. تقدر تسأل بعدها عن حاجات مشابهة من الاختيارات اللي تحت.'
            : 'Report ready. You can also explore related follow-up questions below.';

        $payload = [
            'direction' => str_starts_with($this->uiLocale, 'ar') ? 'rtl' : 'ltr',
            'source' => $this->selectedSource,
            'last_updated_at' => now()->timezone(config('analytics-assistant.timezone', 'Africa/Cairo'))->toDateTimeString(),
            'clarification_choices' => [],
            'follow_up_chips' => $this->nextQuestionChips,
        ];

        if (app()->bound('bolbol.analytics.pipeline')) {
            $handled = app('bolbol.analytics.pipeline')->handle([
                'user_id' => (int) Auth::id(),
                'conversation_id' => $this->conversationId,
                'question' => $trimmed,
                'locale' => $this->uiLocale,
                'source' => AnalyticsSource::from($this->selectedSource),
                'import_id' => $this->selectedImportId,
                'fallback_metric' => $this->fallbackMetric,
                'fallback_period' => $this->fallbackPeriod,
            ]);

            if (is_array($handled)) {
                $assistantBody = (string) ($handled['headline'] ?? $assistantBody);
                $payload = array_merge($payload, $handled);
                if (!empty($handled['follow_up_chips']) && is_array($handled['follow_up_chips'])) {
                    $this->nextQuestionChips = $handled['follow_up_chips'];
                }
            }
        }

        DB::table('analytics_messages')->insert([
            'conversation_id' => $this->conversationId,
            'role' => 'assistant',
            'body' => $assistantBody,
            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('analytics_conversations')
            ->where('id', $this->conversationId)
            ->update([
                'title' => mb_substr($trimmed, 0, 60, 'UTF-8'),
                'updated_at' => now(),
            ]);

        $this->question = '';
        $this->loadConversations();
        $this->loadMessages();
    }

    private function loadConversations(): void
    {
        $this->conversations = DB::table('analytics_conversations')
            ->where('user_id', (int) Auth::id())
            ->orderByDesc('updated_at')
            ->limit(25)
            ->get()
            ->map(static fn ($row): array => (array) $row)
            ->all();
    }

    private function loadMessages(): void
    {
        if ($this->conversationId === null) {
            $this->messages = [];
            return;
        }

        $this->messages = DB::table('analytics_messages')
            ->where('conversation_id', $this->conversationId)
            ->orderBy('id')
            ->get()
            ->map(static function ($row): array {
                $arr = (array) $row;
                $arr['decoded_payload'] = is_string($row->payload)
                    ? (json_decode($row->payload, true) ?? [])
                    : [];

                return $arr;
            })
            ->all();
    }

    public function render(MetricRegistry $registry): View
    {
        AnalyticsPermissions::ensureCan(Auth::user(), AnalyticsPermissions::CHAT);

        $isRtl = str_starts_with($this->uiLocale, 'ar');
        $imports = DB::table('analytics_imports')
            ->where('status', 'completed')
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        return view('analytics-assistant::livewire.analytics-chat', [
            'isRtl' => $isRtl,
            'metrics' => $registry->all(),
            'periods' => AnalyticsPeriod::cases(),
            'imports' => $imports,
        ]);
    }
}
