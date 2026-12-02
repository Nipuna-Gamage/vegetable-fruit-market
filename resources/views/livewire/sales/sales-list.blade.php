<div class="mx-auto max-w-7xl space-y-6">
    <div class="{{ $showDetailsModal ? 'no-print' : '' }} space-y-6">
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">විකුණුම් සහ බිල්පත් ඉතිහාසය</h1>
            <p class="text-sm text-slate-500">පාරිභෝගික බිල්පත් පරීක්ෂා කිරීම සහ බිල්පත් අවලංගු (Void) කිරීම</p>
        </div>
        <a href="{{ route('pos') }}" class="rounded-lg bg-emerald-600 px-4 py-2.5 font-semibold text-white shadow-sm hover:bg-emerald-500 transition">
            + නව POS විකුණුමක්
        </a>
    </div>

    @if (session()->has('success'))
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 p-4 text-sm font-medium text-emerald-800">
            {{ session('success') }}
        </div>
    @endif

    <!-- Filters -->
    <div class="rounded-xl bg-white p-4 shadow-sm border border-slate-200 flex flex-wrap gap-4 items-center">
        <div class="flex-1 min-w-[200px]">
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="Invoice # මගින් සොයන්න..."
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
        </div>
        <div>
            <select wire:model.live="status" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                <option value="all">සියලු තත්ත්වයන්</option>
                <option value="completed">සම්පූර්ණයි</option>
                <option value="voided">අවලංගු (Voided)</option>
            </select>
        </div>
        <div>
            <select wire:model.live="paymentFilter" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                <option value="all">සියලු ගෙවීම්</option>
                <option value="credit">ණයට දුන් (Credit Due)</option>
                <option value="paid">සම්පූර්ණ ගෙවූ (Paid)</option>
            </select>
        </div>
        <div class="flex items-center gap-2 text-sm text-slate-600">
            <span>සිට:</span>
            <input type="date" wire:model.live="fromDate" class="rounded-lg border border-slate-300 px-2 py-1.5 text-sm">
            <span>දක්වා:</span>
            <input type="date" wire:model.live="toDate" class="rounded-lg border border-slate-300 px-2 py-1.5 text-sm">
        </div>
    </div>

    <!-- Table -->
    <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 border-b border-slate-200 text-xs font-semibold text-slate-500">
                    <tr>
                        <th class="p-3">Invoice #</th>
                        <th class="p-3">දිනය සහ වේලාව</th>
                        <th class="p-3">අයිතම</th>
                        <th class="p-3">මුළු මුදල</th>
                        <th class="p-3">තත්ත්වය</th>
                        <th class="p-3">කැෂියර්</th>
                        <th class="p-3 text-right">ක්‍රියා</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($sales as $sale)
                        <tr class="hover:bg-slate-50 transition">
                            <td class="p-3">
                                <span class="font-semibold text-slate-900 block">{{ $sale->invoice_no }}</span>
                                @if($sale->customer)
                                    <span class="text-xs text-slate-500">{{ $sale->customer->name }}</span>
                                @endif
                            </td>
                            <td class="p-3 text-slate-600">{{ $sale->sold_at->format('M d, Y h:i A') }}</td>
                            <td class="p-3 text-slate-600">අයිතම {{ $sale->items->count() }}</td>
                            <td class="p-3">
                                <span class="font-bold text-slate-900 block">Rs {{ \App\Support\Decimal::format($sale->total, 2) }}</span>
                                @if($sale->status === 'completed' && \App\Support\Decimal::gt($sale->balance_amount, '0.00', 2))
                                    <span class="text-xs font-bold text-rose-600">හිඟ (ණය): Rs {{ \App\Support\Decimal::format($sale->balance_amount, 2) }}</span>
                                @endif
                            </td>
                            <td class="p-3">
                                @if($sale->status === 'completed')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-emerald-100 text-emerald-800">
                                        සම්පූර්ණයි
                                    </span>
                                @elseif($sale->status === 'voided')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-rose-100 text-rose-800" title="හේතුව: {{ $sale->void_reason }}">
                                        අවලංගු (Voided)
                                    </span>
                                @endif
                            </td>
                            <td class="p-3 text-slate-600">{{ $sale->creator->name ?? 'System' }}</td>
                            <td class="p-3 text-right space-x-2">
                                <button wire:click="viewSale({{ $sale->id }})" class="text-xs font-semibold text-emerald-600 hover:text-emerald-800 underline">
                                    බිල්පත බලන්න
                                </button>
                                @if($sale->status === 'completed')
                                    @can('void sales')
                                        <button wire:click="openVoidModal({{ $sale->id }})" class="text-xs font-semibold text-rose-600 hover:text-rose-800 underline">
                                            Void
                                        </button>
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-6 text-center text-slate-500">බිල්පත් කිසිවක් හමු නොවීය.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-200">
            {{ $sales->links() }}
        </div>
    </div>
    </div>

    <!-- Invoice Details Modal -->
    @if($showDetailsModal && $selectedSale)
        <div class="print-modal-wrapper fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="print-invoice-card w-full max-w-2xl rounded-2xl bg-white p-6 shadow-2xl space-y-4 max-h-[90vh] overflow-y-auto">
                <div class="flex justify-between items-start border-b border-slate-200 pb-3">
                    <div>
                        <div class="text-xs font-semibold text-emerald-700">🥬 Market Manager · Vegetable & Fruit System</div>
                        <h2 class="text-xl font-bold text-slate-900 mt-0.5">බිල්පත: {{ $selectedSale->invoice_no }}</h2>
                        <p class="text-xs text-slate-500">දිනය: {{ $selectedSale->sold_at->format('Y-m-d h:i A') }} · කැෂියර්: {{ $selectedSale->creator->name ?? 'Cashier' }}</p>
                    </div>
                    <button wire:click="closeDetailsModal" class="no-print text-slate-400 hover:text-slate-600 text-lg">✕</button>
                </div>

                @if($selectedSale->status === 'voided')
                    <div class="rounded-lg bg-rose-50 border border-rose-200 p-3 text-xs text-rose-800">
                        <strong>අවලංගු කළ බිල්පතකි (VOIDED)</strong> - {{ $selectedSale->voided_at?->format('M d, Y h:i A') }} ({{ $selectedSale->voidedBy->name ?? 'User' }})<br>
                        <strong>හේතුව:</strong> {{ $selectedSale->void_reason }}
                    </div>
                @endif

                <div class="border rounded-lg overflow-hidden">
                    <table class="w-full text-xs text-left">
                        <thead class="bg-slate-50 border-b text-slate-500">
                            <tr>
                                <th class="p-2">භාණ්ඩය</th>
                                <th class="p-2">ගොවියා / Batch</th>
                                <th class="p-2 text-right">ප්‍රමාණය</th>
                                <th class="p-2 text-right">මිල</th>
                                <th class="p-2 text-right">එකතුව</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            @foreach($selectedSale->items as $item)
                                <tr>
                                    <td class="p-2 font-medium">{{ $item->product->name }}</td>
                                    <td class="p-2 text-slate-500">{{ $item->batch->farmer->name ?? 'Unknown' }} (Batch #{{ $item->stock_receiving_item_id }})</td>
                                    <td class="p-2 text-right">{{ $item->quantity }} {{ $item->product->unit->symbol ?? '' }}</td>
                                    <td class="p-2 text-right">Rs {{ number_format((float)$item->unit_price, 2) }}</td>
                                    <td class="p-2 text-right font-semibold">Rs {{ number_format((float)$item->line_total, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="space-y-1 text-sm text-right pr-2">
                    <div class="flex justify-between text-slate-500"><span>උප එකතුව:</span><span>Rs {{ number_format((float)$selectedSale->subtotal, 2) }}</span></div>
                    @if((float)$selectedSale->discount > 0)
                        <div class="flex justify-between text-rose-600"><span>වට්ටම:</span><span>- Rs {{ number_format((float)$selectedSale->discount, 2) }}</span></div>
                    @endif
                    <div class="flex justify-between text-base font-bold text-slate-900 border-t pt-1"><span>මුළු මුදල:</span><span>Rs {{ number_format((float)$selectedSale->total, 2) }}</span></div>
                    <div class="flex justify-between text-slate-600"><span>ගෙවූ මුදල:</span><span>Rs {{ number_format((float)$selectedSale->paid_amount, 2) }}</span></div>
                    @if((float)$selectedSale->balance_amount > 0)
                        <div class="flex justify-between text-rose-600 font-semibold"><span>හිඟ මුදල:</span><span>Rs {{ number_format((float)$selectedSale->balance_amount, 2) }}</span></div>
                    @endif
                </div>

                @if($selectedSale->payments->isNotEmpty())
                    <div class="border rounded-lg overflow-hidden">
                        <table class="w-full text-xs text-left">
                            <thead class="bg-slate-50 border-b text-slate-500">
                                <tr>
                                    <th class="p-2">ගෙවීම් වර්ගය</th>
                                    <th class="p-2">ක්‍රමය</th>
                                    <th class="p-2">දිනය</th>
                                    <th class="p-2 text-right">මුදල</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                @foreach($selectedSale->payments as $pmt)
                                    <tr class="{{ $pmt->entry_type === 'reversal' ? 'bg-rose-50 text-rose-800' : '' }}">
                                        <td class="p-2 font-medium">{{ $pmt->entry_type === 'reversal' ? 'Reversal (ආපසු ගෙවීම)' : 'Payment (ගෙවීම)' }}</td>
                                        <td class="p-2 uppercase">{{ $pmt->method }}</td>
                                        <td class="p-2">{{ $pmt->paid_at?->format('Y-m-d h:i A') }}</td>
                                        <td class="p-2 text-right font-mono font-semibold">Rs {{ \App\Support\Decimal::format($pmt->amount, 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                <div class="no-print flex justify-between pt-3 border-t">
                    <button type="button" onclick="window.print()" class="rounded-lg bg-slate-800 hover:bg-slate-700 px-4 py-2 text-xs font-semibold text-white">
                        🖨️ මුද්‍රණය (Print)
                    </button>
                    <div class="space-x-2">
                        @if($selectedSale->status === 'completed')
                            @can('void sales')
                                <button wire:click="openVoidModal({{ $selectedSale->id }})" class="rounded-lg bg-rose-600 hover:bg-rose-500 px-4 py-2 text-xs font-semibold text-white">
                                    මෙම බිල්පත Void කරන්න
                                </button>
                            @endcan
                        @endif
                        <button wire:click="closeDetailsModal" class="rounded-lg border px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                            වසන්න
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- Void Confirmation Modal -->
    @if($showVoidModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl space-y-4">
                <div class="flex justify-between items-start">
                    <h3 class="text-lg font-bold text-rose-700">බිල්පත අවලංගු (Void) කිරීම තහවුරු කරන්න</h3>
                    <button wire:click="closeVoidModal" class="text-slate-400 hover:text-slate-600">✕</button>
                </div>
                <p class="text-sm text-slate-600">
                    මෙම බිල්පත අවලංගු කිරීමෙන් අදාළ ගොවි Batch වලට තොග නැවත එකතු වේ. මෙය ආපසු හැරවිය නොහැක.
                </p>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">අවලංගු කිරීමට හේතුව *</label>
                    <textarea wire:model="voidReason" rows="3" placeholder="හේතුව සඳහන් කරන්න..."
                              class="w-full rounded-lg border border-slate-300 p-2.5 text-sm focus:border-rose-500 focus:ring-1 focus:ring-rose-500"></textarea>
                    @error('voidReason') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button wire:click="closeVoidModal" class="rounded-lg border px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                        අවලංගු කරන්න
                    </button>
                    <button wire:click="confirmVoid" wire:loading.attr="disabled" class="rounded-lg bg-rose-600 hover:bg-rose-500 px-4 py-2 text-xs font-semibold text-white disabled:opacity-50">
                        Void කර තොග නැවත එක් කරන්න
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
