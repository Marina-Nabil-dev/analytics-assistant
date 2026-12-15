<div dir="rtl" class="space-y-4 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-4">
    <h2 class="text-base font-bold">استيراد ملفات الإكسيل (Excel Import)</h2>

    <form wire:submit="uploadAndInspect" class="flex flex-wrap items-center gap-3">
        <input type="file" wire:model="spreadsheet" accept=".xlsx,.csv" class="text-sm" />
        <button type="submit" class="px-4 py-2 rounded-lg bg-primary-600 text-white text-xs font-medium hover:bg-primary-500">
            رفع وفحص الأعمدة
        </button>
    </form>

    @if ($activeImportId !== null)
        <div class="rounded-lg border border-amber-200 bg-amber-50/60 dark:bg-amber-950/30 p-3 space-y-3">
            <div class="text-xs font-semibold">مطابقة الأعمدة قبل الاستيراد للملف #{{ $activeImportId }}:</div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2 text-xs">
                @foreach (['created_at' => 'التاريخ / created_at', 'status' => 'الحالة / status', 'dealer_id' => 'التاجر / dealer_id', 'amount' => 'القيمة / amount'] as $field => $label)
                    <div>
                        <label class="block mb-1 font-medium">{{ $label }}</label>
                        <select wire:model="columnMapping.{{ $field }}" class="w-full rounded border-gray-300 dark:bg-gray-800 text-xs">
                            <option value="">-- غير محدد --</option>
                            @foreach ($detectedHeaders as $hdr)
                                <option value="{{ $hdr }}">{{ $hdr }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
            </div>
            <button type="button" wire:click="confirmMappingAndQueue" class="px-4 py-2 rounded-lg bg-emerald-600 text-white text-xs font-medium hover:bg-emerald-500">
                تأكيد وتشغيل الاستيراد في الطابور
            </button>
        </div>
    @endif

    <div class="overflow-x-auto">
        <table class="w-full text-xs text-start">
            <thead>
                <tr class="border-b border-gray-200 dark:border-gray-700">
                    <th class="py-2">#</th>
                    <th class="py-2">الملف</th>
                    <th class="py-2">الإصدار</th>
                    <th class="py-2">الحالة</th>
                    <th class="py-2">عدد الصفوف</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($imports as $imp)
                    <tr class="border-b border-gray-100 dark:border-gray-800">
                        <td class="py-2">{{ $imp['id'] }}</td>
                        <td class="py-2">{{ $imp['original_filename'] }}</td>
                        <td class="py-2">v{{ $imp['version'] }}</td>
                        <td class="py-2">{{ $imp['status'] }}</td>
                        <td class="py-2">{{ $imp['row_count'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
