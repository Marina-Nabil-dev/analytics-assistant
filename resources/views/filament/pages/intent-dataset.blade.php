<x-filament-panels::page>
    <div dir="rtl" class="space-y-6">
        <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-4 space-y-3">
            <h3 class="text-sm font-bold">إضافة Intent جديد</h3>
            <form wire:submit="createIntent" class="grid grid-cols-1 sm:grid-cols-4 gap-2 text-xs">
                <input type="text" wire:model="newIntentKey" placeholder="Intent key (e.g. published_ads_count)" class="rounded border-gray-300 dark:bg-gray-800" />
                <input type="text" wire:model="newIntentMetric" placeholder="Metric key (e.g. published_ads)" class="rounded border-gray-300 dark:bg-gray-800" />
                <select wire:model="newIntentReportType" class="rounded border-gray-300 dark:bg-gray-800">
                    <option value="single_metric">single_metric</option>
                    <option value="period_comparison">period_comparison</option>
                    <option value="grouped_breakdown">grouped_breakdown</option>
                </select>
                <button type="submit" class="px-3 py-2 rounded bg-primary-600 text-white font-medium">حفظ</button>
            </form>
        </div>

        <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-4 space-y-4">
            <div class="flex flex-wrap items-center gap-2 text-xs">
                <label class="font-bold">اختر Intent للمراجعة أو الإضافة:</label>
                <select wire:model.live="selectedIntentId" class="rounded border-gray-300 dark:bg-gray-800">
                    @foreach ($intents as $it)
                        <option value="{{ $it->id }}">{{ $it->key }} ({{ $it->metric }})</option>
                    @endforeach
                </select>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                <form wire:submit="addKeyword" class="space-y-2 border rounded-lg p-3">
                    <div class="font-semibold">إضافة Keyword جديدة (مصري أو إنجليزي)</div>
                    <input type="text" wire:model="newKeyword" placeholder="الكلمة المفتاحية..." class="w-full rounded border-gray-300 dark:bg-gray-800" />
                    <div class="flex items-center gap-2">
                        <select wire:model="newExampleLocale" class="rounded border-gray-300 dark:bg-gray-800">
                            <option value="ar-EG">مصري (ar-EG)</option>
                            <option value="en">English (en)</option>
                        </select>
                        <input type="number" step="0.1" wire:model="newKeywordWeight" class="w-24 rounded border-gray-300 dark:bg-gray-800" />
                        <label class="inline-flex items-center gap-1">
                            <input type="checkbox" wire:model="isNegativeKeyword" /> استبعاد (Negative)
                        </label>
                    </div>
                    <button type="submit" class="px-3 py-1.5 rounded bg-emerald-600 text-white">إضافة Keyword</button>
                </form>

                <form wire:submit="addExample" class="space-y-2 border rounded-lg p-3">
                    <div class="font-semibold">إضافة مثال سؤال جديد</div>
                    <input type="text" wire:model="newExamplePhrase" placeholder="مثال: كام إعلان اتنشر الشهر ده؟" class="w-full rounded border-gray-300 dark:bg-gray-800" />
                    <select wire:model="newExampleLocale" class="rounded border-gray-300 dark:bg-gray-800">
                        <option value="ar-EG">مصري (ar-EG)</option>
                        <option value="en">English (en)</option>
                    </select>
                    <button type="submit" class="px-3 py-1.5 rounded bg-emerald-600 text-white">إضافة المثال</button>
                </form>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                <div>
                    <h4 class="font-bold mb-2">الـ Keywords المسجلة</h4>
                    <ul class="space-y-1">
                        @foreach ($keywords as $kw)
                            <li class="flex items-center justify-between border-b py-1">
                                <span>[{{ $kw->locale }}] {{ $kw->keyword }} ({{ $kw->weight }})</span>
                                <button type="button" wire:click="deleteKeyword({{ $kw->id }})" class="text-rose-600">حذف</button>
                            </li>
                        @endforeach
                    </ul>
                </div>

                <div>
                    <h4 class="font-bold mb-2">الأمثلة المسجلة</h4>
                    <ul class="space-y-1">
                        @foreach ($examples as $ex)
                            <li class="flex items-center justify-between border-b py-1">
                                <span>[{{ $ex->locale }}] {{ $ex->original_phrase }}</span>
                                <button type="button" wire:click="deleteExample({{ $ex->id }})" class="text-rose-600">حذف</button>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>

            <div class="space-y-1">
                <div class="text-xs font-bold">معاينة JSON للـ Dataset للمراجعة:</div>
                <pre dir="ltr" class="p-3 rounded-lg bg-gray-900 text-gray-100 text-[11px] overflow-x-auto max-h-64">{{ $datasetJsonPreview }}</pre>
            </div>
        </div>
    </div>
</x-filament-panels::page>
