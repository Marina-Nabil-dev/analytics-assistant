<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Livewire;

use Bolbol\AnalyticsAssistant\Support\QuestionSnapshotService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

final class AnalyticsHookWidget extends Component
{
    public bool $isOpen = false;
    public string $question = '';
    public string $tableName = '';
    public string $period = 'today';
    public string $uiLocale = 'ar-EG';

    /** @var array<int, array<string, mixed>> */
    public array $messages = [];

    /** @var array<int, string> */
    public array $availableTables = [];

    public function mount(?string $defaultTable = null): void
    {
        $tables = array_keys((array) config('analytics-assistant.tables', []));
        $this->availableTables = $tables;
        $this->tableName = $defaultTable ?: ($tables[0] ?? '');

        $this->loadRecentSnapshots();
    }

    public function toggleDrawer(): void
    {
        $this->isOpen = !$this->isOpen;
    }

    public function askQuestion(QuestionSnapshotService $snapshotService): void
    {
        $trimmed = trim($this->question);
        if ($trimmed === '') {
            return;
        }

        $targetTable = $this->tableName !== ''
            ? $this->tableName
            : (string) (array_key_first((array) config('analytics-assistant.tables', [])) ?? '');

        if ($targetTable === '') {
            $this->messages[] = [
                'role' => 'assistant',
                'text' => str_starts_with($this->uiLocale, 'ar')
                    ? 'برجاء ضبط جدول واحد على الأقل داخل config/analytics-assistant.php تحت tables.'
                    : 'Please configure at least one table under tables in config/analytics-assistant.php.',
                'meta' => null,
            ];
            return;
        }

        $this->messages[] = [
            'role' => 'user',
            'text' => $trimmed,
            'meta' => null,
        ];

        $result = $snapshotService->ask(
            question: $trimmed,
            tableName: $targetTable,
            requestedPeriod: $this->period,
        );

        $val = $result['value'] ?? 0;
        $cToday = $result['counts']['today'] ?? 0;
        $c7 = $result['counts']['7_days'] ?? 0;
        $c30 = $result['counts']['30_days'] ?? 0;

        $replyText = str_starts_with($this->uiLocale, 'ar')
            ? "النتيجة ({$this->period}): {$val} — (اليوم: {$cToday} | 7 أيام: {$c7} | 30 يوم: {$c30})"
            : "Result ({$this->period}): {$val} — (Today: {$cToday} | 7d: {$c7} | 30d: {$c30})";

        $this->messages[] = [
            'role' => 'assistant',
            'text' => $replyText,
            'meta' => [
                'metric_key' => $result['metric_key'] ?? null,
                'from_cache' => $result['from_cache'] ?? false,
                'synced_at' => $result['synced_at'] ?? null,
            ],
        ];

        $this->question = '';
    }

    private function loadRecentSnapshots(): void
    {
        $rows = DB::table('analytics_question_snapshots')
            ->orderByDesc('updated_at')
            ->limit(4)
            ->get();

        foreach ($rows->reverse() as $row) {
            $this->messages[] = [
                'role' => 'assistant',
                'text' => "{$row->normalized_question}: اليوم {$row->count_today} | 7 أيام {$row->count_7_days} | 30 يوم {$row->count_30_days}",
                'meta' => [
                    'metric_key' => $row->metric_key,
                    'from_cache' => true,
                    'synced_at' => $row->synced_at,
                ],
            ];
        }
    }

    public function render(): View
    {
        return view('analytics-assistant::livewire.analytics-hook-widget', [
            'isRtl' => str_starts_with($this->uiLocale, 'ar'),
        ]);
    }
}
