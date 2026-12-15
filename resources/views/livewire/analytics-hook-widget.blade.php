@php
    $locale = app()->getLocale();
    $isArabic = str_starts_with(strtolower((string) $locale), 'ar');
    $dir = $isArabic ? 'rtl' : 'ltr';

    $labels = $isArabic ? [
        'title' => 'مساعد التحليلات',
        'today' => 'اليوم',
        'last_7_days' => '7 أيام',
        'last_30_days' => '30 يوم',
        'empty' => 'اسأل عن أي عدد أو إحصائية لليوم أو 7 أيام أو 30 يوم.',
        'placeholder' => 'اكتب سؤالك هنا...',
        'ask' => 'اسأل',
        'button' => 'التحليلات',
        'close' => 'إغلاق',
        'main_label' => 'النتيجة',
        'chart_title' => 'مقارنة الفترات',
    ] : [
        'title' => 'Analytics Assistant',
        'today' => 'Today',
        'last_7_days' => '7 Days',
        'last_30_days' => '30 Days',
        'empty' => 'Ask a count question for today, 7d, or 30d.',
        'placeholder' => 'Type your question...',
        'ask' => 'Ask',
        'button' => 'Analytics',
        'close' => 'Close',
        'main_label' => 'Count',
        'chart_title' => 'Period Breakdown',
    ];
@endphp

<div dir="{{ $dir }}" wire:key="analytics-hook-{{ $locale }}" class="fixed bottom-5 {{ $isArabic ? 'left-5' : 'right-5' }} z-50 fi-font">
    @if ($isOpen)
        <div class="mb-3 w-80 sm:w-96 fi-section rounded-xl bg-white dark:bg-gray-900 shadow-2xl ring-1 ring-gray-950/10 dark:ring-white/10 overflow-hidden flex flex-col">
            {{-- Filament-style Top Header --}}
            <div class="fi-section-header flex items-center justify-between px-4 py-3 bg-gray-950 dark:bg-gray-950 text-white border-b border-gray-800">
                <div class="flex items-center gap-2.5">
                    <span class="inline-flex h-2.5 w-2.5 rounded-full bg-amber-400"></span>
                    <span class="fi-section-header-heading text-sm font-semibold tracking-tight">{{ $labels['title'] }}</span>
                </div>
                <x-filament::icon-button
                    icon="heroicon-m-x-mark"
                    color="gray"
                    size="sm"
                    :label="$labels['close']"
                    wire:click="toggleDrawer"
                />
            </div>

            {{-- Chat Thread: Question Bubble above Assistant Answer Card --}}
            <div class="p-3.5 space-y-3 max-h-80 overflow-y-auto text-xs bg-gray-50/70 dark:bg-gray-900/60">
                @forelse ($messages as $msg)
                    @if (($msg['role'] ?? 'assistant') === 'user')
                        <div class="flex {{ $isArabic ? 'justify-start' : 'justify-end' }}">
                            <div class="max-w-[85%] rounded-2xl px-3.5 py-2 bg-amber-500 text-white font-medium shadow-sm">
                                {{ $msg['text'] ?? '' }}
                            </div>
                        </div>
                    @elseif (($msg['type'] ?? '') === 'clarification')
                        <div class="rounded-xl bg-amber-50/90 dark:bg-amber-950/40 p-3 shadow-sm ring-1 ring-amber-200 dark:ring-amber-800/60 space-y-2">
                            <div class="text-xs font-semibold text-amber-950 dark:text-amber-100">
                                {{ $msg['text'] ?? '' }}
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach (($msg['options'] ?? []) as $opt)
                                    <x-filament::button
                                        type="button"
                                        size="xs"
                                        color="warning"
                                        wire:click="selectCandidateTable('{{ $opt['table'] }}')"
                                    >
                                        {{ $opt['label'] }}
                                    </x-filament::button>
                                @endforeach
                            </div>
                        </div>
                    @elseif (($msg['type'] ?? '') === 'stats')
                        @php
                            $cToday = (float) ($msg['counts']['today'] ?? 0);
                            $c7 = (float) ($msg['counts']['7_days'] ?? 0);
                            $c30 = (float) ($msg['counts']['30_days'] ?? 0);
                            $selectedVal = (float) ($msg['value'] ?? $cToday);
                            $maxVal = max($cToday, $c7, $c30, 1);
                            $pctToday = max(8, min(100, (int) round(($cToday / $maxVal) * 100)));
                            $pct7 = max(8, min(100, (int) round(($c7 / $maxVal) * 100)));
                            $pct30 = max(8, min(100, (int) round(($c30 / $maxVal) * 100)));

                            $fmt = static fn (float $n): string => floor($n) == $n ? number_format((int) $n) : number_format($n, 2);
                        @endphp
                        <div class="rounded-xl bg-white dark:bg-gray-800/90 p-3 shadow-sm ring-1 ring-gray-950/5 dark:ring-white/10 space-y-2.5">
                            {{-- Highlighted Main Count --}}
                            <div class="flex items-center justify-between gap-2 pb-2 border-b border-gray-100 dark:border-gray-700">
                                <span class="text-[11px] font-semibold text-gray-500 dark:text-gray-400">
                                    {{ $labels['main_label'] }}
                                </span>
                                <x-filament::badge color="success" size="lg">
                                    {{ $fmt($selectedVal) }}
                                </x-filament::badge>
                            </div>

                            {{-- 3 Period Stat Cards --}}
                            <div class="grid grid-cols-3 gap-1.5 text-center">
                                <div class="rounded-lg bg-sky-50 dark:bg-sky-950/50 ring-1 ring-sky-200/80 dark:ring-sky-800/60 p-2">
                                    <div class="text-[10px] font-semibold text-sky-700 dark:text-sky-300">{{ $labels['today'] }}</div>
                                    <div class="text-xs font-bold text-sky-950 dark:text-sky-100 mt-0.5">{{ $fmt($cToday) }}</div>
                                </div>
                                <div class="rounded-lg bg-amber-50 dark:bg-amber-950/50 ring-1 ring-amber-200/80 dark:ring-amber-800/60 p-2">
                                    <div class="text-[10px] font-semibold text-amber-700 dark:text-amber-300">{{ $labels['last_7_days'] }}</div>
                                    <div class="text-xs font-bold text-amber-950 dark:text-amber-100 mt-0.5">{{ $fmt($c7) }}</div>
                                </div>
                                <div class="rounded-lg bg-indigo-50 dark:bg-indigo-950/50 ring-1 ring-indigo-200/80 dark:ring-indigo-800/60 p-2">
                                    <div class="text-[10px] font-semibold text-indigo-700 dark:text-indigo-300">{{ $labels['last_30_days'] }}</div>
                                    <div class="text-xs font-bold text-indigo-950 dark:text-indigo-100 mt-0.5">{{ $fmt($c30) }}</div>
                                </div>
                            </div>

                            {{-- Mini Chart Breakdown --}}
                            <div class="pt-1 space-y-1.5">
                                <div class="text-[10px] font-semibold text-gray-400">{{ $labels['chart_title'] }}</div>
                                <div class="space-y-1.5">
                                    <div class="flex items-center gap-2 text-[10px]">
                                        <span class="w-12 text-gray-600 dark:text-gray-300 shrink-0">{{ $labels['today'] }}</span>
                                        <div class="flex-1 h-2 rounded-full bg-gray-100 dark:bg-gray-700 overflow-hidden">
                                            <div class="h-full rounded-full bg-sky-500" style="width: {{ $pctToday }}%"></div>
                                        </div>
                                        <span class="w-8 text-end font-semibold text-gray-700 dark:text-gray-200">{{ $fmt($cToday) }}</span>
                                    </div>
                                    <div class="flex items-center gap-2 text-[10px]">
                                        <span class="w-12 text-gray-600 dark:text-gray-300 shrink-0">{{ $labels['last_7_days'] }}</span>
                                        <div class="flex-1 h-2 rounded-full bg-gray-100 dark:bg-gray-700 overflow-hidden">
                                            <div class="h-full rounded-full bg-amber-500" style="width: {{ $pct7 }}%"></div>
                                        </div>
                                        <span class="w-8 text-end font-semibold text-gray-700 dark:text-gray-200">{{ $fmt($c7) }}</span>
                                    </div>
                                    <div class="flex items-center gap-2 text-[10px]">
                                        <span class="w-12 text-gray-600 dark:text-gray-300 shrink-0">{{ $labels['last_30_days'] }}</span>
                                        <div class="flex-1 h-2 rounded-full bg-gray-100 dark:bg-gray-700 overflow-hidden">
                                            <div class="h-full rounded-full bg-indigo-500" style="width: {{ $pct30 }}%"></div>
                                        </div>
                                        <span class="w-8 text-end font-semibold text-gray-700 dark:text-gray-200">{{ $fmt($c30) }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @else
                        <div class="rounded-xl p-2.5 bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-200 font-medium">
                            {{ $msg['text'] ?? '' }}
                        </div>
                    @endif
                @empty
                    <div class="text-center text-gray-400 py-6">
                        {{ $labels['empty'] }}
                    </div>
                @endforelse
            </div>

            {{-- Filament-style Input + Button --}}
            <form wire:submit="askQuestion" class="p-2.5 border-t border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 flex items-center gap-2">
                <x-filament::input.wrapper class="flex-1">
                    <x-filament::input
                        type="text"
                        wire:model.defer="question"
                        :placeholder="$labels['placeholder']"
                    />
                </x-filament::input.wrapper>

                <x-filament::button
                    type="submit"
                    size="sm"
                    wire:loading.attr="disabled"
                >
                    {{ $labels['ask'] }}
                </x-filament::button>
            </form>
        </div>
    @endif

    <x-filament::button
        type="button"
        wire:click="toggleDrawer"
        icon="heroicon-m-chat-bubble-left-right"
        class="ms-auto shadow-xl"
    >
        {{ $labels['button'] }}
    </x-filament::button>
</div>
