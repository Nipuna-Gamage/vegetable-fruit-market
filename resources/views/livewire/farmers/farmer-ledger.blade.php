<div class="mx-auto max-w-7xl space-y-6">
    <div class="{{ $showSlipModal ? 'no-print' : '' }} space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <div class="flex items-center gap-2">
                <a href="{{ route('farmers.index') }}" class="text-slate-400 hover:text-slate-600 text-sm">← ගොවීන් වෙත ආපසු</a>
            </div>
            <h1 class="text-2xl font-bold text-slate-800 mt-1">
                {{ $farmer->name }} - සැපයුම්කරු ගිණුම සහ ලෙජරය
                <span class="ml-2 inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold align-middle {{ $farmer->supplier_type === 'trader' ? 'bg-amber-100 text-amber-800' : 'bg-sky-100 text-sky-800' }}">
                    {{ $farmer->supplier_type === 'trader' ? 'වෙළෙන්දා (Trader)' : 'ගොවියා (Farmer)' }}
                </span>
            </h1>
            <p class="text-sm text-slate-500">දුරකථන: {{ $farmer->phone ?? 'N/A' }} · NIC: {{ $farmer->nic ?? 'N/A' }} · {{ $farmer->address ?? '' }}</p>
            @if($farmer->suppliedProducts->isNotEmpty())
                <div class="flex flex-wrap gap-1.5 mt-2">
                    <span class="text-xs font-semibold text-slate-500">සපයන භාණ්ඩ:</span>
                    @foreach($farmer->suppliedProducts as $sp)
                        <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-emerald-50 text-emerald-800 border border-emerald-200">{{ $sp->name }}</span>
                    @endforeach
                </div>
            @endif
        </div>
        @can('manage farmer payments')
        <button wire:click="openPaymentModal" class="rounded-lg bg-emerald-600 px-4 py-2.5 font-semibold text-white shadow-sm hover:bg-emerald-500 transition">
            + ගොවියාට මුදල් ගෙවන්න
        </button>
        @endcan
    </div>

    @if (session()->has('success'))
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 p-4 text-sm font-medium text-emerald-800">
            {{ session('success') }}
        </div>
    @endif

    <!-- Financial Summary Cards -->
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <p class="text-xs font-medium text-slate-500">පියවූ මුළු වටිනාකම (Credit)</p>
            <p class="mt-2 text-2xl font-bold text-slate-900">Rs {{ \App\Support\Decimal::format($farmer->total_received, 2) }}</p>
        </div>
        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <p class="text-xs font-medium text-slate-500">ගෙවූ මුළු මුදල (Debit)</p>
            <p class="mt-2 text-2xl font-bold text-emerald-700">Rs {{ \App\Support\Decimal::format($farmer->total_paid, 2) }}</p>
        </div>
        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <p class="text-xs font-medium text-slate-500">ගෙවිය යුතු ශේෂය (පියවූ)</p>
            <p class="mt-2 text-2xl font-bold {{ \App\Support\Decimal::gt($farmer->balance, '0.00', 2) ? 'text-rose-600' : 'text-slate-900' }}">
                Rs {{ \App\Support\Decimal::format($farmer->balance, 2) }}
            </p>
        </div>
        <div class="rounded-xl bg-amber-50/60 p-5 shadow-sm border border-amber-200">
            <p class="text-xs font-medium text-amber-900">නොපියවූ විවෘත විකුණුම්</p>
            <p class="mt-2 text-2xl font-bold text-amber-800">Rs {{ \App\Support\Decimal::format($farmer->pending_sales_amount, 2) }}</p>
            @if(\App\Support\Decimal::gt($farmer->pending_sales_amount, '0.00', 2))
                <a href="{{ route('stock.consignments') }}" class="inline-block mt-1 text-xs font-semibold text-amber-800 hover:underline">
                    කොමිස් ගණනය කර පියවන්න →
                </a>
            @endif
        </div>
    </div>

    <!-- Ledger Entries -->
    <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
        <div class="p-4 border-b border-slate-200 bg-slate-50">
            <h2 class="text-base font-bold text-slate-800">ගිණුම් ප්‍රකාශය (Ledger)</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 border-b text-xs font-semibold text-slate-500">
                    <tr>
                        <th class="p-3">දිනය</th>
                        <th class="p-3">වර්ගය</th>
                        <th class="p-3">විස්තරය</th>
                        <th class="p-3 text-right">Debit (ගෙවීම්/ආපසු)</th>
                        <th class="p-3 text-right">Credit (භාණ්ඩ වටිනාකම)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($ledger as $entry)
                        <tr class="hover:bg-slate-50">
                            <td class="p-3 text-slate-600">{{ $entry->entry_date->format('M d, Y') }}</td>
                            <td class="p-3">
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium
                                    {{ $entry->entry_type === 'receiving' ? 'bg-blue-100 text-blue-800' : ($entry->entry_type === 'payment' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800') }}">
                                    {{ ucfirst($entry->entry_type) }}
                                </span>
                            </td>
                            <td class="p-3 text-slate-700">{{ $entry->description }}</td>
                            <td class="p-3 text-right font-medium {{ (float)$entry->debit > 0 ? 'text-emerald-700' : 'text-slate-400' }}">
                                {{ (float)$entry->debit > 0 ? 'Rs ' . number_format((float)$entry->debit, 2) : '-' }}
                            </td>
                            <td class="p-3 text-right font-medium {{ (float)$entry->credit > 0 ? 'text-slate-900' : 'text-slate-400' }}">
                                {{ (float)$entry->credit > 0 ? 'Rs ' . number_format((float)$entry->credit, 2) : '-' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="p-6 text-center text-slate-500">මෙම ගොවියා සඳහා ගිණුම් ගනුදෙනු කිසිවක් නොමැත.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Unweighed Goods Sales History Table -->
    <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
        <div class="p-4 border-b border-slate-200 bg-slate-50">
            <h2 class="text-base font-bold text-slate-800">මෑත කාලීන විකුණුම් සහ පියවීම් (Supplier Sales History)</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 border-b text-xs font-semibold text-slate-500">
                    <tr>
                        <th class="p-3">දිනය / බිල්පත</th>
                        <th class="p-3">භාණ්ඩය</th>
                        <th class="p-3 text-right">ප්‍රමාණය</th>
                        <th class="p-3 text-right">විකුණුම් මිල</th>
                        <th class="p-3 text-right">එකතුව</th>
                        <th class="p-3 text-right">කොමිස් / ගෙවීම</th>
                        <th class="p-3 text-right">තත්ත්වය</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($saleItems as $si)
                        <tr class="hover:bg-slate-50">
                            <td class="p-3">
                                <span class="font-mono font-semibold text-slate-900 block">{{ $si->sale?->invoice_no ?? '-' }}</span>
                                <span class="text-[11px] text-slate-400">{{ $si->sale?->sold_at?->format('M d, h:i A') }}</span>
                            </td>
                            <td class="p-3 font-medium text-slate-800">{{ $si->product?->name }}</td>
                            <td class="p-3 text-right font-semibold">{{ $si->quantity }} {{ $si->product?->unit?->symbol ?? '' }}</td>
                            <td class="p-3 text-right">Rs {{ \App\Support\Decimal::format($si->unit_price, 2) }}</td>
                            <td class="p-3 text-right font-semibold">Rs {{ \App\Support\Decimal::format($si->line_total, 2) }}</td>
                            <td class="p-3 text-right">
                                @if($si->settlement_status === 'settled')
                                    <span class="font-bold text-emerald-700 block">Rs {{ \App\Support\Decimal::format($si->payable_amount, 2) }}</span>
                                    <span class="text-[11px] text-slate-500">කොමිස් {{ \App\Support\Decimal::format($si->commission_rate, 2) }}%</span>
                                @else
                                    <span class="text-xs text-slate-400">-</span>
                                @endif
                            </td>
                            <td class="p-3 text-right">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $si->settlement_status === 'settled' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                                    {{ $si->settlement_status === 'settled' ? 'පියවූ' : 'විවෘත' }}
                                </span>
                                @if($si->settlement_status === 'settled' && $si->settled_at)
                                    <button type="button" wire:click="openSlipModal({{ $si->product_id }}, '{{ $si->settled_at->toIso8601String() }}')" class="ml-1.5 text-[11px] font-semibold text-emerald-700 hover:text-emerald-900 underline">
                                        🖨️ ප්‍රකාශය
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-6 text-center text-slate-500">තවමත් විකුණුම් වාර්තා නොමැත.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Quick Payment Modal -->
    @if($showPaymentModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl space-y-4">
                <div class="flex justify-between items-start border-b pb-3">
                    <h2 class="text-lg font-bold text-slate-900">{{ $farmer->name }} හට ගෙවීම සටහන් කරන්න</h2>
                    <button wire:click="closePaymentModal" class="text-slate-400 hover:text-slate-600">✕</button>
                </div>
                <form wire:submit.prevent="submitPayment" class="space-y-3">
                    <div class="rounded-lg bg-slate-50 p-3 text-xs flex justify-between">
                        <span class="text-slate-600">වත්මන් ශේෂය:</span>
                        <span class="font-bold text-rose-700">Rs {{ \App\Support\Decimal::format($farmer->balance, 2) }}</span>
                    </div>
                    @if($todayCashClosed && $paymentMethod === 'cash')
                        <div class="rounded-lg bg-amber-50 border border-amber-200 p-2.5 text-xs text-amber-800 leading-relaxed">
                            අද දින ({{ now()->toDateString() }}) දෛනික මුදල් පියවීම (Daily Cash Closing) දැනටමත් අවසන් කර ඇති බැවින් <strong>Cash</strong> මගින් ගෙවිය නොහැක. අදම ගෙවීමට <strong>බැංකු (Bank)</strong> හෝ <strong>චෙක්පත් (Cheque)</strong> තෝරන්න.
                        </div>
                    @endif
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">ගෙවන මුදල (Rs) *</label>
                        <input type="number" step="0.01" min="0.01" wire:model="paymentAmount" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none" required>
                        @error('paymentAmount') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    @can('allow farmer advance')
                    <div class="flex items-center gap-2 pt-1">
                        <label class="flex items-center text-xs text-amber-800 font-medium cursor-pointer">
                            <input type="checkbox" wire:model="isAdvance" class="rounded border-slate-300 text-amber-600 mr-2">
                            අත්තිකාරම් ගෙවීමක් ලෙස අනුමත කරන්න (Advance Payment)
                        </label>
                    </div>
                    @endcan
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">ගෙවීමේ ක්‍රමය *</label>
                            <select wire:model.live="paymentMethod" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                                <option value="cash">මුදල් (Cash)</option>
                                <option value="bank">බැංකු (Bank)</option>
                                <option value="cheque">චෙක්පත් (Cheque)</option>
                            </select>
                            @error('paymentMethod') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Reference / චෙක්පත් #</label>
                            <input type="text" wire:model="paymentReference" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">සටහන් / විස්තර</label>
                        <input type="text" wire:model="paymentNotes" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                    </div>
                    <div class="flex justify-end gap-2 pt-3 border-t">
                        <button type="button" wire:click="closePaymentModal" class="rounded-lg border px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">අවලංගු කරන්න</button>
                        <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-4 py-2 text-xs font-semibold text-white disabled:opacity-50">
                            තහවුරු කර ගෙවීම සුරකින්න
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
    </div>

    <!-- Printable Vendor Settlement Slip Modal -->
    @if($showSlipModal && $this->slipSummary)
        <div class="print-modal-wrapper fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
            <div class="print-receipt-card w-full max-w-[380px] rounded-xl bg-white p-5 shadow-2xl space-y-4 max-h-[90vh] overflow-y-auto text-slate-950">
                <x-vendor-settlement-slip :summary="$this->slipSummary" />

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
