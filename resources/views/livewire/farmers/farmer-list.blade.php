<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">සැපයුම්කරුවන් සහ ගොවීන් කළමනාකරණය</h1>
            <p class="text-sm text-slate-500">ගොවීන් හා වෙළෙන්දන් ලියාපදිංචි කිරීම, සපයන භාණ්ඩ වර්ග සම්බන්ධ කිරීම සහ ගිණුම් ශේෂයන්</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @can('manage pos')
                <a href="{{ route('pos') }}"
                   class="rounded-lg bg-slate-800 hover:bg-slate-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition">
                    💳 බිල්පත් / POS වෙත
                </a>
            @endcan
            <button wire:click="openCreateModal" class="rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-emerald-500 transition">
                + නව සැපයුම්කරුවෙකු එක් කරන්න
            </button>
        </div>
    </div>

    @if (session()->has('success'))
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 p-4 text-sm font-medium text-emerald-800">
            {{ session('success') }}
        </div>
    @endif

    <!-- Filters -->
    <div class="rounded-xl bg-white p-4 shadow-sm border border-slate-200 flex flex-wrap gap-3 items-center">
        <div class="flex-1 min-w-[220px]">
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="නම, දුරකථන අංකය, NIC හෝ සපයන භාණ්ඩය අනුව සොයන්න..."
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
        </div>
        <div>
            <select wire:model.live="supplierTypeFilter" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                <option value="all">සියලුම වර්ග (ගොවීන් / වෙළෙන්දන්)</option>
                <option value="farmer">ගොවියා (Farmer)</option>
                <option value="trader">වෙළෙන්දා (Trader)</option>
            </select>
        </div>
        <div>
            <select wire:model.live="productFilter" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                <option value="">සියලුම භාණ්ඩ</option>
                @foreach($allProducts as $prod)
                    <option value="{{ $prod->id }}">{{ $prod->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <select wire:model.live="status" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                <option value="all">සියලුම තත්ත්වයන්</option>
                <option value="active">සක්‍රීය (Active)</option>
                <option value="inactive">අක්‍රීය (Inactive)</option>
            </select>
        </div>
    </div>

    <!-- Supplier Cards Grid -->
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @forelse($farmers as $farmer)
            <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200 hover:border-emerald-400 transition flex flex-col justify-between">
                <div>
                    <div class="flex justify-between items-start gap-2 mb-2">
                        <div>
                            <h3 class="font-bold text-slate-900 text-lg leading-snug">{{ $farmer->name }}</h3>
                            <span class="inline-flex items-center mt-1 px-2 py-0.5 rounded text-[11px] font-semibold {{ $farmer->supplier_type === 'trader' ? 'bg-amber-100 text-amber-800' : 'bg-sky-100 text-sky-800' }}">
                                {{ $farmer->supplier_type === 'trader' ? 'වෙළෙන්දා (Trader)' : 'ගොවියා (Farmer)' }}
                            </span>
                        </div>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium shrink-0 {{ $farmer->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                            {{ $farmer->is_active ? 'සක්‍රීය' : 'අක්‍රීය' }}
                        </span>
                    </div>

                    <div class="space-y-1 text-xs text-slate-500 mb-3">
                        @if($farmer->phone) <p>📞 {{ $farmer->phone }}</p> @endif
                        @if($farmer->nic) <p>🪪 NIC: {{ $farmer->nic }}</p> @endif
                        @if($farmer->address) <p>📍 {{ $farmer->address }}</p> @endif
                    </div>

                    <!-- Supplied Products Badges -->
                    <div class="mb-4">
                        <p class="text-[11px] font-semibold text-slate-500 mb-1.5">සපයන භාණ්ඩ (Supplied Products):</p>
                        @if($farmer->suppliedProducts->isNotEmpty())
                            <div class="flex flex-wrap gap-1.5">
                                @foreach($farmer->suppliedProducts as $sp)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-medium bg-emerald-50 text-emerald-800 border border-emerald-200">
                                        {{ $sp->name }}
                                    </span>
                                @endforeach
                            </div>
                        @else
                            <p class="text-xs italic text-slate-400">නොමැන්න භාණ්ඩ තවම සම්බන්ධ කර නැත</p>
                        @endif
                    </div>
                </div>

                <div class="border-t border-slate-100 pt-3">
                    <div class="flex justify-between items-center text-xs mb-1.5">
                        <span class="text-slate-500">ගෙවිය යුතු ශේෂය (පියවූ):</span>
                        <span class="font-bold text-sm {{ \App\Support\Decimal::gt($farmer->balance, '0.00', 2) ? 'text-rose-600' : 'text-emerald-700' }}">
                            Rs {{ \App\Support\Decimal::format($farmer->balance, 2) }}
                        </span>
                    </div>
                    @if(\App\Support\Decimal::gt($farmer->pending_sales_amount, '0.00', 2))
                        <div class="flex justify-between items-center text-xs mb-2.5 rounded-lg bg-amber-50 border border-amber-200 px-2.5 py-1.5">
                            <span class="text-amber-900 font-medium">නොපියවූ විකුණුම්:</span>
                            <a href="{{ route('stock.consignments') }}" class="font-bold text-amber-800 hover:underline">
                                Rs {{ \App\Support\Decimal::format($farmer->pending_sales_amount, 2) }} →
                            </a>
                        </div>
                    @else
                        <div class="mb-2.5"></div>
                    @endif
                    <div class="flex gap-2">
                        <a href="{{ route('farmers.show', $farmer->id) }}" class="flex-1 text-center rounded-lg bg-emerald-50 hover:bg-emerald-100 py-2 text-xs font-semibold text-emerald-700 transition">
                            ගිණුම බලන්න
                        </a>
                        <button type="button" wire:click="openEditModal({{ $farmer->id }})" class="rounded-lg border border-slate-300 hover:bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-700">
                            සංස්කරණය
                        </button>
                        <button type="button"
                                wire:click="toggleStatus({{ $farmer->id }})"
                                class="rounded-lg border px-2.5 py-2 text-xs font-semibold transition {{ $farmer->is_active ? 'border-rose-200 text-rose-700 hover:bg-rose-50' : 'border-emerald-200 text-emerald-700 hover:bg-emerald-50' }}"
                                title="{{ $farmer->is_active ? 'අක්‍රීය කරන්න' : 'සක්‍රීය කරන්න' }}">
                            {{ $farmer->is_active ? 'අක්‍රීය' : 'සක්‍රීය' }}
                        </button>
                    </div>
                </div>
            </div>
        @empty
            <div class="sm:col-span-3 rounded-xl bg-white p-8 text-center text-slate-500 border border-slate-200">
                සෙවුමට ගැලපෙන සැපයුම්කරුවන් හමු නොවීය.
            </div>
        @endforelse
    </div>

    <div>
        {{ $farmers->links() }}
    </div>

    <!-- Create/Edit Modal -->
    @if($showModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="w-full max-w-xl rounded-2xl bg-white p-6 shadow-2xl space-y-4 max-h-[90vh] overflow-y-auto">
                <div class="flex justify-between items-start border-b pb-3">
                    <div>
                        <h2 class="text-lg font-bold text-slate-900">{{ $editingFarmerId ? 'සැපයුම්කරු සංස්කරණය' : 'නව සැපයුම්කරුවෙකු ලියාපදිංචි කරන්න' }}</h2>
                        <p class="text-xs text-slate-500">ගොවියා / වෙළෙන්දා සහ ඔහු සපයන එළවළු හා පලතුරු තෝරන්න</p>
                    </div>
                    <button type="button" wire:click="closeModal" class="text-slate-400 hover:text-slate-600">✕</button>
                </div>
                <form wire:submit.prevent="save" class="space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-medium text-slate-700 mb-1">සැපයුම්කරුගේ නම (Supplier Name) *</label>
                            <input type="text" wire:model="name" placeholder="උදා: කමල් පෙරේරා" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none" required>
                            @error('name') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">වර්ගය (Supplier Type) *</label>
                            <select wire:model="supplier_type" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                                <option value="farmer">ගොවියා (Farmer)</option>
                                <option value="trader">වෙළෙන්දා (Trader)</option>
                            </select>
                            @error('supplier_type') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">දුරකථන අංකය</label>
                            <input type="text" wire:model="phone" placeholder="077..." class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                            @error('phone') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">NIC / හැඳුනුම්පත</label>
                            <input type="text" wire:model="nic" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                            @error('nic') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">ලිපිනය (Address - විකල්ප)</label>
                            <input type="text" wire:model="address" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                            @error('address') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">සටහන් (Notes)</label>
                            <input type="text" wire:model="notes" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                        </div>
                    </div>

                    <!-- Supplied Products Multi-select -->
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3 space-y-2">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <label class="block text-xs font-bold text-slate-700">
                                සපයන භාණ්ඩ තෝරන්න (Supplied Products)
                                <span class="font-normal text-slate-500">({{ count($selectedProductIds) }} තෝරා ඇත)</span>
                            </label>
                            <input type="text" wire:model.live.debounce.150ms="productSearch"
                                   placeholder="භාණ්ඩ සොයන්න..."
                                   class="rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-xs focus:border-emerald-500 focus:outline-none">
                        </div>
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 max-h-44 overflow-y-auto pt-1">
                            @forelse($modalProducts as $prod)
                                <label class="flex items-center gap-2 rounded-lg border bg-white px-2.5 py-2 text-xs cursor-pointer hover:border-emerald-400 transition {{ in_array($prod->id, $selectedProductIds) ? 'border-emerald-500 ring-1 ring-emerald-500/30 bg-emerald-50/40' : 'border-slate-200' }}">
                                    <input type="checkbox" value="{{ $prod->id }}" wire:model.live="selectedProductIds"
                                           class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                                    <span class="truncate font-medium text-slate-800">{{ $prod->name }}</span>
                                </label>
                            @empty
                                <p class="col-span-full text-xs text-slate-400 py-2 text-center">භාණ්ඩ හමු නොවීය.</p>
                            @endforelse
                        </div>
                        @error('selectedProductIds.*') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex items-center justify-between pt-1">
                        <label class="flex items-center text-xs font-medium text-slate-700 cursor-pointer">
                            <input type="checkbox" wire:model="is_active" class="rounded border-slate-300 text-emerald-600 mr-2">
                            සක්‍රීය සැපයුම්කරු (Active)
                        </label>
                    </div>

                    <div class="flex justify-end gap-2 pt-3 border-t">
                        <button type="button" wire:click="closeModal" class="rounded-lg border px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">අවලංගු කරන්න</button>
                        <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-5 py-2 text-xs font-semibold text-white disabled:opacity-50">
                            {{ $editingFarmerId ? 'යාවත්කාලීන කරන්න' : 'සුරකින්න' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
