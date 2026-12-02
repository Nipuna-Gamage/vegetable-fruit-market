<div class="mx-auto max-w-7xl space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-slate-800">දෛනික මුදල් පියවීම (Daily Cash Closing)</h1>
        <p class="text-sm text-slate-500">පද්ධතියේ අපේක්ෂිත මුදල් ශේෂය සහ ගණන් කළ මුදල සැසඳීම හා දිනය අවසන් කිරීම</p>
    </div>

    @if (session()->has('success'))
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 p-4 text-sm font-medium text-emerald-800">
            {{ session('success') }}
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <!-- Close Day Form -->
        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200 space-y-4">
            <h2 class="text-base font-bold text-slate-900 border-b pb-2">දිනය පියවීම</h2>
            <form wire:submit.prevent="closeDay" class="space-y-3">
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">දිනය *</label>
                    <input type="date" wire:model.live="closingDate" class="w-full rounded-lg border border-slate-300 p-2 text-sm" required>
                </div>

                <div class="rounded-lg bg-slate-50 p-3 space-y-1.5 text-xs">
                    <div class="flex justify-between"><span class="text-slate-600">ආරම්භක ශේෂය (Opening):</span><span class="font-mono font-semibold">Rs {{ \App\Support\Decimal::format($summary['opening_cash'], 2) }}</span></div>
                    <div class="flex justify-between text-emerald-700"><span>දවසේ ලැබීම් (Cash In):</span><span class="font-mono font-semibold">+ Rs {{ \App\Support\Decimal::format($summary['cash_in'], 2) }}</span></div>
                    <div class="flex justify-between text-rose-600"><span>දවසේ ගෙවීම් (Cash Out):</span><span class="font-mono font-semibold">- Rs {{ \App\Support\Decimal::format($summary['cash_out'], 2) }}</span></div>
                    <div class="flex justify-between border-t pt-1.5 text-sm font-bold text-slate-900">
                        <span>අපේක්ෂිත මුදල (Expected):</span>
                        <span class="font-mono">Rs {{ \App\Support\Decimal::format($summary['expected_cash'], 2) }}</span>
                    </div>
                </div>

                @if($alreadyClosed)
                    <div class="rounded-lg bg-amber-50 border border-amber-200 p-3 text-xs text-amber-800 font-medium">
                        මෙම දිනය ({{ $closingDate }}) දැනටමත් පියවා අවසන් කර ඇත.
                    </div>
                @else
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">ගණන් කළ මුදල (Counted Cash Rs) *</label>
                        <input type="number" step="0.01" min="0" wire:model.live="countedCash" class="w-full rounded-lg border border-slate-300 p-2 text-sm font-mono" required>
                        @error('countedCash') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    @php
                        $liveVariance = is_numeric($countedCash)
                            ? \App\Support\Decimal::sub($countedCash, $summary['expected_cash'], 2)
                            : '0.00';
                    @endphp
                    <div class="flex justify-between text-xs px-2 py-1.5 rounded {{ \App\Support\Decimal::eq($liveVariance, '0.00', 2) ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-800' }} font-bold">
                        <span>වෙනස (Variance):</span>
                        <span class="font-mono">Rs {{ \App\Support\Decimal::format($liveVariance, 2) }}</span>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">සටහන්</label>
                        <textarea wire:model="notes" rows="2" class="w-full rounded-lg border border-slate-300 p-2 text-sm"></textarea>
                    </div>
                    <button type="submit" wire:loading.attr="disabled" class="w-full rounded-lg bg-emerald-600 hover:bg-emerald-500 py-2.5 text-xs font-bold text-white shadow-sm">
                        දෛනික මුදල් පියවා අවසන් කරන්න
                    </button>
                @endif
            </form>
        </div>

        <!-- History Table -->
        <div class="lg:col-span-2 rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden h-fit">
            <div class="p-4 border-b bg-slate-50">
                <h2 class="text-base font-bold text-slate-800">පෙර දෛනික පියවීම් ඉතිහාසය</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 border-b font-semibold text-slate-500">
                        <tr>
                            <th class="p-3">දිනය</th>
                            <th class="p-3 text-right">Opening</th>
                            <th class="p-3 text-right">Expected</th>
                            <th class="p-3 text-right">Counted</th>
                            <th class="p-3 text-right">වෙනස</th>
                            <th class="p-3">පියවූයේ</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($closings as $c)
                            <tr class="hover:bg-slate-50">
                                <td class="p-3 font-semibold text-slate-900">{{ $c->closing_date->format('Y-m-d') }}</td>
                                <td class="p-3 text-right font-mono">Rs {{ \App\Support\Decimal::format($c->opening_cash, 2) }}</td>
                                <td class="p-3 text-right font-mono">Rs {{ \App\Support\Decimal::format($c->expected_cash, 2) }}</td>
                                <td class="p-3 text-right font-mono font-bold text-slate-900">Rs {{ \App\Support\Decimal::format($c->counted_cash, 2) }}</td>
                                <td class="p-3 text-right font-mono font-bold {{ \App\Support\Decimal::eq($c->variance, '0.00', 2) ? 'text-emerald-700' : 'text-rose-600' }}">
                                    Rs {{ \App\Support\Decimal::format($c->variance, 2) }}
                                </td>
                                <td class="p-3 text-slate-600">{{ $c->closedBy->name ?? 'User' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="p-6 text-center text-slate-500">තවමත් දෛනික මුදල් පියවීම් සිදු කර නොමැත.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4 border-t">{{ $closings->links() }}</div>
        </div>
    </div>
</div>
