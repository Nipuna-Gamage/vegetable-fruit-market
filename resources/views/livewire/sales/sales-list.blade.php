<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">Sales Invoices & History</h1>
            <p class="text-sm text-slate-500">View customer receipts, transaction records, and process invoice void/reversals</p>
        </div>
        <a href="{{ route('pos') }}" class="rounded-lg bg-emerald-600 px-4 py-2.5 font-semibold text-white shadow-sm hover:bg-emerald-500 transition">
            + New POS Sale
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
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search Invoice #..."
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
        </div>
        <div>
            <select wire:model.live="status" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                <option value="all">All Statuses</option>
                <option value="completed">Completed</option>
                <option value="voided">Voided</option>
            </select>
        </div>
        <div class="flex items-center gap-2 text-sm text-slate-600">
            <span>From:</span>
            <input type="date" wire:model.live="fromDate" class="rounded-lg border border-slate-300 px-2 py-1.5 text-sm">
            <span>To:</span>
            <input type="date" wire:model.live="toDate" class="rounded-lg border border-slate-300 px-2 py-1.5 text-sm">
        </div>
    </div>

    <!-- Table -->
    <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 border-b border-slate-200 text-xs font-semibold uppercase text-slate-500">
                    <tr>
                        <th class="p-3">Invoice #</th>
                        <th class="p-3">Date & Time</th>
                        <th class="p-3">Items</th>
                        <th class="p-3">Total Amount</th>
                        <th class="p-3">Paid / Status</th>
                        <th class="p-3">Cashier</th>
                        <th class="p-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($sales as $sale)
                        <tr class="hover:bg-slate-50 transition">
                            <td class="p-3 font-semibold text-slate-900">{{ $sale->invoice_no }}</td>
                            <td class="p-3 text-slate-600">{{ $sale->sold_at->format('M d, Y h:i A') }}</td>
                            <td class="p-3 text-slate-600">{{ $sale->items->count() }} items</td>
                            <td class="p-3 font-bold text-slate-900">Rs {{ number_format((float)$sale->total, 2) }}</td>
                            <td class="p-3">
                                @if($sale->status === 'completed')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-emerald-100 text-emerald-800">
                                        Completed
                                    </span>
                                @elseif($sale->status === 'voided')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-rose-100 text-rose-800" title="Reason: {{ $sale->void_reason }}">
                                        Voided
                                    </span>
                                @endif
                            </td>
                            <td class="p-3 text-slate-600">{{ $sale->creator->name ?? 'System' }}</td>
                            <td class="p-3 text-right space-x-2">
                                <button wire:click="viewSale({{ $sale->id }})" class="text-xs font-semibold text-emerald-600 hover:text-emerald-800 underline">
                                    View Receipt
                                </button>
                                @if($sale->status === 'completed')
                                    @hasanyrole('admin|manager')
                                        <button wire:click="openVoidModal({{ $sale->id }})" class="text-xs font-semibold text-rose-600 hover:text-rose-800 underline">
                                            Void
                                        </button>
                                    @endhasanyrole
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-6 text-center text-slate-500">No sales invoices found matching criteria.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-200">
            {{ $sales->links() }}
        </div>
    </div>

    <!-- Invoice Details Modal -->
    @if($showDetailsModal && $selectedSale)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="w-full max-w-2xl rounded-2xl bg-white p-6 shadow-2xl space-y-4 max-h-[90vh] overflow-y-auto">
                <div class="flex justify-between items-start border-b border-slate-200 pb-3">
                    <div>
                        <h2 class="text-xl font-bold text-slate-900">Invoice: {{ $selectedSale->invoice_no }}</h2>
                        <p class="text-xs text-slate-500">Sold: {{ $selectedSale->sold_at->format('M d, Y h:i A') }} by {{ $selectedSale->creator->name ?? 'Cashier' }}</p>
                    </div>
                    <button wire:click="closeDetailsModal" class="text-slate-400 hover:text-slate-600 text-lg">✕</button>
                </div>

                @if($selectedSale->status === 'voided')
                    <div class="rounded-lg bg-rose-50 border border-rose-200 p-3 text-xs text-rose-800">
                        <strong>VOIDED INVOICE</strong> on {{ $selectedSale->voided_at?->format('M d, Y h:i A') }} by {{ $selectedSale->voidedBy->name ?? 'User' }}.<br>
                        <strong>Reason:</strong> {{ $selectedSale->void_reason }}
                    </div>
                @endif

                <div class="border rounded-lg overflow-hidden">
                    <table class="w-full text-xs text-left">
                        <thead class="bg-slate-50 border-b text-slate-500">
                            <tr>
                                <th class="p-2">Item</th>
                                <th class="p-2">Farmer / Batch</th>
                                <th class="p-2 text-right">Qty</th>
                                <th class="p-2 text-right">Price</th>
                                <th class="p-2 text-right">Total</th>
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
                    <div class="flex justify-between text-slate-500"><span>Subtotal:</span><span>Rs {{ number_format((float)$selectedSale->subtotal, 2) }}</span></div>
                    @if((float)$selectedSale->discount > 0)
                        <div class="flex justify-between text-rose-600"><span>Discount:</span><span>- Rs {{ number_format((float)$selectedSale->discount, 2) }}</span></div>
                    @endif
                    <div class="flex justify-between text-base font-bold text-slate-900 border-t pt-1"><span>Total:</span><span>Rs {{ number_format((float)$selectedSale->total, 2) }}</span></div>
                    <div class="flex justify-between text-slate-600"><span>Paid:</span><span>Rs {{ number_format((float)$selectedSale->paid_amount, 2) }}</span></div>
                    @if((float)$selectedSale->balance_amount > 0)
                        <div class="flex justify-between text-rose-600 font-semibold"><span>Balance Due:</span><span>Rs {{ number_format((float)$selectedSale->balance_amount, 2) }}</span></div>
                    @endif
                </div>

                <div class="flex justify-between pt-3 border-t">
                    <button onclick="window.print()" class="rounded-lg bg-slate-100 hover:bg-slate-200 px-4 py-2 text-xs font-semibold text-slate-700">
                        Print Receipt
                    </button>
                    <div class="space-x-2">
                        @if($selectedSale->status === 'completed')
                            @hasanyrole('admin|manager')
                                <button wire:click="openVoidModal({{ $selectedSale->id }})" class="rounded-lg bg-rose-600 hover:bg-rose-500 px-4 py-2 text-xs font-semibold text-white">
                                    Void This Sale
                                </button>
                            @endhasanyrole
                        @endif
                        <button wire:click="closeDetailsModal" class="rounded-lg border px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                            Close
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
                    <h3 class="text-lg font-bold text-rose-700">Confirm Void / Reversal</h3>
                    <button wire:click="closeVoidModal" class="text-slate-400 hover:text-slate-600">✕</button>
                </div>
                <p class="text-sm text-slate-600">
                    Voiding will restore stock to the original farmer batches and mark this invoice as voided. This action cannot be undone.
                </p>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Reason for Void *</label>
                    <textarea wire:model="voidReason" rows="3" placeholder="Enter detailed reason (e.g., customer returned items, incorrect invoice line)..."
                              class="w-full rounded-lg border border-slate-300 p-2.5 text-sm focus:border-rose-500 focus:ring-1 focus:ring-rose-500"></textarea>
                    @error('voidReason') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button wire:click="closeVoidModal" class="rounded-lg border px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                        Cancel
                    </button>
                    <button wire:click="confirmVoid" wire:loading.attr="disabled" class="rounded-lg bg-rose-600 hover:bg-rose-500 px-4 py-2 text-xs font-semibold text-white disabled:opacity-50">
                        Confirm Void & Restore Stock
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
