<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <div class="flex items-center gap-2">
                <a href="{{ route('stock.receivings') }}" class="text-slate-400 hover:text-slate-600 text-sm">← GRN ඉතිහාසය වෙත</a>
            </div>
            <h1 class="text-2xl font-bold text-slate-800 mt-1">නව තොග ලබාගැනීම (GRN)</h1>
            <p class="text-sm text-slate-500">ගොවීන්ගෙන් ලැබෙන අස්වනු Batch, ගැනුම් මිල සහ විකුණුම් මිල සටහන් කිරීම</p>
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
                <label class="block text-xs font-medium text-slate-700 mb-1">ලැබුණු දිනය හා වේලාව *</label>
                <input type="datetime-local" wire:model="received_at" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none" required>
                @error('received_at') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">සටහන් / වාහන අංකය</label>
                <input type="text" wire:model="notes" placeholder="උදා: බදුල්ල උදෑසන ලොරි සැපයුම" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
            </div>
        </div>

        <!-- Items Table -->
        <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden p-5 space-y-4">
            <div class="flex justify-between items-center">
                <div>
                    <h2 class="text-base font-bold text-slate-800">ලැබුණු තොග ලැයිස්තුව</h2>
                    <p class="text-xs text-slate-500">එක් එක් පේළියෙන් අදාළ ගොවියාට බැර වන වෙනම තොග Batch එකක් සෑදේ</p>
                </div>
                <button type="button" wire:click="addItemLine" class="rounded-lg bg-emerald-50 hover:bg-emerald-100 px-3 py-1.5 text-xs font-semibold text-emerald-700">
                    + තවත් අයිතමයක්
                </button>
            </div>

            @error('items') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror

            <div class="space-y-3">
                @foreach($items as $idx => $line)
                    <div class="grid gap-3 sm:grid-cols-12 items-end border-b border-slate-100 pb-3">
                        <div class="sm:col-span-3">
                            <label class="block text-xs font-medium text-slate-700 mb-1">ගොවියා *</label>
                            <select wire:model="items.{{ $idx }}.farmer_id" class="w-full rounded-lg border border-slate-300 p-2 text-xs focus:border-emerald-500 focus:outline-none" required>
                                @foreach($farmers as $f)
                                    <option value="{{ $f->id }}">{{ $f->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="sm:col-span-3">
                            <label class="block text-xs font-medium text-slate-700 mb-1">භාණ්ඩය *</label>
                            <select wire:model="items.{{ $idx }}.product_id" class="w-full rounded-lg border border-slate-300 p-2 text-xs focus:border-emerald-500 focus:outline-none" required>
                                @foreach($products as $p)
                                    <option value="{{ $p->id }}">{{ $p->name }} ({{ $p->unit->symbol }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-medium text-slate-700 mb-1">ප්‍රමාණය *</label>
                            <input type="number" step="0.001" min="0.001" wire:model.live="items.{{ $idx }}.quantity_received" class="w-full rounded-lg border border-slate-300 p-2 text-xs focus:border-emerald-500 focus:outline-none" required>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-medium text-slate-700 mb-1">ගැනුම් මිල (Rs) *</label>
                            <input type="number" step="0.01" min="0.01" wire:model.live="items.{{ $idx }}.buying_price" class="w-full rounded-lg border border-slate-300 p-2 text-xs focus:border-emerald-500 focus:outline-none" required>
                        </div>
                        <div class="sm:col-span-1">
                            <label class="block text-xs font-medium text-slate-700 mb-1">විකුණුම් (Rs) *</label>
                            <input type="number" step="0.01" min="0.01" wire:model.live="items.{{ $idx }}.selling_price" class="w-full rounded-lg border border-slate-300 p-2 text-xs focus:border-emerald-500 focus:outline-none" required>
                        </div>
                        <div class="sm:col-span-1 flex justify-end">
                            @if(count($items) > 1)
                                <button type="button" wire:click="removeItemLine({{ $idx }})" class="text-rose-600 hover:text-rose-800 text-xs font-semibold py-2">
                                    ඉවත් කරන්න
                                </button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            <!-- Purchase Payment Mode (Credit vs Cash/Bank Paid) -->
            <div class="rounded-xl bg-slate-50 border border-slate-200 p-4 space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-bold text-slate-800">ගෙවීම් ආකාරය (ණයට ගැනීම / අත්පිට ගෙවීම)</h3>
                        <p class="text-xs text-slate-500">තොග ණයට ලබාගන්නේ නම් ගොවියාගේ ගිණුමට ගෙවිය යුතු ණය ලෙස සටහන් වේ</p>
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-4">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">ගනුදෙනු ක්‍රමය *</label>
                        <select wire:model.live="purchase_type" class="w-full rounded-lg border border-slate-300 bg-white p-2 text-xs focus:border-emerald-500 focus:outline-none">
                            <option value="credit">ණයට ගැනීම (On Credit - පසුව ගෙවීමට)</option>
                            @can('manage farmer payments')
                                <option value="partial">අර්ධ ගෙවීම (Partial Pay + ඉතිරිය ණයට)</option>
                                <option value="paid">සම්පූර්ණ ගෙවීම (Paid in Full Now)</option>
                            @endcan
                        </select>
                        @error('purchase_type') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>

                    @if($purchase_type !== 'credit')
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">ගෙවීමේ මාධ්‍යය</label>
                            <select wire:model="payment_method" class="w-full rounded-lg border border-slate-300 bg-white p-2 text-xs focus:border-emerald-500 focus:outline-none">
                                <option value="cash">මුදල් (Cash)</option>
                                <option value="bank">බැංකු (Bank Transfer)</option>
                                <option value="cheque">චෙක්පත් (Cheque)</option>
                                <option value="other">වෙනත්</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">දැන් ගෙවන මුදල (Rs)</label>
                            <input type="number" step="0.01" min="0"
                                   wire:model.live="paid_amount"
                                   @readonly($purchase_type === 'paid')
                                   class="w-full rounded-lg border border-slate-300 p-2 text-xs {{ $purchase_type === 'paid' ? 'bg-slate-100 text-slate-600' : 'bg-white' }}">
                            @error('paid_amount') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">යොමු අංකය (Reference)</label>
                            <input type="text" wire:model="payment_reference" placeholder="චෙක් / බැංකු අංකය"
                                   class="w-full rounded-lg border border-slate-300 bg-white p-2 text-xs">
                        </div>
                    @endif
                </div>
            </div>

            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 pt-4 border-t border-slate-200">
                <div class="text-sm space-y-1">
                    <p class="text-slate-600">මුළු ගැනුම් වියදම: <strong class="text-slate-900">Rs {{ \App\Support\Decimal::format($this->totalCost, 2) }}</strong></p>
                    <p class="text-slate-600">ගොවියාට ණය වන මුදල (Payable Balance): <strong class="{{ \App\Support\Decimal::gt($this->creditBalance, '0.00', 2) ? 'text-amber-700' : 'text-emerald-700' }}">Rs {{ \App\Support\Decimal::format($this->creditBalance, 2) }}</strong></p>
                    <p class="text-slate-600">අපේක්ෂිත විකුණුම් ආදායම: <strong class="text-emerald-700">Rs {{ \App\Support\Decimal::format($this->totalRetail, 2) }}</strong></p>
                </div>
                <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-6 py-2.5 font-semibold text-white shadow-md disabled:opacity-50">
                    GRN සම්පූර්ණ කර සුරකින්න
                </button>
            </div>
        </div>
    </form>
</div>
