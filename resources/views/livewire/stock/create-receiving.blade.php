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
        <!-- Intake Mode Selector -->
        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200 space-y-3">
            <label class="block text-xs font-bold uppercase tracking-wide text-slate-600">තොග භාරගැනීමේ ආකාරය (Intake Mode) *</label>
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="cursor-pointer rounded-xl border-2 p-3.5 transition flex items-start gap-3 {{ $intake_mode === 'weighed' ? 'border-emerald-500 bg-emerald-50/60' : 'border-slate-200 hover:border-slate-300' }}">
                    <input type="radio" wire:model.live="intake_mode" value="weighed" class="mt-1 text-emerald-600 focus:ring-emerald-500">
                    <div>
                        <span class="block text-sm font-bold text-slate-900">⚖️ ප්‍රමාණය මැන ගත් තොග (Standard GRN)</span>
                        <span class="block text-xs text-slate-500 mt-0.5">ලැබුණු බර/ප්‍රමාණය සහ ගැනුම් මිල දැන්ම සටහන් කර ගොවි ගිණුමට බැර කෙරේ.</span>
                    </div>
                </label>
                <label class="cursor-pointer rounded-xl border-2 p-3.5 transition flex items-start gap-3 {{ $intake_mode === 'unweighed' ? 'border-amber-500 bg-amber-50/60' : 'border-slate-200 hover:border-slate-300' }}">
                    <input type="radio" wire:model.live="intake_mode" value="unweighed" class="mt-1 text-amber-600 focus:ring-amber-500">
                    <div>
                        <span class="block text-sm font-bold text-slate-900">🧺 මුලින් ප්‍රමාණය නොමැන්න තොග (Open-Weight / Consignment)</span>
                        <span class="block text-xs text-slate-500 mt-0.5">වෙළෙන්දාගේ නම සහ භාණ්ඩය පමණක් සටහන් කර, POS හරහා විකුණූ පසු මුදල ගණනය කර ගෙවනු ලැබේ.</span>
                    </div>
                </label>
            </div>
        </div>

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
                    <p class="text-xs text-slate-500">
                        {{ $intake_mode === 'unweighed'
                            ? 'වෙළෙන්දාගේ නම සහ භාණ්ඩ වර්ගය සටහන් කරන්න (අවශ්‍ය නම් ආරම්භක විකුණුම් මිලක් යොදන්න)'
                            : 'එක් එක් පේළියෙන් අදාළ ගොවියාට බැර වන වෙනම තොග Batch එකක් සෑදේ' }}
                    </p>
                </div>
                <button type="button" wire:click="addItemLine" class="rounded-lg bg-emerald-50 hover:bg-emerald-100 px-3 py-1.5 text-xs font-semibold text-emerald-700">
                    + තවත් අයිතමයක්
                </button>
            </div>

            @error('items') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror

            <div class="space-y-3">
                @foreach($items as $idx => $line)
                    <div class="grid gap-3 sm:grid-cols-12 items-end border-b border-slate-100 pb-3">
                        <div class="{{ $intake_mode === 'unweighed' ? 'sm:col-span-4' : 'sm:col-span-3' }}">
                            <div class="flex items-center justify-between mb-1">
                                <label class="block text-xs font-medium text-slate-700">වෙළෙන්දා / ගොවියා *</label>
                                @can('manage farmers')
                                    <button type="button" wire:click="openQuickFarmerModal({{ $idx }})"
                                            class="text-[10px] font-bold text-emerald-700 hover:text-emerald-900 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded px-1.5 py-0.5 transition">
                                        + එක් කරන්න
                                    </button>
                                @endcan
                            </div>
                            <select wire:model="items.{{ $idx }}.farmer_id" class="w-full rounded-lg border border-slate-300 p-2 text-xs focus:border-emerald-500 focus:outline-none" required>
                                @foreach($farmers as $f)
                                    <option value="{{ $f->id }}">{{ $f->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="{{ $intake_mode === 'unweighed' ? 'sm:col-span-4' : 'sm:col-span-3' }}">
                            <label class="block text-xs font-medium text-slate-700 mb-1">භාණ්ඩ වර්ගය *</label>
                            <select wire:model="items.{{ $idx }}.product_id" class="w-full rounded-lg border border-slate-300 p-2 text-xs focus:border-emerald-500 focus:outline-none" required>
                                @foreach($products as $p)
                                    <option value="{{ $p->id }}">{{ $p->name }} ({{ $p->unit->symbol }})</option>
                                @endforeach
                            </select>
                        </div>

                        @if($intake_mode === 'unweighed')
                            <div class="sm:col-span-3">
                                <label class="block text-xs font-medium text-slate-700 mb-1">ආරම්භක විකුණුම් මිල (Rs - විකල්ප)</label>
                                <input type="number" step="0.01" min="0" wire:model.live="items.{{ $idx }}.selling_price"
                                       placeholder="0.00 (POS හිදී වෙනස් කළ හැක)"
                                       class="w-full rounded-lg border border-slate-300 p-2 text-xs focus:border-emerald-500 focus:outline-none">
                            </div>
                        @else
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
                        @endif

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

            @if($intake_mode === 'unweighed')
                <div class="rounded-xl bg-amber-50 border border-amber-200 p-4 text-xs text-amber-900 space-y-1">
                    <p class="font-bold">🧺 මුලින් නොමැන්න තොග (Open-Weight Consignment) සටහන:</p>
                    <p>මෙම භාණ්ඩ POS හරහා විකුණන විට අදාළ වෙළෙන්දාට විකුණූ ප්‍රමාණය ස්වයංක්‍රීයව සම්බන්ධ වේ. තොගය විකුණා අවසන් වූ පසු <strong>"නොමැන්න තොග / පියවීම්"</strong> පිටුවෙන් වෙළෙන්දාට හිමි මුදල ගණනය කර, විකුණුම් ප්‍රකාශය (Slip) මුද්‍රණය කර ගෙවීම සිදු කළ හැක.</p>
                </div>

                <div class="flex justify-end pt-4 border-t border-slate-200">
                    <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-amber-600 hover:bg-amber-500 px-6 py-2.5 font-semibold text-white shadow-md disabled:opacity-50">
                        නොමැන්න තොග ලැයිස්තුවට එක් කරන්න
                    </button>
                </div>
            @else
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
            @endif
        </div>
    </form>

    <!-- Quick Add Vendor / Farmer Modal -->
    @if($showQuickFarmerModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl space-y-4">
                <div class="flex justify-between items-start border-b pb-3">
                    <div>
                        <h2 class="text-lg font-bold text-slate-900">නව වෙළෙන්දෙකු / ගොවියෙකු එක් කරන්න</h2>
                        <p class="text-xs text-slate-500">තොග භාරගැනීමේදීම ඉක්මනින් ලියාපදිංචි කර තෝරන්න</p>
                    </div>
                    <button type="button" wire:click="closeQuickFarmerModal" class="text-slate-400 hover:text-slate-600">✕</button>
                </div>
                <form wire:submit.prevent="saveQuickFarmer" class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">නම *</label>
                        <input type="text" wire:model="newFarmerName" placeholder="උදා: කමල් සේනානායක" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none" required>
                        @error('newFarmerName') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">දුරකථන අංකය</label>
                            <input type="text" wire:model="newFarmerPhone" placeholder="077..." class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">NIC අංකය</label>
                            <input type="text" wire:model="newFarmerNic" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">ලිපිනය</label>
                        <input type="text" wire:model="newFarmerAddress" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                    </div>
                    <div class="flex justify-end gap-2 pt-3 border-t">
                        <button type="button" wire:click="closeQuickFarmerModal" class="rounded-lg border px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">අවලංගු කරන්න</button>
                        <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-4 py-2 text-xs font-semibold text-white disabled:opacity-50">
                            සුරකින්න සහ තෝරන්න
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
