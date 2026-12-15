<div dir="{{ $isRtl ? 'rtl' : 'ltr' }}" class="grid grid-cols-1 lg:grid-cols-12 gap-4">
    <aside class="lg:col-span-3 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-3 space-y-3">
        <div class="flex items-center justify-between gap-2">
            <h2 class="text-sm font-semibold">{{ $isRtl ? 'المحادثات' : 'Conversations' }}</h2>
            <button
                type="button"
                wire:click="createConversation"
                class="px-2.5 py-1.5 text-xs font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-500"
            >
                {{ $isRtl ? '+ محادثة جديدة' : '+ New Chat' }}
            </button>
        </div>

        <div class="flex gap-1.5">
            <button type="button" wire:click="$set('uiLocale', 'ar-EG')" class="px-2 py-1 text-xs rounded border {{ $uiLocale === 'ar-EG' ? 'bg-gray-100 dark:bg-gray-800 font-bold' : '' }}">مصري</button>
            <button type="button" wire:click="$set('uiLocale', 'en')" class="px-2 py-1 text-xs rounded border {{ $uiLocale === 'en' ? 'bg-gray-100 dark:bg-gray-800 font-bold' : '' }}">EN</button>
        </div>

        <ul class="space-y-1 max-h-96 overflow-y-auto">
            @foreach ($conversations as $conv)
                <li>
                    <button
                        type="button"
                        wire:click="selectConversation({{ (int) $conv['id'] }})"
                        class="w-full text-start px-3 py-2 rounded-lg text-xs truncate {{ (int) $conv['id'] === $conversationId ? 'bg-primary-50 dark:bg-primary-950 text-primary-700 dark:text-primary-300 font-semibold' : 'hover:bg-gray-50 dark:hover:bg-gray-800' }}"
                    >
                        {{ $conv['title'] ?? ('#' . $conv['id']) }}
                    </button>
                </li>
            @endforeach
        </ul>
    </aside>

    <section class="lg:col-span-9 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-4 flex flex-col justify-between space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-gray-100 dark:border-gray-800 text-xs">
            <div class="flex items-center gap-2">
                <label class="font-medium">{{ $isRtl ? 'المصدر:' : 'Source:' }}</label>
                <select wire:model.live="selectedSource" class="rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 text-xs">
                    <option value="database">{{ $isRtl ? 'قاعدة البيانات' : 'Database' }}</option>
                    <option value="excel">{{ $isRtl ? 'ملف إكسيل' : 'Excel Import' }}</option>
                </select>

                @if ($selectedSource === 'excel')
                    <select wire:model.live="selectedImportId" class="rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 text-xs">
                        <option value="">{{ $isRtl ? 'اختر ملف الاستيراد' : 'Select import batch' }}</option>
                        @foreach ($imports as $imp)
                            <option value="{{ $imp->id }}">#{{ $imp->id }} - {{ $imp->original_filename }}</option>
                        @endforeach
                    </select>
                @endif
            </div>

            <div class="flex flex-wrap items-center gap-1.5">
                <select wire:model="fallbackMetric" class="rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 text-xs">
                    <option value="">{{ $isRtl ? 'مؤشر محدد...' : 'Fallback metric...' }}</option>
                    @foreach ($metrics as $mKey => $mObj)
                        <option value="{{ $mKey }}">{{ $mObj->label($isRtl ? 'ar' : 'en') }}</option>
                    @endforeach
                </select>

                <select wire:model="fallbackPeriod" class="rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 text-xs">
                    @foreach ($periods as $p)
                        <option value="{{ $p->value }}">{{ $p->value }}</option>
                    @endforeach
                </select>

                <button type="button" wire:click="runFallbackSelection" class="px-2.5 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 hover:bg-gray-50 dark:hover:bg-gray-800">
                    {{ $isRtl ? 'تشغيل' : 'Run' }}
                </button>
            </div>
        </div>

        <div class="space-y-3 max-h-[32rem] overflow-y-auto px-1">
            @foreach ($messages as $msg)
                @php
                    $isUser = $msg['role'] === 'user';
                    $payload = $msg['decoded_payload'] ?? [];
                    $msgDir = $payload['direction'] ?? ($isRtl ? 'rtl' : 'ltr');
                @endphp
                <div dir="{{ $msgDir }}" class="rounded-xl p-3.5 {{ $isUser ? 'bg-primary-50 dark:bg-primary-950/50 border border-primary-100 dark:border-primary-900' : 'bg-gray-50 dark:bg-gray-800/70 border border-gray-200 dark:border-gray-700' }}">
                    <div class="flex items-center justify-between text-[11px] text-gray-500 mb-1">
                        <span>{{ $isUser ? ($isRtl ? 'المدير' : 'Manager') : ($isRtl ? 'مساعد التحليلات' : 'Analytics Assistant') }}</span>
                        @if (!empty($payload['last_updated_at']))
                            <span>{{ $isRtl ? 'آخر تحديث:' : 'Last updated:' }} {{ $payload['last_updated_at'] }}</span>
                        @endif
                    </div>

                    <p class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ $msg['body'] }}</p>

                    @if (!empty($payload['items']) && is_array($payload['items']))
                        <div class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            @foreach ($payload['items'] as $card)
                                <div class="rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-3">
                                    <div class="text-xs text-gray-500">{{ $card['metricLabel'] ?? '' }} · {{ $card['periodLabel'] ?? '' }}</div>
                                    <div class="mt-1 flex items-baseline gap-2">
                                        <span class="text-xl font-bold text-gray-900 dark:text-white">{{ $card['value'] ?? 0 }}</span>
                                        @if (isset($card['percentageChange']) && $card['percentageChange'] !== null)
                                            <span class="text-xs font-semibold {{ $card['percentageChange'] >= 0 ? 'text-emerald-600' : 'text-rose-600' }}">
                                                {{ $card['percentageChange'] >= 0 ? '▲' : '▼' }} {{ abs((float) $card['percentageChange']) }}%
                                            </span>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    @if (!empty($payload['clarification_choices']) && is_array($payload['clarification_choices']))
                        <div class="mt-2.5 flex flex-wrap gap-2">
                            @foreach ($payload['clarification_choices'] as $choice)
                                <button
                                    type="button"
                                    wire:click="selectClarificationChoice({{ \Illuminate\Support\Js::from($choice) }})"
                                    class="px-3 py-1 text-xs rounded-lg bg-amber-100 text-amber-900 hover:bg-amber-200"
                                >
                                    {{ $choice }}
                                </button>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endforeach
        </div>

        <div class="rounded-xl border border-dashed border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-800/40 p-3 space-y-2">
            <div class="text-xs font-semibold text-gray-700 dark:text-gray-300">
                {{ $isRtl ? 'أسئلة مشابهة ومقترحة بعدها (ممكن تختار كـ Chip أو تبعت سؤال مشابه):' : 'Related follow-up questions (click a chip or ask a similar question):' }}
            </div>
            <div class="flex flex-wrap gap-1.5">
                @foreach ($nextQuestionChips as $chip)
                    <button
                        type="button"
                        wire:click="applyFollowUpChip({{ \Illuminate\Support\Js::from($chip['label']) }}, {{ \Illuminate\Support\Js::from($chip['locale']) }})"
                        class="px-3 py-1.5 rounded-full text-xs bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-700 hover:border-primary-500 hover:text-primary-600 transition"
                    >
                        {{ $chip['label'] }}
                    </button>
                @endforeach
            </div>
        </div>

        <form wire:submit="sendQuestion" class="pt-2 border-t border-gray-100 dark:border-gray-800 flex items-center gap-2">
            <input
                type="text"
                wire:model.defer="question"
                placeholder="{{ $isRtl ? 'اكتب سؤالك التحليلي هنا...' : 'Ask an analytics question...' }}"
                class="flex-1 rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-800 text-sm"
            />
            <button
                type="submit"
                wire:loading.attr="disabled"
                class="px-4 py-2.5 rounded-xl bg-primary-600 text-white text-sm font-medium hover:bg-primary-500 disabled:opacity-50"
            >
                <span wire:loading.remove wire:target="sendQuestion">{{ $isRtl ? 'إرسال' : 'Ask' }}</span>
                <span wire:loading wire:target="sendQuestion">{{ $isRtl ? 'جارٍ التحليل...' : 'Analyzing...' }}</span>
            </button>
        </form>
    </section>
</div>
