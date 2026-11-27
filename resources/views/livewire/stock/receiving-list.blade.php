<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">Stock Receiving (GRN) History</h1>
            <p class="text-sm text-slate-500">History of goods received from farmers and resulting inventory batches</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('stock.adjustments') }}" class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 px-4 py-2.5 font-semibold text-slate-700 shadow-sm transition">
                Stock Adjustments (Damage / Returns)
            </a>
            <a href="{{ route('stock.receivings.create') }}" class="rounded-lg bg-emerald-600 px-4 py-2.5 font-semibold text-white shadow-sm hover:bg-emerald-500 transition">
                + New Goods Receiving Note
            </a>
        </div>
    </div>

    @if (session()->has('success'))
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 p-4 text-sm font-medium text-emerald-800">
            {{ session('success') }}
        </div>
    @endif

    <div class="rounded-xl bg-white p-4 shadow-sm border border-slate-200">
        <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search by GRN reference or notes..."
               class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
    </div>

    <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 border-b text-xs font-semibold uppercase text-slate-500">
                    <tr>
                        <th class="p-3">Reference #</th>
                        <th class="p-3">Arrival Date</th>
                        <th class="p-3">Batches</th>
                        <th class="p-3">Notes</th>
                        <th class="p-3 text-right">Total Cost Value</th>
                        <th class="p-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($receivings as $grn)
                        @php
                            $costVal = $grn->items->sum(fn($i) => (float)$i->quantity_received * (float)$i->buying_price);
                        @endphp
                        <tr class="hover:bg-slate-50">
                            <td class="p-3 font-semibold text-slate-900 font-mono">{{ $grn->reference_no }}</td>
                            <td class="p-3 text-slate-600">{{ $grn->received_at->format('M d, Y h:i A') }}</td>
                            <td class="p-3 text-slate-700">{{ $grn->items->count() }} batches</td>
                            <td class="p-3 text-xs text-slate-500">{{ $grn->notes ?? '-' }}</td>
                            <td class="p-3 text-right font-bold text-slate-900">Rs {{ number_format($costVal, 2) }}</td>
                            <td class="p-3 text-right">
                                <button wire:click="viewDetails({{ $grn->id }})" class="text-xs font-semibold text-emerald-600 hover:text-emerald-800 underline">
                                    View Batches
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-6 text-center text-slate-500">No goods receiving notes recorded yet.</td>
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
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="w-full max-w-3xl rounded-2xl bg-white p-6 shadow-2xl space-y-4 max-h-[90vh] overflow-y-auto">
                <div class="flex justify-between items-start border-b pb-3">
                    <div>
                        <h2 class="text-xl font-bold text-slate-900">GRN: {{ $selectedGrn->reference_no }}</h2>
                        <p class="text-xs text-slate-500">Received {{ $selectedGrn->received_at->format('M d, Y h:i A') }} · {{ $selectedGrn->notes }}</p>
                    </div>
                    <button wire:click="closeModal" class="text-slate-400 hover:text-slate-600">✕</button>
                </div>

                <div class="border rounded-lg overflow-hidden">
                    <table class="w-full text-xs text-left">
                        <thead class="bg-slate-50 border-b text-slate-500">
                            <tr>
                                <th class="p-2">Batch ID</th>
                                <th class="p-2">Farmer</th>
                                <th class="p-2">Product</th>
                                <th class="p-2 text-right">Qty Received</th>
                                <th class="p-2 text-right">Qty Sold</th>
                                <th class="p-2 text-right">Available</th>
                                <th class="p-2 text-right">Buying Cost</th>
                                <th class="p-2 text-right">Selling Price</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            @foreach($selectedGrn->items as $item)
                                <tr>
                                    <td class="p-2 font-mono font-semibold">#{{ $item->id }}</td>
                                    <td class="p-2 font-medium">{{ $item->farmer->name }}</td>
                                    <td class="p-2">{{ $item->product->name }}</td>
                                    <td class="p-2 text-right">{{ $item->quantity_received }} {{ $item->product->unit->symbol }}</td>
                                    <td class="p-2 text-right text-slate-500">{{ $item->quantity_sold }}</td>
                                    <td class="p-2 text-right font-bold text-emerald-700">{{ $item->remaining_quantity }}</td>
                                    <td class="p-2 text-right">Rs {{ number_format((float)$item->buying_price, 2) }}</td>
                                    <td class="p-2 text-right font-semibold">Rs {{ number_format((float)$item->selling_price, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="flex justify-end pt-3 border-t">
                    <button wire:click="closeModal" class="rounded-lg border px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                        Close
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
