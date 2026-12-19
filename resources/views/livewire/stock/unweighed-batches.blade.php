<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 {{ $showSlipModal ? 'no-print' : '' }}">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">මුලින් නොමැන්න තොග හා වෙළඳ පියවීම්</h1>
            <p class="text-sm text-slate-500">වෙළෙන්දෝ ගෙනෙන තොග POS හරහා විකුණූ පසු විකුණූ ප්‍රමාණය හා හිමි මුදල ගණනය කර දැනුම් දීම</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('stock.receivings.create', ['mode' => 'unweighed']) }}"
               class="rounded-lg bg-amber-600 hover:bg-amber-500 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition">
                + නොමැන්න තොගයක් එක් කරන්න
            </a>
            <a href="{{ route('stock.receivings') }}"
               class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm transition">
                GRN ඉතිහාසය
            </a>
        </div>
    </div>

    @if (session()->has('success'))
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 p-4 text-sm font-medium text-emerald-800 {{ $showSlipModal ? 'no-print' : '' }}">
            {{ session('success') }}
        </div>
    @endif

    <!-- Tabs + Search -->
    <div class="rounded-xl bg-white p-4 shadow-sm border border-slate-200 flex flex-col sm:flex-row gap-3 items-stretch sm:items-center justify-between {{ $showSlipModal ? 'no-print' : '' }}">
        <div class="flex gap-2">
            <button type="button" wire:click="setTab('open')"
                    class="rounded-lg px-4 py-2 text-xs font-bold transition {{ $tab === 'open' ? 'bg-amber-600 text-white shadow-sm' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}">
                විකිණෙමින් පවතින ({{ $openCount }})
            </button>
            <button type="button" wire:click="setTab('settled')"
                    class="rounded-lg px-4 py-2 text-xs font-bold transition {{ $tab === 'settled' ? 'bg-emerald-600 text-white shadow-sm' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}">
                අවසන් කළ / පියවූ ({{ $settledCount }})
            </button>
        </div>
        <input type="text" wire:model.live.debounce.300ms="search"
               placeholder="වෙළෙන්දාගේ නම, භාණ්ඩය හෝ GRN අංකය සොයන්න..."
               class="flex-1 sm:max-w-sm rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
    </div>

    <!-- Batches Table -->
    <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden {{ $showSlipModal ? 'no-print' : '' }}">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 border-b text-xs font-semibold text-slate-500">
                    <tr>
                        <th class="p-3">Batch / GRN</th>
                        <th class="p-3">වෙළෙන්දා / ගොවියා</th>
                        <th class="p-3">භාණ්ඩ වර්ගය</th>
                        <th class="p-3 text-right">විකුණූ ප්‍රමාණය</th>
                        <th class="p-3 text-right">විකුණුම් එකතුව</th>
                        <th class="p-3 text-right">{{ $tab === 'settled' ? 'වෙළෙන්දාට හිමි මුදල' : 'POS ආරම්භක මිල' }}</th>
                        <th class="p-3 text-right">ක්‍රියා</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($batches as $batch)
                        @php
                            $completedItems = $batch->saleItems->filter(fn ($si) => $si->sale && $si->sale->status === 'completed');
                            $soldQty = \App\Support\Decimal::sum($completedItems->pluck('quantity'), 3);
                            $grossSales = \App\Support\Decimal::sum($completedItems->pluck('line_total'), 2);
                            $unitSym = $batch->product?->unit?->symbol ?? '';
                        @endphp
                        <tr class="hover:bg-slate-50">
                            <td class="p-3">
                                <span class="font-mono font-bold text-slate-900">#{{ $batch->id }}</span>
                                <span class="block text-xs text-slate-500 font-mono">{{ $batch->receiving?->reference_no }}</span>
                                <span class="block text-[11px] text-slate-400">{{ $batch->receiving?->received_at?->format('M d, h:i A') }}</span>
                            </td>
                            <td class="p-3">
                                <a href="{{ route('farmers.show', $batch->farmer_id) }}" class="font-semibold text-slate-900 hover:text-emerald-700 hover:underline">
                                    {{ $batch->farmer?->name }}
                                </a>
                                @if($batch->farmer?->phone)
                                    <span class="block text-xs text-slate-500">{{ $batch->farmer->phone }}</span>
                                @endif
                            </td>
                            <td class="p-3 font-medium text-slate-800">{{ $batch->product?->name }}</td>
                            <td class="p-3 text-right font-semibold text-slate-900">
                                {{ $soldQty }} {{ $unitSym }}
                                <span class="block text-[11px] text-slate-400">බිල්පත් {{ $completedItems->pluck('sale_id')->unique()->count() }}</span>
                            </td>
                            <td class="p-3 text-right font-bold text-emerald-700">Rs {{ \App\Support\Decimal::format($grossSales, 2) }}</td>
                            <td class="p-3 text-right">
                                @if($batch->settlement_status === 'settled')
                                    <span class="font-bold text-slate-900">Rs {{ \App\Support\Decimal::format($batch->settled_payable_amount, 2) }}</span>
                                    <span class="block text-[11px] text-slate-500">
                                        {{ $batch->settlement_mode === 'rate' ? '@ Rs ' . \App\Support\Decimal::format($batch->buying_price, 2) : 'කොමිස් ' . \App\Support\Decimal::format($batch->commission_rate, 2) . '%' }}
                                    </span>
                                @else
                                    <span class="text-xs font-medium text-slate-600">
                                        {{ \App\Support\Decimal::gt($batch->selling_price, '0.00', 2) ? 'Rs ' . \App\Support\Decimal::format($batch->selling_price, 2) : 'POS හිදී යොදයි' }}
                                    </span>
                                @endif
                            </td>
                            <td class="p-3 text-right">
                                @if($batch->settlement_status === 'open')
                                    <button type="button" wire:click="openSettleModal({{ $batch->id }})"
                                            class="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition">
                                        අවසන් කර ගණනය කරන්න
                                    </button>
                                @else
                                    <button type="button" wire:click="openSlipModal({{ $batch->id }})"
                                            class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-700 transition">
                                        🖨️ ප්‍රකාශය / Print
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-8 text-center text-slate-500">
                                {{ $tab === 'open' ? 'විකිණෙමින් පවතින නොමැන්න තොග කිසිවක් නොමැත.' : 'අවසන් කළ නොමැන්න තොග වාර්තා නොමැත.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-200">
            {{ $batches->links() }}
        </div>
    </div>

    <!-- Settle & Calculate Modal -->
    @if($showSettleModal && $this->settlingBatch)
        @php
            $sBatch = $this->settlingBatch;
            $stats = $this->settlingSalesStats;
            $hasSales = \App\Support\Decimal::gt($stats['sold_qty'], '0.000', 3);
            $unitSym = $sBatch->product?->unit?->symbol ?? '';
        @endphp
        <div class="no-print fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="w-full max-w-2xl rounded-2xl bg-white p-6 shadow-2xl space-y-4 max-h-[90vh] overflow-y-auto">
                <div class="flex justify-between items-start border-b pb-3">
                    <div>
                        <h2 class="text-xl font-bold text-slate-900">තොගය අවසන් කර වෙළඳ ගෙවීම ගණනය කරන්න</h2>
                        <p class="text-xs text-slate-500">
                            {{ $sBatch->farmer?->name }} · {{ $sBatch->product?->name }} · Batch #{{ $sBatch->id }} ({{ $sBatch->receiving?->reference_no }})
                        </p>
                    </div>
                    <button type="button" wire:click="closeSettleModal" class="text-slate-400 hover:text-slate-600">✕</button>
                </div>

                @error('settlement')
                    <div class="rounded-lg bg-rose-50 border border-rose-200 p-3 text-xs font-medium text-rose-700">{{ $message }}</div>
                @enderror

                <!-- Sales Summary KPIs -->
                <div class="grid gap-3 sm:grid-cols-3 bg-slate-50 rounded-xl p-4 border border-slate-200">
                    <div>
                        <span class="block text-xs text-slate-500">විකුණූ මුළු ප්‍රමාණය</span>
                        <span class="text-lg font-bold text-slate-900">{{ $stats['sold_qty'] }} {{ $unitSym }}</span>
                    </div>
                    <div>
                        <span class="block text-xs text-slate-500">මුළු විකුණුම් ආදායම</span>
                        <span class="text-lg font-bold text-slate-900">Rs {{ \App\Support\Decimal::format($stats['gross_sales'], 2) }}</span>
                    </div>
                    <div>
                        <span class="block text-xs text-slate-500">වෙළෙන්දාට හිමි මුදල</span>
                        <span class="text-lg font-bold text-emerald-700">Rs {{ \App\Support\Decimal::format($this->previewPayable, 2) }}</span>
                    </div>
                </div>

                @if($hasSales)
                    <!-- Itemized POS Sales on this Batch -->
                    <div class="border rounded-lg overflow-hidden max-h-40 overflow-y-auto">
                        <table class="w-full text-xs text-left">
                            <thead class="bg-slate-50 border-b text-slate-500">
                                <tr>
                                    <th class="p-2">බිල්පත</th>
                                    <th class="p-2">දිනය</th>
                                    <th class="p-2 text-right">ප්‍රමාණය</th>
                                    <th class="p-2 text-right">විකුණුම් මිල</th>
                                    <th class="p-2 text-right">එකතුව</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                @foreach($stats['items'] as $si)
                                    <tr>
                                        <td class="p-2 font-mono">{{ $si->sale->invoice_no }}</td>
                                        <td class="p-2 text-slate-500">{{ $si->sale->sold_at->format('M d h:i A') }}</td>
                                        <td class="p-2 text-right font-medium">{{ $si->quantity }} {{ $unitSym }}</td>
                                        <td class="p-2 text-right">Rs {{ \App\Support\Decimal::format($si->unit_price, 2) }}</td>
                                        <td class="p-2 text-right font-semibold">Rs {{ \App\Support\Decimal::format($si->line_total, 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <!-- Calculation Method Selection -->
                    <div class="space-y-3 border-t pt-3">
                        <label class="block text-xs font-bold text-slate-700">ගණනය කිරීමේ ක්‍රමය (Payout Calculation Mode)</label>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="cursor-pointer rounded-lg border p-3 text-xs {{ $settlementMode === 'commission' ? 'border-emerald-500 bg-emerald-50/50' : 'border-slate-200' }}">
                                <input type="radio" wire:model.live="settlementMode" value="commission" class="mr-1.5 text-emerald-600">
                                <span class="font-bold text-slate-800">විකුණුම් මුදලෙන් කොමිස් % අඩු කර</span>
                            </label>
                            <label class="cursor-pointer rounded-lg border p-3 text-xs {{ $settlementMode === 'rate' ? 'border-emerald-500 bg-emerald-50/50' : 'border-slate-200' }}">
                                <input type="radio" wire:model.live="settlementMode" value="rate" class="mr-1.5 text-emerald-600">
                                <span class="font-bold text-slate-800">ඒකක ගැනුම් මිල (kg මිල) අනුව</span>
                            </label>
                        </div>

                        @if($settlementMode === 'commission')
                            <div>
                                <label class="block text-xs font-medium text-slate-700 mb-1">වෙළඳපොළ කොමිස් ප්‍රතිශතය (%) *</label>
                                <input type="number" step="0.01" min="0" max="99.99" wire:model.live="commissionRate"
                                       class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                                @error('commissionRate') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                            </div>
                        @else
                            <div>
                                <label class="block text-xs font-medium text-slate-700 mb-1">ගොවියාට ගෙවන ඒකක මිල (Rs per {{ $unitSym ?: 'unit' }}) *</label>
                                <input type="number" step="0.01" min="0.01" wire:model.live="buyingRate"
                                       class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                                @error('buyingRate') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                            </div>
                        @endif
                    </div>

                    @can('manage farmer payments')
                        <div class="rounded-xl bg-emerald-50/60 border border-emerald-200 p-3.5 space-y-3">
                            <label class="flex items-center gap-2 text-xs font-bold text-emerald-900 cursor-pointer">
                                <input type="checkbox" wire:model.live="payNow" class="rounded border-slate-300 text-emerald-600">
                                දැන්ම වෙළෙන්දාට මුදල් ගෙවීමද සටහන් කරන්න (Pay Vendor Now)
                            </label>

                            @if($payNow)
                                <div class="grid gap-3 sm:grid-cols-3">
                                    <div>
                                        <label class="block text-xs font-medium text-slate-700 mb-1">ගෙවීම් ක්‍රමය</label>
                                        <select wire:model="paymentMethod" class="w-full rounded-lg border border-slate-300 bg-white p-2 text-xs">
                                            <option value="cash">මුදල් (Cash)</option>
                                            <option value="bank">බැංකු (Bank)</option>
                                            <option value="cheque">චෙක්පත් (Cheque)</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-slate-700 mb-1">දැන් ගෙවන මුදල (Rs)</label>
                                        <input type="number" step="0.01" min="0.01" wire:model="payAmount"
                                               class="w-full rounded-lg border border-slate-300 bg-white p-2 text-xs">
                                        @error('payAmount') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-slate-700 mb-1">යොමු අංකය</label>
                                        <input type="text" wire:model="paymentReference" placeholder="Reference..."
                                               class="w-full rounded-lg border border-slate-300 bg-white p-2 text-xs">
                                    </div>
                                </div>
                            @endif
                        </div>
                    @endcan
                @else
                    <div class="rounded-lg bg-amber-50 border border-amber-200 p-3 text-xs text-amber-900">
                        මෙම තොගයෙන් තවමත් කිසිදු විකුණුමක් සිදුවී නොමැත. මෙය අවසන් කළහොත් Rs 0.00 ක් ලෙස පියවී වැසෙනු ඇත.
                    </div>
                @endif

                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">සටහන් (Optional)</label>
                    <input type="text" wire:model="settlementNotes" placeholder="උදා: සම්පූර්ණ තොගය විකුණා පියවන ලදි"
                           class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                </div>

                <div class="flex justify-end gap-2 pt-3 border-t">
                    <button type="button" wire:click="closeSettleModal" class="rounded-lg border px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                        අවලංගු කරන්න
                    </button>
                    <button type="button" wire:click="settleAndNotify" wire:loading.attr="disabled"
                            class="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-5 py-2 text-xs font-semibold text-white shadow disabled:opacity-50">
                        අවසන් කර ප්‍රකාශය (Slip) සාදන්න
                    </button>
                </div>
            </div>
        </div>
    @endif

    <!-- Printable Vendor Settlement Slip Modal -->
    @if($showSlipModal && $slipBatch)
        <div class="print-modal-wrapper fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
            <div class="print-receipt-card w-full max-w-[380px] rounded-xl bg-white p-5 shadow-2xl space-y-4 max-h-[90vh] overflow-y-auto text-slate-950">
                <x-vendor-settlement-slip :batch="$slipBatch" />

                <div class="no-print flex gap-2 pt-3 border-t border-slate-200">
                    <button type="button" onclick="window.print()" class="flex-1 rounded-lg bg-slate-800 hover:bg-slate-700 py-2.5 text-xs font-semibold text-white transition">
                        🖨️ මුද්‍රණය (Print)
                    </button>
                    <button type="button" wire:click="closeSlipModal" class="flex-1 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 py-2.5 text-xs font-semibold text-slate-700 transition">
                        වසන්න
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
