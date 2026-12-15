<div dir="{{ $isRtl ? 'rtl' : 'ltr' }}" class="fixed bottom-5 {{ $isRtl ? 'left-5' : 'right-5' }} z-50 font-sans">
    @if ($isOpen)
        <div class="mb-3 w-80 sm:w-96 rounded-2xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 shadow-2xl overflow-hidden flex flex-col">
            <div class="flex items-center justify-between px-4 py-3 bg-indigo-600 text-white">
                <div class="flex items-center gap-2">
                    <span class="inline-block h-2.5 w-2.5 rounded-full bg-emerald-300"></span>
                    <span class="text-sm font-bold">{{ $isRtl ? 'مساعد التحليلات (Bolbol)' : 'Bolbol Analytics Hook' }}</span>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" wire:click="$set('uiLocale', '{{ $isRtl ? 'en' : 'ar-EG' }}')" class="text-[11px] px-2 py-0.5 rounded bg-white/15 hover:bg-white/25">
                        {{ $isRtl ? 'EN' : 'عربي' }}
                    </button>
                    <button type="button" wire:click="toggleDrawer" aria-label="Close" class="text-white/90 hover:text-white text-sm font-bold px-1">
                        ✕
                    </button>
                </div>
            </div>

            <div class="px-3 py-2 bg-gray-50 dark:bg-gray-800/70 border-b border-gray-200 dark:border-gray-700 flex items-center gap-2 text-xs">
                <select wire:model.live="tableName" class="flex-1 rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900 text-xs py-1">
                    @forelse ($availableTables as $tbl)
                        <option value="{{ $tbl }}">{{ $tbl }}</option>
                    @empty
                        <option value="">{{ $isRtl ? 'لا توجد جداول مضبوطة' : 'No tables configured' }}</option>
                    @endforelse
                </select>

                <select wire:model.live="period" class="rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900 text-xs py-1">
                    <option value="today">{{ $isRtl ? 'اليوم' : 'Today' }}</option>
                    <option value="last_7_days">{{ $isRtl ? 'آخر 7 أيام' : '7 Days' }}</option>
                    <option value="last_30_days">{{ $isRtl ? 'آخر 30 يوم' : '30 Days' }}</option>
                </select>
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
                        {{ $isRtl ? 'اسأل عن أي إحصائية لليوم أو آخر 7 و30 يوم.' : 'Ask any count question for today, 7d, or 30d.' }}
                    </div>
                @endforelse
            </div>

            <form wire:submit="askQuestion" class="p-2.5 border-t border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 flex items-center gap-2">
                <input
                    type="text"
                    wire:model.defer="question"
                    placeholder="{{ $isRtl ? 'اكتب سؤالك هنا...' : 'Type your question...' }}"
                    class="flex-1 rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-800 text-xs px-3 py-2"
                />
                <button
                    type="submit"
                    wire:loading.attr="disabled"
                    class="px-3 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold disabled:opacity-50"
                >
                    {{ $isRtl ? 'اسأل' : 'Ask' }}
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
        <span class="text-xs font-bold">{{ $isRtl ? 'التحليلات' : 'Analytics' }}</span>
    </button>
</div>
