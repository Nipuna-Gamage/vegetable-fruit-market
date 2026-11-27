<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">Farmer Payments</h1>
            <p class="text-sm text-slate-500">Record settlements paid to growers for delivered agricultural produce</p>
        </div>
        <button wire:click="openModal()" class="rounded-lg bg-emerald-600 px-4 py-2.5 font-semibold text-white shadow-sm hover:bg-emerald-500 transition">
            + Record Farmer Payment
        </button>
    </div>

    @if (session()->has('success'))
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 p-4 text-sm font-medium text-emerald-800">
            {{ session('success') }}
        </div>
    @endif

    <!-- Filters -->
    <div class="rounded-xl bg-white p-4 shadow-sm border border-slate-200 flex flex-wrap gap-4 items-center">
        <div class="flex-1 min-w-[200px]">
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search by farmer name..."
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
        </div>
        <div>
            <select wire:model.live="selectedFarmerId" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                <option value="">All Farmers</option>
                @foreach($allFarmers as $f)
                    <option value="{{ $f->id }}">{{ $f->name }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <!-- Payments Table -->
    <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 border-b text-xs font-semibold uppercase text-slate-500">
                    <tr>
                        <th class="p-3">Payment ID</th>
                        <th class="p-3">Date</th>
                        <th class="p-3">Farmer</th>
                        <th class="p-3">Method</th>
                        <th class="p-3">Reference #</th>
                        <th class="p-3">Notes</th>
                        <th class="p-3 text-right">Amount Paid</th>
                        <th class="p-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($payments as $p)
                        <tr class="hover:bg-slate-50">
                            <td class="p-3 font-semibold text-slate-900">#{{ $p->id }}</td>
                            <td class="p-3 text-slate-600">{{ $p->paid_at->format('M d, Y h:i A') }}</td>
                            <td class="p-3 font-medium text-slate-900">{{ $p->farmer->name }}</td>
                            <td class="p-3">
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-emerald-100 text-emerald-800">
                                    {{ strtoupper($p->method) }}
                                </span>
                            </td>
                            <td class="p-3 text-slate-600">{{ $p->reference ?? '-' }}</td>
                            <td class="p-3 text-slate-500 text-xs">{{ $p->notes ?? '-' }}</td>
                            <td class="p-3 text-right font-bold text-slate-900">Rs {{ number_format((float)$p->amount, 2) }}</td>
                            <td class="p-3 text-right">
                                <a href="{{ route('farmers.show', $p->farmer_id) }}" class="text-xs font-semibold text-emerald-600 hover:text-emerald-800 underline">
                                    View Ledger
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="p-6 text-center text-slate-500">No payment records found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-200">
            {{ $payments->links() }}
        </div>
    </div>

    <!-- Payment Modal -->
    @if($showPaymentModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl space-y-4">
                <div class="flex justify-between items-start border-b pb-3">
                    <h2 class="text-lg font-bold text-slate-900">Record Farmer Payment</h2>
                    <button wire:click="closeModal" class="text-slate-400 hover:text-slate-600">✕</button>
                </div>
                <form wire:submit.prevent="savePayment" class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Select Farmer *</label>
                        <select wire:model.live="farmer_id" wire:change="onFarmerChange" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none" required>
                            <option value="">-- Choose Farmer --</option>
                            @foreach($allFarmers as $f)
                                <option value="{{ $f->id }}">{{ $f->name }} (Payable: Rs {{ number_format($f->balance, 2) }})</option>
                            @endforeach
                        </select>
                        @error('farmer_id') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Amount to Pay (Rs) *</label>
                        <input type="number" step="0.01" min="1" wire:model="amount" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none" required>
                        @error('amount') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Payment Method *</label>
                            <select wire:model="method" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                                <option value="cash">Cash</option>
                                <option value="bank">Bank Transfer</option>
                                <option value="cheque">Cheque</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Reference / Cheque #</label>
                            <input type="text" wire:model="reference" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Notes</label>
                        <input type="text" wire:model="notes" placeholder="e.g. Harvest settlement for Batch #4" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                    </div>
                    <div class="flex justify-end gap-2 pt-3 border-t">
                        <button type="button" wire:click="closeModal" class="rounded-lg border px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Cancel</button>
                        <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-4 py-2 text-xs font-semibold text-white disabled:opacity-50">
                            Save Payment
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
