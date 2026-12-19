<div class="mx-auto max-w-7xl space-y-6">
    <div class="{{ $showSlipModal ? 'no-print' : '' }} space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">තොග ලබාගැනීම් ඉතිහාසය (GRN)</h1>
            <p class="text-sm text-slate-500">ගොවීන්ගෙන් ලබාගත් තොග සහ Batch වාර්තා</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('stock.consignments') }}" class="rounded-lg border border-amber-300 bg-amber-50 hover:bg-amber-100 px-4 py-2.5 font-semibold text-amber-800 shadow-sm transition">
                🧺 නොමැන්න තොග / පියවීම්
            </a>
            <a href="{{ route('stock.adjustments') }}" class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 px-4 py-2.5 font-semibold text-slate-700 shadow-sm transition">
                තොග ගැලපීම් (හානි / ආපසු)
            </a>
            <a href="{{ route('stock.receivings.create') }}" class="rounded-lg bg-emerald-600 px-4 py-2.5 font-semibold text-white shadow-sm hover:bg-emerald-500 transition">
                + නව තොග ලබාගැනීමක් (GRN)
            </a>
        </div>
    </div>

    @if (session()->has('success'))
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 p-4 text-sm font-medium text-emerald-800">
            {{ session('success') }}
        </div>
    @endif

    <div class="rounded-xl bg-white p-4 shadow-sm border border-slate-200 flex flex-wrap gap-3 items-center">
        <input type="text" wire:model.live.debounce.300ms="search" placeholder="GRN අංකය හෝ සටහන් මගින් සොයන්න..."
               class="flex-1 min-w-[220px] rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
        <select wire:model.live="purchaseType" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
            <option value="all">සියලුම GRN (All)</option>
            <option value="consignment">මුලින් නොමැන්න (Consignment)</option>
            <option value="credit">ණයට ගත් (On Credit)</option>
            <option value="partial">අර්ධ ගෙවූ (Partial)</option>
            <option value="paid">සම්පූර්ණ ගෙවූ (Paid)</option>
        </select>
    </div>

    <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 border-b text-xs font-semibold text-slate-500">
                    <tr>
                        <th class="p-3">Reference #</th>
                        <th class="p-3">ලැබුණු දිනය</th>
                        <th class="p-3">Batches</th>
                        <th class="p-3">ගනුදෙනු ක්‍රමය</th>
                        <th class="p-3">සටහන්</th>
                        <th class="p-3 text-right">මුළු ගැනුම් වටිනාකම</th>
                        <th class="p-3 text-right">ගෙවූ / ණය</th>
                        <th class="p-3 text-right">ක්‍රියා</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($receivings as $grn)
                        @php
                            $costVal = \App\Support\Decimal::gt($grn->total_cost ?? '0', '0.00', 2)
                                ? $grn->total_cost
                                : \App\Support\Decimal::sum($grn->items->map(fn ($i) => \App\Support\Decimal::mul($i->quantity_received, $i->buying_price, 2)), 2);
                            $paidVal = \App\Support\Decimal::money($grn->paid_amount ?? '0');
                            $balVal = \App\Support\Decimal::gt($grn->total_cost ?? '0', '0.00', 2)
                                ? $grn->balance_amount
                                : $costVal;
                            $pType = $grn->purchase_type ?? 'credit';
                        @endphp
                        <tr class="hover:bg-slate-50">
                            <td class="p-3 font-semibold text-slate-900 font-mono">{{ $grn->reference_no }}</td>
                            <td class="p-3 text-slate-600">{{ $grn->received_at->format('M d, Y h:i A') }}</td>
                            <td class="p-3 text-slate-700">{{ $grn->items->count() }} batches</td>
                            <td class="p-3">
                                @if($pType === 'paid')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-emerald-100 text-emerald-800">මුදල් ගෙවූ</span>
                                @elseif($pType === 'partial')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-blue-100 text-blue-800">අර්ධ ගෙවූ</span>
                                @elseif($pType === 'consignment')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-purple-100 text-purple-800">මුලින් නොමැන්න</span>
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-amber-100 text-amber-800">ණයට ගත්</span>
                                @endif
                            </td>
                            <td class="p-3 text-xs text-slate-500">{{ $grn->notes ?? '-' }}</td>
                            <td class="p-3 text-right font-bold text-slate-900">Rs {{ \App\Support\Decimal::format($costVal, 2) }}</td>
                            <td class="p-3 text-right text-xs">
                                <span class="block text-emerald-700">ගෙවූ: Rs {{ \App\Support\Decimal::format($paidVal, 2) }}</span>
                                @if(\App\Support\Decimal::gt($balVal, '0.00', 2))
                                    <span class="block font-bold text-amber-700">ණය: Rs {{ \App\Support\Decimal::format($balVal, 2) }}</span>
                                @endif
                            </td>
                            <td class="p-3 text-right">
                                <button wire:click="viewDetails({{ $grn->id }})" class="text-xs font-semibold text-emerald-600 hover:text-emerald-800 underline">
                                    Batches බලන්න
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="p-6 text-center text-slate-500">තොග ලබාගැනීම් වාර්තා නොමැත.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-200">
            {{ $receivings->links() }}
        </div>
    </div>

    <!-- GRN Batches Modal -->
    @if($showDetailsModal && $selectedGrn)
        <div class="{{ $showSlipModal ? 'no-print' : '' }} fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="w-full max-w-3xl rounded-2xl bg-white p-6 shadow-2xl space-y-4 max-h-[90vh] overflow-y-auto">
                <div class="flex justify-between items-start border-b pb-3">
                    <div>
                        <h2 class="text-xl font-bold text-slate-900">GRN: {{ $selectedGrn->reference_no }}</h2>
                        <p class="text-xs text-slate-500">ලැබුණු දිනය: {{ $selectedGrn->received_at->format('M d, Y h:i A') }} · {{ $selectedGrn->notes }}</p>
                    </div>
                    <button wire:click="closeModal" class="text-slate-400 hover:text-slate-600">✕</button>
                </div>

                <div class="border rounded-lg overflow-hidden">
                    <table class="w-full text-xs text-left">
                        <thead class="bg-slate-50 border-b text-slate-500">
                            <tr>
                                <th class="p-2">Batch ID</th>
                                <th class="p-2">ගොවියා</th>
                                <th class="p-2">භාණ්ඩය</th>
                                <th class="p-2 text-right">ලැබුණු</th>
                                <th class="p-2 text-right">විකුණු</th>
                                <th class="p-2 text-right">ඉතිරි</th>
                                <th class="p-2 text-right">ගැනුම් මිල</th>
                                <th class="p-2 text-right">විකුණුම් මිල</th>
                                <th class="p-2 text-right">ප්‍රකාශය</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            @foreach($selectedGrn->items as $item)
                                <tr>
                                    <td class="p-2 font-mono font-semibold">#{{ $item->id }}</td>
                                    <td class="p-2 font-medium">{{ $item->farmer->name }}</td>
                                    <td class="p-2">{{ $item->product->name }}</td>
                                    <td class="p-2 text-right">{{ $item->isOpenUnweighed() ? 'නොමැන්න' : ($item->quantity_received . ' ' . ($item->product->unit->symbol ?? '')) }}</td>
                                    <td class="p-2 text-right text-slate-500">{{ $item->quantity_sold }}</td>
                                    <td class="p-2 text-right font-bold text-emerald-700">{{ $item->isOpenUnweighed() ? 'විකිණෙමින් පවතී' : $item->remaining_quantity }}</td>
                                    <td class="p-2 text-right">{{ $item->isOpenUnweighed() ? 'පසුව ගණනය' : ('Rs ' . number_format((float)$item->buying_price, 2)) }}</td>
                                    <td class="p-2 text-right font-semibold">Rs {{ number_format((float)$item->selling_price, 2) }}</td>
                                    <td class="p-2 text-right">
                                        @if($item->isUnweighed() && !$item->isOpenUnweighed())
                                            <button type="button" wire:click="openSlipModal({{ $item->id }})" class="text-[11px] font-semibold text-emerald-700 hover:underline">
                                                🖨️ ප්‍රකාශය
                                            </button>
                                        @elseif($item->isOpenUnweighed())
                                            <a href="{{ route('stock.consignments') }}" class="text-[11px] font-semibold text-amber-700 hover:underline">පියවන්න</a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="flex justify-end pt-3 border-t">
                    <button wire:click="closeModal" class="rounded-lg border px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                        වසන්න
                    </button>
                </div>
            </div>
        </div>
    @endif
    </div>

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
