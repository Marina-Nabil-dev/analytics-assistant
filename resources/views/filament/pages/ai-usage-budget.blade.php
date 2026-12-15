<x-filament-panels::page>
    <div dir="rtl" class="space-y-4">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-4">
                <div class="text-xs text-gray-500">الاستهلاك اليومي للـ AI</div>
                <div class="text-2xl font-bold mt-1">${{ $dailySpend }} / ${{ $dailyBudget }}</div>
            </div>
            <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-4">
                <div class="text-xs text-gray-500">الاستهلاك الشهري للـ AI</div>
                <div class="text-2xl font-bold mt-1">${{ $monthlySpend }} / ${{ $monthlyBudget }}</div>
            </div>
        </div>

        <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-4 overflow-x-auto">
            <h3 class="text-sm font-bold mb-2">سجل استخدام الـ AI</h3>
            <table class="w-full text-xs text-start">
                <thead>
                    <tr class="border-b">
                        <th class="py-2">Provider</th>
                        <th class="py-2">Model</th>
                        <th class="py-2">Input Tokens</th>
                        <th class="py-2">Output Tokens</th>
                        <th class="py-2">Cost</th>
                        <th class="py-2">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($recentUsage as $row)
                        <tr class="border-b border-gray-100 dark:border-gray-800">
                            <td class="py-2">{{ $row->provider }}</td>
                            <td class="py-2">{{ $row->model }}</td>
                            <td class="py-2">{{ $row->input_tokens }}</td>
                            <td class="py-2">{{ $row->output_tokens }}</td>
                            <td class="py-2">${{ $row->estimated_cost }}</td>
                            <td class="py-2">{{ $row->status }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
