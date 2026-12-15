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
        <div class="mb-3 w-80 sm:w-96 max-h-[75vh] fi-section rounded-xl bg-white dark:bg-gray-900 shadow-2xl ring-1 ring-gray-950/10 dark:ring-white/10 overflow-hidden flex flex-col">
            {{-- Filament-style Top Header --}}
            <div class="fi-section-header flex items-center justify-between px-4 py-3 bg-gray-950 dark:bg-gray-950 text-white border-b border-gray-800">
                <div class="flex items-center gap-2.5">
                    <span class="inline-flex h-2.5 w-2.5 rounded-full bg-amber-400"></span>
                    <span class="fi-section-header-heading text-sm font-semibold tracking-tight">{{ $labels['title'] }}</span>
                </div>
                <button
                    type="button"
                    wire:click="toggleDrawer"
                    aria-label="{{ $labels['close'] }}"
                    title="{{ $labels['close'] }}"
                    class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-white/10 hover:bg-red-500/80 text-white text-sm font-bold transition cursor-pointer"
                >
                    ✕
                </button>
            </div>

            {{-- Chat Thread: Question Bubble above Assistant Answer Card --}}
            <div class="p-3.5 space-y-3 flex-1 min-h-0 max-h-72 overflow-y-auto text-xs bg-gray-50/70 dark:bg-gray-900/60 scroll-smooth">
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
                    @elseif (($msg['type'] ?? '') === 'reply')
                        <div class="flex {{ $isArabic ? 'justify-end' : 'justify-start' }}">
                            <div class="max-w-[85%] rounded-2xl px-3.5 py-2.5 bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-100 font-semibold shadow-sm ring-1 ring-gray-200 dark:ring-gray-700">
                                {{ $msg['text'] ?? '' }}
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


            {{-- Clickable Suggestions Chips --}}
            @if (!empty($suggestedQuestions))
                <div class="px-3.5 py-2 bg-gray-50 dark:bg-gray-800/60 border-t border-gray-100 dark:border-gray-800 flex flex-wrap gap-1.5">
                    @foreach ($suggestedQuestions as $sugg)
                        <button
                            type="button"
                            x-on:click="$wire.askSuggestion({{ json_encode($sugg, JSON_UNESCAPED_UNICODE) }})"
                            class="text-[11px] font-medium px-2.5 py-1 rounded-full bg-amber-500/10 hover:bg-amber-500/20 text-amber-800 dark:text-amber-200 ring-1 ring-amber-500/30 transition cursor-pointer"
                        >
                            {{ $sugg }}
                        </button>
                    @endforeach
                </div>
            @endif

            {{-- Filament-style Input + Button --}}
            <form wire:submit.prevent="askQuestion" class="p-2.5 border-t border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 flex items-center gap-2">
                <x-filament::input.wrapper class="flex-1">
                    <x-filament::input
                        type="text"
                        wire:model.live="question"
                        wire:keydown.enter.prevent="askQuestion"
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

    <div class="flex items-center gap-2 {{ $isArabic ? 'justify-start' : 'justify-end' }}">
        @if ($isOpen)
            <button
                type="button"
                wire:click="toggleDrawer"
                aria-label="{{ $labels['close'] }}"
                title="{{ $labels['close'] }}"
                class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-gray-900/85 hover:bg-red-600 text-white text-sm font-bold shadow-lg transition cursor-pointer"
            >
                ✕
            </button>
        @endif

        <x-filament::button
            type="button"
            wire:click="toggleDrawer"
            icon="heroicon-m-chat-bubble-left-right"
            class="shadow-xl"
        >
            {{ $labels['button'] }}
        </x-filament::button>
    </div>
</div>
