<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">Stock Adjustments & Waste Log</h1>
            <p class="text-sm text-slate-500">Record spoiled/damaged items and agricultural returns to farmers</p>
        </div>
        <button wire:click="openModal" class="rounded-lg bg-rose-600 px-4 py-2.5 font-semibold text-white shadow-sm hover:bg-rose-500 transition">
            + Record Damage or Return
        </button>
    </div>

    @if (session()->has('success'))
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 p-4 text-sm font-medium text-emerald-800">
            {{ session('success') }}
        </div>
    @endif

    <!-- Table of adjustments -->
    <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 border-b text-xs font-semibold uppercase text-slate-500">
                    <tr>
                        <th class="p-3">Date</th>
                        <th class="p-3">Batch #</th>
                        <th class="p-3">Product</th>
                        <th class="p-3">Farmer</th>
                        <th class="p-3">Type</th>
                        <th class="p-3 text-right">Quantity</th>
                        <th class="p-3">Reason</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($adjustments as $adj)
                        <tr class="hover:bg-slate-50">
                            <td class="p-3 text-slate-600">{{ $adj->adjusted_at->format('M d, Y h:i A') }}</td>
                            <td class="p-3 font-mono font-semibold">#{{ $adj->stock_receiving_item_id }}</td>
                            <td class="p-3 font-medium text-slate-900">{{ $adj->batch->product->name }}</td>
                            <td class="p-3 text-slate-600">{{ $adj->batch->farmer->name }}</td>
                            <td class="p-3">
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium {{ $adj->type === 'damaged' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800' }}">
                                    {{ ucfirst($adj->type) }}
                                </span>
                            </td>
                            <td class="p-3 text-right font-bold text-rose-700">
                                {{ $adj->quantity }} {{ $adj->batch->product->unit->symbol ?? '' }}
                            </td>
                            <td class="p-3 text-xs text-slate-600">{{ $adj->reason }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-6 text-center text-slate-500">No stock adjustments recorded yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-200">
            {{ $adjustments->links() }}
        </div>
    </div>

    <!-- Adjustment Modal -->
    @if($showModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="w-full max-w-lg rounded-2xl bg-white p-6 shadow-2xl space-y-4 max-h-[90vh] overflow-y-auto">
                <div class="flex justify-between items-start border-b pb-3">
                    <h2 class="text-lg font-bold text-slate-900">Record Stock Adjustment</h2>
                    <button wire:click="closeModal" class="text-slate-400 hover:text-slate-600">✕</button>
                </div>
                <form wire:submit.prevent="saveAdjustment" class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Search & Select Batch *</label>
                        <input type="text" wire:model.live.debounce.200ms="batchSearch" placeholder="Type product or farmer name..."
                               class="w-full rounded-lg border border-slate-300 p-2 text-xs focus:border-emerald-500 focus:outline-none mb-2">
                        <div class="max-h-40 overflow-y-auto border rounded-lg divide-y text-xs">
                            @foreach($availableBatches as $b)
                                <div wire:click="selectBatch({{ $b->id }})"
                                     class="p-2 cursor-pointer hover:bg-emerald-50 flex justify-between items-center {{ $batch_id === $b->id ? 'bg-emerald-100 font-semibold text-emerald-900' : '' }}">
                                    <span>Batch #{{ $b->id }} - {{ $b->product->name }} ({{ $b->farmer->name }})</span>
                                    <span class="text-slate-500">Stock: {{ $b->remaining_quantity }} {{ $b->product->unit->symbol }}</span>
                                </div>
                            @endforeach
                        </div>
                        @error('batch_id') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>

                    @if($selectedBatch)
                        <div class="rounded-lg bg-slate-50 p-3 text-xs space-y-1">
                            <p><strong>Selected:</strong> Batch #{{ $selectedBatch->id }} · {{ $selectedBatch->product->name }}</p>
                            <p><strong>Farmer:</strong> {{ $selectedBatch->farmer->name }}</p>
                            <p><strong>Current Stock Available:</strong> {{ $selectedBatch->remaining_quantity }} {{ $selectedBatch->product->unit->symbol }}</p>
                        </div>
                    @endif

                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Adjustment Type *</label>
                            <select wire:model="type" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                                <option value="damaged">Damaged / Spoiled</option>
                                <option value="returned">Return to Farmer</option>
                            </select>
                            @error('type') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Quantity to Deduct *</label>
                            <input type="number" step="0.001" min="0.001" wire:model="quantity" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none" required>
                            @error('quantity') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Reason / Explanation *</label>
                        <textarea wire:model="reason" rows="2" placeholder="e.g. Overripe or spoiled during display storage"
                                  class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none" required></textarea>
                        @error('reason') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex justify-end gap-2 pt-3 border-t">
                        <button type="button" wire:click="closeModal" class="rounded-lg border px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Cancel</button>
                        <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-rose-600 hover:bg-rose-500 px-4 py-2 text-xs font-semibold text-white disabled:opacity-50">
                            Apply Stock Adjustment
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
