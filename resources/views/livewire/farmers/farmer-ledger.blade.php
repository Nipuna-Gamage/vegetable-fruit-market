<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <div class="flex items-center gap-2">
                <a href="{{ route('farmers.index') }}" class="text-slate-400 hover:text-slate-600 text-sm">← Back to Farmers</a>
            </div>
            <h1 class="text-2xl font-bold text-slate-800 mt-1">{{ $farmer->name }} - Farmer Account & Ledger</h1>
            <p class="text-sm text-slate-500">Phone: {{ $farmer->phone ?? 'N/A' }} · NIC: {{ $farmer->nic ?? 'N/A' }} · {{ $farmer->address ?? '' }}</p>
        </div>
        <button wire:click="openPaymentModal" class="rounded-lg bg-emerald-600 px-4 py-2.5 font-semibold text-white shadow-sm hover:bg-emerald-500 transition">
            + Make Payment to Farmer
        </button>
    </div>

    @if (session()->has('success'))
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 p-4 text-sm font-medium text-emerald-800">
            {{ session('success') }}
        </div>
    @endif

    <!-- Financial Summary Cards -->
    <div class="grid gap-4 sm:grid-cols-3">
        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <p class="text-xs font-medium uppercase tracking-wider text-slate-500">Total Goods Value (Credit)</p>
            <p class="mt-2 text-2xl font-bold text-slate-900">Rs {{ number_format($farmer->total_received, 2) }}</p>
        </div>
        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <p class="text-xs font-medium uppercase tracking-wider text-slate-500">Total Payments Made (Debit)</p>
            <p class="mt-2 text-2xl font-bold text-emerald-700">Rs {{ number_format($farmer->total_paid, 2) }}</p>
        </div>
        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <p class="text-xs font-medium uppercase tracking-wider text-slate-500">Outstanding Balance Payable</p>
            <p class="mt-2 text-2xl font-bold {{ $farmer->balance > 0 ? 'text-rose-600' : 'text-slate-900' }}">
                Rs {{ number_format($farmer->balance, 2) }}
            </p>
        </div>
    </div>

    <!-- Ledger Entries -->
    <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
        <div class="p-4 border-b border-slate-200 bg-slate-50">
            <h2 class="text-base font-bold text-slate-800">Account Statement & Transactions Ledger</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 border-b text-xs font-semibold uppercase text-slate-500">
                    <tr>
                        <th class="p-3">Date</th>
                        <th class="p-3">Type</th>
                        <th class="p-3">Description</th>
                        <th class="p-3 text-right">Debit (Payment/Return)</th>
                        <th class="p-3 text-right">Credit (Goods Value)</th>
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
                            <td colspan="5" class="p-6 text-center text-slate-500">No account ledger transactions found for this farmer.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Batches Supplied Table -->
    <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
        <div class="p-4 border-b border-slate-200 bg-slate-50">
            <h2 class="text-base font-bold text-slate-800">Recent Stock Batches Supplied</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 border-b text-xs font-semibold uppercase text-slate-500">
                    <tr>
                        <th class="p-3">Batch ID</th>
                        <th class="p-3">Product</th>
                        <th class="p-3 text-right">Received</th>
                        <th class="p-3 text-right">Sold</th>
                        <th class="p-3 text-right">Damaged/Returned</th>
                        <th class="p-3 text-right">Remaining Stock</th>
                        <th class="p-3 text-right">Buying Cost</th>
                        <th class="p-3 text-right">Selling Price</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($batches as $b)
                        <tr class="hover:bg-slate-50">
                            <td class="p-3 font-semibold text-slate-900">#{{ $b->id }}</td>
                            <td class="p-3 font-medium text-slate-800">{{ $b->product->name }}</td>
                            <td class="p-3 text-right">{{ $b->quantity_received }} {{ $b->product->unit->symbol ?? '' }}</td>
                            <td class="p-3 text-right">{{ $b->quantity_sold }} {{ $b->product->unit->symbol ?? '' }}</td>
                            <td class="p-3 text-right text-rose-600">{{ (float)$b->quantity_damaged + (float)$b->quantity_returned }}</td>
                            <td class="p-3 text-right font-bold text-emerald-700">{{ $b->remaining_quantity }} {{ $b->product->unit->symbol ?? '' }}</td>
                            <td class="p-3 text-right">Rs {{ number_format((float)$b->buying_price, 2) }}</td>
                            <td class="p-3 text-right font-semibold">Rs {{ number_format((float)$b->selling_price, 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="p-6 text-center text-slate-500">No stock batches supplied yet.</td>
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
                    <h2 class="text-lg font-bold text-slate-900">Record Payment to {{ $farmer->name }}</h2>
                    <button wire:click="closePaymentModal" class="text-slate-400 hover:text-slate-600">✕</button>
                </div>
                <form wire:submit.prevent="submitPayment" class="space-y-3">
                    <div class="rounded-lg bg-slate-50 p-3 text-xs flex justify-between">
                        <span class="text-slate-600">Current Outstanding:</span>
                        <span class="font-bold text-rose-700">Rs {{ number_format($farmer->balance, 2) }}</span>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Payment Amount (Rs) *</label>
                        <input type="number" step="0.01" min="1" wire:model="paymentAmount" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none" required>
                        @error('paymentAmount') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Method *</label>
                            <select wire:model="paymentMethod" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                                <option value="cash">Cash</option>
                                <option value="bank">Bank Transfer</option>
                                <option value="cheque">Cheque</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Reference / Cheque #</label>
                            <input type="text" wire:model="paymentReference" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Notes / Description</label>
                        <input type="text" wire:model="paymentNotes" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                    </div>
                    <div class="flex justify-end gap-2 pt-3 border-t">
                        <button type="button" wire:click="closePaymentModal" class="rounded-lg border px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Cancel</button>
                        <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-4 py-2 text-xs font-semibold text-white disabled:opacity-50">
                            Confirm & Record Payment
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
