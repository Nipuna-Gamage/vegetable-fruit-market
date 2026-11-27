<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <div class="flex items-center gap-2">
                <a href="{{ route('stock.receivings') }}" class="text-slate-400 hover:text-slate-600 text-sm">← Back to GRN History</a>
            </div>
            <h1 class="text-2xl font-bold text-slate-800 mt-1">Goods Receiving Note (GRN)</h1>
            <p class="text-sm text-slate-500">Record arriving farm produce batches, purchase costs, and retail prices</p>
        </div>
    </div>

    @if (session()->has('success'))
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 p-4 text-sm font-medium text-emerald-800">
            {{ session('success') }}
        </div>
    @endif

    <form wire:submit.prevent="saveReceiving" class="space-y-6">
        <!-- GRN Header -->
        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200 grid gap-4 sm:grid-cols-3">
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">GRN Reference # *</label>
                <input type="text" wire:model="reference_no" class="w-full rounded-lg border border-slate-300 p-2 text-sm font-mono focus:border-emerald-500 focus:outline-none" required>
                @error('reference_no') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Arrival Date & Time *</label>
                <input type="datetime-local" wire:model="received_at" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none" required>
                @error('received_at') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Notes / Vehicle #</label>
                <input type="text" wire:model="notes" placeholder="e.g. Morning lorry delivery from Badulla" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
            </div>
        </div>

        <!-- Items Table -->
        <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden p-5 space-y-4">
            <div class="flex justify-between items-center">
                <div>
                    <h2 class="text-base font-bold text-slate-800">Received Batches List</h2>
                    <p class="text-xs text-slate-500">Each line generates an independent stock batch credited to the selected farmer</p>
                </div>
                <button type="button" wire:click="addItemLine" class="rounded-lg bg-emerald-50 hover:bg-emerald-100 px-3 py-1.5 text-xs font-semibold text-emerald-700">
                    + Add Another Item
                </button>
            </div>

            @error('items') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror

            <div class="space-y-3">
                @foreach($items as $idx => $line)
                    <div class="grid gap-3 sm:grid-cols-12 items-end border-b border-slate-100 pb-3">
                        <div class="sm:col-span-3">
                            <label class="block text-xs font-medium text-slate-700 mb-1">Farmer *</label>
                            <select wire:model="items.{{ $idx }}.farmer_id" class="w-full rounded-lg border border-slate-300 p-2 text-xs focus:border-emerald-500 focus:outline-none" required>
                                @foreach($farmers as $f)
                                    <option value="{{ $f->id }}">{{ $f->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="sm:col-span-3">
                            <label class="block text-xs font-medium text-slate-700 mb-1">Product *</label>
                            <select wire:model="items.{{ $idx }}.product_id" class="w-full rounded-lg border border-slate-300 p-2 text-xs focus:border-emerald-500 focus:outline-none" required>
                                @foreach($products as $p)
                                    <option value="{{ $p->id }}">{{ $p->name }} ({{ $p->unit->symbol }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-medium text-slate-700 mb-1">Quantity *</label>
                            <input type="number" step="0.001" min="0.001" wire:model.live="items.{{ $idx }}.quantity_received" class="w-full rounded-lg border border-slate-300 p-2 text-xs focus:border-emerald-500 focus:outline-none" required>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-medium text-slate-700 mb-1">Cost / Buying (Rs) *</label>
                            <input type="number" step="0.01" min="0.01" wire:model.live="items.{{ $idx }}.buying_price" class="w-full rounded-lg border border-slate-300 p-2 text-xs focus:border-emerald-500 focus:outline-none" required>
                        </div>
                        <div class="sm:col-span-1">
                            <label class="block text-xs font-medium text-slate-700 mb-1">Retail (Rs) *</label>
                            <input type="number" step="0.01" min="0.01" wire:model.live="items.{{ $idx }}.selling_price" class="w-full rounded-lg border border-slate-300 p-2 text-xs focus:border-emerald-500 focus:outline-none" required>
                        </div>
                        <div class="sm:col-span-1 flex justify-end">
                            @if(count($items) > 1)
                                <button type="button" wire:click="removeItemLine({{ $idx }})" class="text-rose-600 hover:text-rose-800 text-xs font-semibold py-2">
                                    Remove
                                </button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="flex justify-between items-center pt-4 border-t border-slate-200">
                <div class="text-sm space-y-1">
                    <p class="text-slate-600">Total Purchase Cost: <strong class="text-slate-900">Rs {{ number_format($this->totalCost, 2) }}</strong></p>
                    <p class="text-slate-600">Expected Sales Revenue: <strong class="text-emerald-700">Rs {{ number_format($this->totalRetail, 2) }}</strong></p>
                </div>
                <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-6 py-2.5 font-semibold text-white shadow-md disabled:opacity-50">
                    Complete & Save GRN
                </button>
            </div>
        </div>
    </form>
</div>
