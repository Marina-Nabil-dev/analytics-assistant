@php
    $locale = app()->getLocale();
    $isArabic = str_starts_with(strtolower((string) $locale), 'ar');
    $dir = $isArabic ? 'rtl' : 'ltr';

    $labels = $isArabic ? [
        'title' => 'مساعد التحليلات',
        'auto_detect' => 'اكتشاف تلقائي من الموديلات',
        'today' => 'اليوم',
        'last_7_days' => 'آخر 7 أيام',
        'last_30_days' => 'آخر 30 يوم',
        'empty' => 'اسأل عن عدد أو إحصائية لليوم أو 7 أيام أو 30 يوم.',
        'placeholder' => 'اكتب سؤالك هنا...',
        'ask' => 'اسأل',
        'button' => 'التحليلات',
        'close' => 'إغلاق',
        'result' => 'النتيجة',
        'day_today' => 'اليوم',
        'd7' => '7 أيام',
        'd30' => '30 يوم',
        'no_tables' => 'لم يتم العثور على جداول أو موديلات. شغّل أمر generate-keywords أولاً.',
    ] : [
        'title' => 'Analytics Assistant',
        'auto_detect' => 'Auto-detect from models',
        'today' => 'Today',
        'last_7_days' => '7 Days',
        'last_30_days' => '30 Days',
        'empty' => 'Ask a count question for today, 7d, or 30d.',
        'placeholder' => 'Type your question...',
        'ask' => 'Ask',
        'button' => 'Analytics',
        'close' => 'Close',
        'result' => 'Result',
        'day_today' => 'Today',
        'd7' => '7d',
        'd30' => '30d',
        'no_tables' => 'No models or tables found. Run `php artisan analytics-assistant:generate-keywords` first.',
    ];
@endphp

<div dir="{{ $dir }}" wire:key="analytics-hook-{{ $locale }}" class="fixed bottom-5 {{ $isArabic ? 'left-5' : 'right-5' }} z-50 font-sans">
    @if ($isOpen)
        <div class="mb-3 w-80 sm:w-96 rounded-2xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 shadow-2xl overflow-hidden flex flex-col">
            <div class="flex items-center justify-between px-4 py-3 bg-indigo-600 text-white">
                <div class="flex items-center gap-2">
                    <span class="inline-block h-2.5 w-2.5 rounded-full bg-emerald-300"></span>
                    <span class="text-sm font-bold">{{ $labels['title'] }}</span>
                </div>
                <button type="button" wire:click="toggleDrawer" aria-label="{{ $labels['close'] }}" class="text-white/90 hover:text-white text-sm font-bold px-1 cursor-pointer">
                    ✕
                </button>
            </div>

            <div class="px-3 py-2 bg-gray-50 dark:bg-gray-800/70 border-b border-gray-200 dark:border-gray-700 flex items-center gap-2 text-xs">
                <div class="relative flex-1">
                    <select
                        wire:model.live="tableName"
                        class="w-full appearance-none rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-800 dark:text-gray-100 text-xs py-1.5 {{ $isArabic ? 'pr-3 pl-7' : 'pl-3 pr-7' }} focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    >
                        @forelse ($availableTables as $tbl)
                            <option value="{{ $tbl }}">{{ $tbl }}</option>
                        @empty
                            <option value="">{{ $labels['auto_detect'] }}</option>
                        @endforelse
                    </select>
                    <span class="pointer-events-none absolute inset-y-0 {{ $isArabic ? 'left-2' : 'right-2' }} flex items-center text-gray-500">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" />
                        </svg>
                    </span>
                </div>

                <div class="relative shrink-0">
                    <select
                        wire:model.live="period"
                        class="appearance-none rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-800 dark:text-gray-100 text-xs py-1.5 {{ $isArabic ? 'pr-3 pl-7' : 'pl-3 pr-7' }} focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    >
                        <option value="today">{{ $labels['today'] }}</option>
                        <option value="last_7_days">{{ $labels['last_7_days'] }}</option>
                        <option value="last_30_days">{{ $labels['last_30_days'] }}</option>
                    </select>
                    <span class="pointer-events-none absolute inset-y-0 {{ $isArabic ? 'left-2' : 'right-2' }} flex items-center text-gray-500">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" />
                        </svg>
                    </span>
                </div>
            </div>

            <div class="p-3 space-y-2.5 max-h-72 overflow-y-auto text-xs">
                @forelse ($messages as $msg)
                    <div class="rounded-xl p-2.5 {{ ($msg['role'] ?? 'assistant') === 'user' ? 'bg-indigo-50 dark:bg-indigo-950/60 text-indigo-950 dark:text-indigo-100' : 'bg-gray-100 dark:bg-gray-800 text-gray-800 dark:text-gray-100' }}">
                        <div class="font-medium leading-relaxed">{{ $msg['text'] ?? '' }}</div>
                        @if (!empty($msg['meta']['metric_key']))
                            <div class="mt-1 text-[10px] text-gray-500 dark:text-gray-400 flex flex-wrap gap-2">
                                <span>key: {{ $msg['meta']['metric_key'] }}</span>
                                @if (!empty($msg['meta']['synced_at']))
                                    <span>sync: {{ $msg['meta']['synced_at'] }}</span>
                                @endif
                            </div>
                        @endif
                    </div>
                @empty
                    <div class="text-center text-gray-500 py-6">
                        {{ $labels['empty'] }}
                    </div>
                @endforelse
            </div>

            <form wire:submit="askQuestion" class="p-2.5 border-t border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 flex items-center gap-2">
                <input
                    type="text"
                    wire:model.defer="question"
                    placeholder="{{ $labels['placeholder'] }}"
                    class="flex-1 rounded-xl border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-100 text-xs px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                />
                <button
                    type="submit"
                    wire:loading.attr="disabled"
                    class="px-3 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold disabled:opacity-50 cursor-pointer"
                >
                    {{ $labels['ask'] }}
                </button>
            </form>
        </div>
    @endif

    <button
        type="button"
        wire:click="toggleDrawer"
        class="ms-auto flex items-center gap-2 px-4 py-3 rounded-full bg-indigo-600 hover:bg-indigo-500 text-white shadow-xl transition cursor-pointer"
    >
        <span class="text-base">💬</span>
        <span class="text-xs font-bold">{{ $labels['button'] }}</span>
    </button>
</div>
