<div class="mx-auto max-w-[1600px] space-y-3" id="smart-pos-root">
    <!-- Top Bar & Workflow Mode Switcher -->
    <div class="flex flex-col lg:flex-row justify-between items-start lg:items-center gap-2 {{ $showReceiptModal ? 'no-print' : '' }}">
        <div class="flex flex-wrap items-center gap-3">
            <div>
                <h1 class="text-xl font-bold text-slate-900">බිල්පත් දැමීම (Smart Fast POS)</h1>
                <p class="text-xs text-slate-500">1. භාණ්ඩය තෝරන්න → 2. {{ $posMode === 'unweighed' ? 'සැපයුම්කරු' : 'වෙළෙන්දා / Batch' }} තෝරන්න → 3. ප්‍රමාණය යොදා බිල්පත සම්පූර්ණ කරන්න</p>
            </div>
            <div class="inline-flex rounded-xl bg-slate-200/70 p-1 border border-slate-300/70">
                <button type="button"
                        wire:click="setPosMode('weighed')"
                        class="rounded-lg px-3 py-1.5 text-xs font-bold transition {{ $posMode === 'weighed' ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-700 hover:text-slate-900' }}">
                    ⚖️ මැන ගත් තොග (Weighed)
                </button>
                <button type="button"
                        wire:click="setPosMode('unweighed')"
                        class="rounded-lg px-3 py-1.5 text-xs font-bold transition {{ $posMode === 'unweighed' ? 'bg-amber-600 text-white shadow-sm' : 'text-slate-700 hover:text-slate-900' }}">
                    🧺 නොමැන්න භාණ්ඩ (Unweighed)
                </button>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <div class="hidden sm:flex flex-wrap items-center gap-1.5 text-[11px] text-slate-600 bg-white border border-slate-200 rounded-lg px-2.5 py-1.5 shadow-sm">
                <span class="font-mono font-bold bg-slate-100 px-1.5 py-0.5 rounded">F2</span><span>සෙවුම</span>
                <span class="text-slate-300">·</span>
                <span class="font-mono font-bold bg-slate-100 px-1.5 py-0.5 rounded">F3</span><span>වෙළෙන්දා</span>
                <span class="text-slate-300">·</span>
                <span class="font-mono font-bold bg-slate-100 px-1.5 py-0.5 rounded">F4</span><span>ප්‍රමාණය</span>
                <span class="text-slate-300">·</span>
                <span class="font-mono font-bold bg-slate-100 px-1.5 py-0.5 rounded">F8</span><span>ගෙවීම</span>
                <span class="text-slate-300">·</span>
                <span class="font-mono font-bold bg-emerald-100 text-emerald-800 px-1.5 py-0.5 rounded">F12</span><span>බිල්පත</span>
                <span class="text-slate-300">·</span>
                <span class="font-mono font-bold bg-slate-100 px-1.5 py-0.5 rounded">Esc</span><span>ආපසු</span>
            </div>
            <a href="{{ route('sales.index') }}" class="rounded-lg border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 px-3 py-1.5 text-xs font-semibold text-emerald-700 transition">
                පෙර බිල්පත් බලන්න
            </a>
        </div>
    </div>

    @if (session()->has('success'))
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 px-3 py-2 text-xs font-semibold text-emerald-800 {{ $showReceiptModal ? 'no-print' : '' }}">
            {{ session('success') }}
        </div>
    @endif

    @if (session()->has('cart_added'))
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 px-3 py-2 text-xs font-semibold text-emerald-800 {{ $showReceiptModal ? 'no-print' : '' }}">
            ✓ {{ session('cart_added') }}
        </div>
    @endif

    @error('cart')
        <div class="rounded-lg bg-rose-50 border border-rose-200 px-3 py-2 text-xs font-medium text-rose-700 {{ $showReceiptModal ? 'no-print' : '' }}">
            {{ $message }}
        </div>
    @enderror

    <!-- 3-SECTION SMART POS WORKSPACE -->
    <div class="grid gap-4 lg:grid-cols-12 items-start {{ $showReceiptModal ? 'no-print' : '' }}">

        <!-- LEFT SECTION: Product Search, Categories, Quick/Recent & Product Grid (Main Product Names Only) -->
        <section class="lg:col-span-4 rounded-xl bg-white p-4 shadow-sm border border-slate-200 space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-bold text-slate-800">1. භාණ්ඩ තේරීම</h2>
                <span class="font-mono text-[11px] bg-slate-100 text-slate-600 px-1.5 py-0.5 rounded">F2</span>
            </div>

            <!-- Instant Product Search -->
            <div class="relative">
                <input id="pos-product-search"
                       type="text"
                       wire:model.live.debounce.150ms="search"
                       autocomplete="off"
                       autofocus
                       class="w-full rounded-lg border border-slate-300 bg-white py-2.5 pl-9 pr-9 text-sm shadow-sm focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 focus:outline-none"
                       placeholder="භාණ්ඩයේ නම හෝ SKU සොයන්න...">
                <span class="absolute left-3 top-2.5 text-slate-400">🔍</span>
                @if(trim($search) !== '')
                    <button id="pos-clear-search-btn"
                            type="button"
                            wire:click="clearSearch"
                            class="absolute right-2.5 top-2 rounded px-1.5 py-0.5 text-xs font-semibold text-slate-400 hover:bg-slate-100 hover:text-slate-700">
                        ✕
                    </button>
                @endif
            </div>

            <!-- Category Filter Pills -->
            @if($categories->isNotEmpty())
                <div class="flex flex-wrap gap-1.5">
                    <button type="button"
                            wire:click="selectCategory(null)"
                            class="rounded-full px-2.5 py-1 text-xs font-semibold transition {{ $selectedCategoryId === null ? 'bg-emerald-600 text-white shadow-sm' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                        සියල්ල
                    </button>
                    @foreach($categories as $cat)
                        <button type="button"
                                wire:click="selectCategory({{ $cat->id }})"
                                class="rounded-full px-2.5 py-1 text-xs font-semibold transition {{ $selectedCategoryId === $cat->id ? 'bg-emerald-600 text-white shadow-sm' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                            {{ $cat->name }}
                        </button>
                    @endforeach
                </div>
            @endif

            <!-- Recently / Frequently Used Products -->
            @if($quickProducts->isNotEmpty() && trim($search) === '' && $selectedCategoryId === null)
                <div class="space-y-1.5 pt-1 border-t border-slate-100">
                    <span class="block text-[11px] font-semibold uppercase tracking-wide text-slate-400">ඉක්මන් / මෑත භාණ්ඩ</span>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach($quickProducts as $qp)
                            @php
                                $qAvail = $productAvailability[$qp->id] ?? ['has_stock' => false];
                            @endphp
                            <button type="button"
                                    wire:click="selectProduct({{ $qp->id }})"
                                    class="rounded-lg border px-2.5 py-1 text-xs font-semibold transition {{ (int)$selectedProductId === (int)$qp->id ? 'border-emerald-600 bg-emerald-50 text-emerald-800' : ($qAvail['has_stock'] ? 'border-slate-200 bg-slate-50 hover:border-emerald-400 text-slate-800' : 'border-slate-200 bg-white text-slate-400') }}">
                                {{ $qp->name }}
                            </button>
                        @endforeach
                    </div>
                </div>
            @endif

            <!-- Product Grid (Strictly Main Product Names & Availability Badges - NO Farmer Names) -->
            <div class="grid grid-cols-2 gap-2 max-h-[430px] overflow-y-auto pr-0.5 pt-1" id="pos-product-grid">
                @forelse($products as $product)
                    @php
                        $avail = $productAvailability[$product->id] ?? ['has_stock' => false, 'weighed_qty' => '0.000', 'open_unweighed' => 0, 'batch_count' => 0];
                        $isSelectedProd = (int)$selectedProductId === (int)$product->id;
                    @endphp
                    <button type="button"
                            data-pos-product
                            wire:click="selectProduct({{ $product->id }})"
                            class="rounded-xl border p-2.5 text-left transition flex flex-col justify-between gap-1.5 {{ $isSelectedProd ? 'border-emerald-600 bg-emerald-50 ring-1 ring-emerald-500 shadow-sm' : ($avail['has_stock'] ? 'border-slate-200 bg-white hover:border-emerald-400 hover:bg-emerald-50/40' : 'border-slate-100 bg-slate-50/70 opacity-65 hover:opacity-100') }}">
                        <div>
                            <span class="block font-bold text-xs text-slate-900 leading-snug">{{ $product->name }}</span>
                            <span class="text-[11px] text-slate-400">{{ $product->unit->symbol ?? '' }}{{ $product->category ? ' · ' . $product->category->name : '' }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-1">
                            @if($posMode === 'unweighed')
                                @php $supCount = (int) ($avail['supplier_count'] ?? 0); @endphp
                                @if($supCount > 0)
                                    <span class="inline-flex items-center rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-semibold text-amber-800">
                                        සැපයුම්කරුවන් {{ $supCount }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center rounded bg-slate-200 px-1.5 py-0.5 text-[10px] font-medium text-slate-600">
                                        සැපයුම්කරුවන් නැත
                                    </span>
                                @endif
                            @elseif($avail['has_stock'])
                                <span class="inline-flex items-center rounded bg-emerald-100 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-800">
                                    තොග ඇත
                                </span>
                            @else
                                <span class="inline-flex items-center rounded bg-slate-200 px-1.5 py-0.5 text-[10px] font-medium text-slate-600">
                                    තොග නැත
                                </span>
                            @endif
                        </div>
                    </button>
                @empty
                    <div class="col-span-2 rounded-lg border border-dashed border-slate-200 p-6 text-center text-xs text-slate-500">
                        "{{ $search }}" සඳහා භාණ්ඩ කිසිවක් හමු නොවීය.
                    </div>
                @endforelse
            </div>
        </section>

        <!-- CENTER SECTION: Farmer / Batch Selection & Quick Quantity Entry -->
        <section class="lg:col-span-4 rounded-xl bg-white p-4 shadow-sm border {{ $selectedProduct ? 'border-emerald-300' : 'border-slate-200' }} space-y-3.5">
            @if(!$selectedProduct)
                <div class="py-16 px-4 text-center space-y-3">
                    <div class="text-4xl">🥬</div>
                    <h2 class="text-base font-bold text-slate-800">2. වෙළෙන්දා සහ තොග තේරීම</h2>
                    <p class="text-xs text-slate-500 max-w-xs mx-auto">
                        පළමුව වම් පසින් භාණ්ඩයක් තෝරන්න (හෝ <span class="font-mono font-bold bg-slate-100 px-1.5 py-0.5 rounded">F2</span> ඔබා සොයන්න). එවිට එම භාණ්ඩය සපයන වෙළෙන්දන් හා මිල ගණන් මෙහි දිස්වේ.
                    </p>
                </div>
            @else
                <!-- Selected Product Header -->
                <div class="flex items-start justify-between gap-2 border-b border-slate-100 pb-3">
                    <div class="min-w-0">
                        <span class="text-[11px] font-bold uppercase tracking-wide text-emerald-700">තෝරාගත් භාණ්ඩය</span>
                        <h2 class="text-lg font-bold text-slate-900 truncate">
                            {{ $selectedProduct->name }}
                            <span class="text-xs font-normal text-slate-500">({{ $selectedProduct->unit->symbol ?? '' }})</span>
                        </h2>
                    </div>
                    <button id="pos-back-product-btn"
                            type="button"
                            wire:click="clearSelectedProduct"
                            class="shrink-0 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 px-2.5 py-1.5 text-xs font-semibold text-slate-700">
                        ✕ වෙනස් කරන්න
                    </button>
                </div>

                <!-- Farmer Search (F3) -->
                <div class="flex items-center gap-2">
                    <div class="relative flex-1">
                        <input id="pos-farmer-search"
                               type="text"
                               wire:model.live.debounce.150ms="farmerSearch"
                               autocomplete="off"
                               class="w-full rounded-lg border border-slate-300 bg-slate-50/50 py-1.5 pl-8 pr-3 text-xs focus:border-emerald-500 focus:bg-white focus:outline-none"
                               placeholder="වෙළෙන්දාගේ නම අනුව පෙරන්න... (F3)">
                        <span class="absolute left-2.5 top-1.5 text-slate-400 text-xs">🧑‍🌾</span>
                    </div>
                    @if($selectedFarmerId)
                        <button id="pos-back-farmer-btn"
                                type="button"
                                wire:click="clearSelectedFarmer"
                                class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 px-2.5 py-1.5 text-xs font-semibold text-slate-700 shrink-0">
                            ← ආපසු
                        </button>
                    @endif
                </div>

                <!-- Farmers With Available Stock -->
                @if($farmerOptions->isNotEmpty())
                    <div class="space-y-2 max-h-60 overflow-y-auto pr-0.5" id="pos-farmer-list">
                        @foreach($farmerOptions as $opt)
                            @php
                                $unitSym = $selectedProduct->unit->symbol ?? '';
                                $isFarmerActive = (int)$selectedFarmerId === (int)$opt['farmer']->id;
                            @endphp
                            <button type="button"
                                    data-pos-farmer
                                    wire:click="selectFarmer({{ $opt['farmer']->id }})"
                                    class="w-full rounded-xl border p-3 text-left transition {{ $isFarmerActive ? 'border-emerald-600 bg-emerald-50 ring-1 ring-emerald-500 shadow-sm' : ($opt['has_unweighed'] && !$opt['has_weighed'] ? 'border-amber-300 bg-amber-50/40 hover:border-emerald-400' : 'border-slate-200 bg-slate-50/60 hover:border-emerald-400 hover:bg-emerald-50/40') }}">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-bold text-sm text-slate-900">{{ $opt['farmer']->name }}</span>
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        @if($opt['batch_count'] > 1)
                                            <span class="rounded bg-slate-200 px-1.5 py-0.5 text-[10px] font-bold text-slate-700">
                                                Batch {{ $opt['batch_count'] }}
                                            </span>
                                        @endif
                                        @if($isFarmerActive)
                                            <span class="rounded bg-emerald-600 px-1.5 py-0.5 text-[10px] font-bold text-white">තෝරාගත්</span>
                                        @endif
                                    </div>
                                </div>
                                <div class="mt-1.5 flex items-center justify-between text-xs gap-2">
                                    @if($posMode === 'unweighed')
                                        <span class="inline-flex items-center gap-1.5">
                                            <span class="rounded px-1.5 py-0.5 text-[10px] font-semibold {{ $opt['farmer']->supplier_type === 'trader' ? 'bg-amber-100 text-amber-800' : 'bg-sky-100 text-sky-800' }}">
                                                {{ $opt['farmer']->supplier_type === 'trader' ? 'වෙළෙන්දා' : 'ගොවියා' }}
                                            </span>
                                            @if($opt['farmer']->phone)
                                                <span class="text-slate-500">{{ $opt['farmer']->phone }}</span>
                                            @endif
                                        </span>
                                        <span class="font-bold text-amber-700">නොමැන්න සැපයුම</span>
                                    @else
                                        <span>
                                            තොගය: <strong class="text-slate-900">{{ $opt['total_available'] }} {{ $unitSym }}</strong>
                                        </span>
                                        <span class="font-bold text-emerald-700">
                                            @if(\App\Support\Decimal::gt($opt['min_price'], '0.00', 2))
                                                @if(\App\Support\Decimal::eq($opt['min_price'], $opt['max_price'], 2))
                                                    Rs {{ \App\Support\Decimal::format($opt['min_price'], 2) }}{{ $unitSym ? ' / ' . $unitSym : '' }}
                                                @else
                                                    Rs {{ \App\Support\Decimal::format($opt['min_price'], 2) }} – {{ \App\Support\Decimal::format($opt['max_price'], 2) }}
                                                @endif
                                            @else
                                                POS හි මිල
                                            @endif
                                        </span>
                                    @endif
                                </div>
                            </button>
                        @endforeach
                    </div>
                @else
                    <div class="rounded-lg bg-slate-50 border border-slate-200 p-5 text-center text-xs text-slate-500 space-y-2">
                        <p>{{ $posMode === 'unweighed' ? 'මෙම භාණ්ඩය සඳහා ලියාපදිංචි කළ සක්‍රීය සැපයුම්කරුවන් නොමැත.' : 'මෙම භාණ්ඩය සඳහා දැනට තොග ඇති වෙළෙන්දන් හමු නොවීය.' }}</p>
                        @if($posMode === 'unweighed')
                            @can('manage farmers')
                                <a href="{{ route('farmers.index') }}" class="inline-block text-emerald-700 font-semibold hover:underline">
                                    + සැපයුම්කරුවන් වෙත ගොස් භාණ්ඩ සම්බන්ධ කරන්න →
                                </a>
                            @endcan
                        @endif
                    </div>
                @endif

                <!-- Supplier Quantity Entry (Unweighed Mode) OR Batch Selector & Quantity Entry (Weighed Mode) -->
                @if(($posMode === 'unweighed' && $selectedFarmerId && $selectedUnweighedFarmer) || ($posMode === 'weighed' && $selectedFarmerId && $selectedBatch))
                    @if($posMode === 'unweighed')
                        @php
                            $unitSym = $selectedProduct->unit->symbol ?? '';
                        @endphp
                        <div class="rounded-xl bg-amber-50/50 border border-amber-200 p-3.5 space-y-3">
                            <div class="flex items-center justify-between text-xs">
                                <span class="font-bold text-amber-900">
                                    සැපයුම්කරු: {{ $selectedUnweighedFarmer->name }}
                                </span>
                                <span class="font-semibold text-amber-700">
                                    නොමැන්න භාණ්ඩ විකුණුම
                                </span>
                            </div>

                            <div class="grid grid-cols-2 gap-2.5">
                                <div>
                                    <label class="block text-[11px] font-medium text-slate-600 mb-1">විකුණුම් මිල (Rs{{ $unitSym ? ' / ' . $unitSym : '' }}) *</label>
                                    <input id="pos-entry-price"
                                           type="number" step="0.01" min="0.01"
                                           wire:model.live.debounce.150ms="entryUnitPrice"
                                           class="w-full rounded-lg border border-slate-300 bg-white p-2 text-sm font-semibold focus:border-amber-500 focus:outline-none">
                                    @error('entryUnitPrice') <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p> @enderror
                                </div>

                                <div>
                                    <label class="block text-[11px] font-medium text-slate-600 mb-1">ප්‍රමාණය ({{ $unitSym ?: 'Qty' }}) · F4 *</label>
                                    <input id="pos-entry-qty"
                                           type="number" step="0.001" min="0.001"
                                           wire:model.live.debounce.150ms="entryQuantity"
                                           wire:keydown.enter.prevent="addEntryToCart"
                                           class="w-full rounded-lg border border-slate-300 bg-white p-2 text-sm font-bold focus:border-amber-500 focus:ring-1 focus:ring-amber-500 focus:outline-none">
                                    @error('entryQuantity') <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p> @enderror
                                </div>
                            </div>
                    @else
                        @php
                            $unitSym = $selectedProduct->unit->symbol ?? '';
                            $isBatchUnweighed = $selectedBatch->isUnweighed();
                            $canEditEntryPrice = $isBatchUnweighed || auth()->user()?->can('override pos price');
                        @endphp
                        <div class="rounded-xl bg-slate-50 border border-emerald-200 p-3.5 space-y-3">
                            <div class="flex items-center justify-between text-xs">
                                <span class="font-bold text-emerald-800">
                                    වෙළෙන්දා: {{ $selectedBatch->farmer?->name }} · Batch #{{ $selectedBatch->id }}
                                </span>
                                <span class="font-semibold {{ $isBatchUnweighed ? 'text-amber-700' : 'text-slate-700' }}">
                                    {{ $isBatchUnweighed ? 'නොමැන්න තොග' : 'ඉතිරි: ' . $selectedBatch->remaining_quantity . ' ' . $unitSym }}
                                </span>
                            </div>

                            @if($selectedFarmerBatches->count() > 1)
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach($selectedFarmerBatches as $b)
                                        <button type="button"
                                                wire:click="selectBatch({{ $b->id }})"
                                                class="rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition {{ (int)$selectedBatchId === (int)$b->id ? 'border-emerald-600 bg-emerald-600 text-white shadow-sm' : 'border-slate-300 bg-white text-slate-700 hover:border-emerald-400' }}">
                                            Batch #{{ $b->id }} · {{ $b->isOpenUnweighed() ? 'නොමැන්න' : $b->remaining_quantity . ' ' . $unitSym }} · Rs {{ \App\Support\Decimal::format($b->selling_price, 2) }}
                                        </button>
                                    @endforeach
                                </div>
                            @endif

                            <div class="grid grid-cols-2 gap-2.5">
                                <div>
                                    <label class="block text-[11px] font-medium text-slate-600 mb-1">මිල (Rs{{ $unitSym ? ' / ' . $unitSym : '' }})</label>
                                    <input id="pos-entry-price"
                                           type="number" step="0.01" min="0.01"
                                           wire:model.live.debounce.150ms="entryUnitPrice"
                                           @readonly(!$canEditEntryPrice)
                                           class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none {{ !$canEditEntryPrice ? 'bg-slate-100 text-slate-600 cursor-not-allowed' : 'bg-white' }}">
                                    @error('entryUnitPrice') <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p> @enderror
                                </div>

                                <div>
                                    <label class="block text-[11px] font-medium text-slate-600 mb-1">ප්‍රමාණය ({{ $unitSym ?: 'Qty' }}) · F4</label>
                                    <input id="pos-entry-qty"
                                           type="number" step="0.001" min="0.001"
                                           @if(!$isBatchUnweighed) max="{{ $selectedBatch->remaining_quantity }}" @endif
                                           wire:model.live.debounce.150ms="entryQuantity"
                                           wire:keydown.enter.prevent="addEntryToCart"
                                           class="w-full rounded-lg border border-slate-300 bg-white p-2 text-sm font-bold focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 focus:outline-none">
                                    @error('entryQuantity') <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p> @enderror
                                </div>
                            </div>
                    @endif

                        <!-- Quick Quantity Chips -->
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="text-[11px] text-slate-500">ඉක්මන්:</span>
                            @foreach(['0.500' => '0.5', '1.000' => '1', '2.000' => '2', '5.000' => '5', '10.000' => '10'] as $qVal => $qLabel)
                                <button type="button"
                                        wire:click="setQuickQuantity('{{ $qVal }}')"
                                        class="rounded border border-slate-300 bg-white hover:bg-emerald-50 hover:border-emerald-400 px-2 py-0.5 text-[11px] font-semibold text-slate-700">
                                    {{ $qLabel }}
                                </button>
                            @endforeach
                        </div>

                        <div class="flex items-center justify-between pt-2 border-t border-slate-200 gap-2">
                            <div class="text-xs">
                                <span class="text-slate-500 block text-[11px]">අයිතම එකතුව</span>
                                <strong class="text-base text-emerald-700">Rs {{ \App\Support\Decimal::format($this->entryLineTotal, 2) }}</strong>
                            </div>
                            <button id="pos-add-to-cart-btn"
                                    type="button"
                                    wire:click="addEntryToCart"
                                    wire:loading.attr="disabled"
                                    wire:target="addEntryToCart"
                                    class="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-4 py-2.5 text-xs font-bold text-white shadow-sm transition disabled:opacity-50">
                                + බිල්පතට එක් කරන්න (Enter)
                            </button>
                        </div>
                    </div>
                @endif
            @endif
        </section>

        <!-- RIGHT SECTION: Current Bill (Cart Always Visible + Fast Payment & Checkout) -->
        <aside class="lg:col-span-4 rounded-xl bg-white p-4 shadow-sm border border-slate-200 space-y-3.5">
            <div class="flex justify-between items-center border-b border-slate-100 pb-2.5">
                <h2 class="text-base font-bold text-slate-900">3. වත්මන් බිල්පත</h2>
                <span class="rounded bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">
                    අයිතම {{ count($cart) }}
                </span>
            </div>

            <!-- Cart Items (Always Visible, Editable & Scrollable) -->
            <div class="rounded-lg border border-slate-200 overflow-hidden">
                <div class="bg-slate-50 px-3 py-1.5 text-[11px] font-bold text-slate-600 border-b border-slate-200">
                    බිල්පතට එක් කළ අයිතම
                </div>
                @if(count($cart) > 0)
                    <div class="divide-y divide-slate-100 max-h-64 overflow-y-auto">
                        @foreach($cart as $key => $line)
                            <div class="p-2.5 space-y-2 hover:bg-slate-50/70">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="font-bold text-xs text-slate-900 truncate">
                                            {{ $line['product'] }} <span class="font-normal text-slate-400">{{ $line['unit'] ? '(' . $line['unit'] . ')' : '' }}</span>
                                        </p>
                                        <p class="text-[11px] text-slate-500 truncate">
                                            {{ $line['farmer'] }}
                                            @if($line['is_unweighed'] ?? false)
                                                · <span class="text-amber-700 font-semibold">නොමැන්න භාණ්ඩ</span>
                                            @else
                                                · #{{ $line['batch_id'] }}
                                                @if($line['available'] !== null)
                                                    · උපරිම {{ $line['available'] }}
                                                @endif
                                            @endif
                                        </p>
                                    </div>
                                    <button type="button"
                                            wire:click="removeBatch('{{ $key }}')"
                                            title="ඉවත් කරන්න"
                                            class="rounded p-1 text-rose-600 hover:bg-rose-50 hover:text-rose-800 text-xs font-bold shrink-0">
                                        ✕
                                    </button>
                                </div>

                                <div class="grid grid-cols-3 gap-2 items-end">
                                    <div>
                                        <label class="text-[10px] text-slate-500 block">ප්‍රමාණය</label>
                                        <input data-pos-cart-qty
                                               type="number" min="0.001"
                                               @if(!($line['is_unweighed'] ?? false) && $line['available'] !== null) max="{{ $line['available'] }}" @endif
                                               step="0.001"
                                               wire:model.live.debounce.300ms="cart.{{ $key }}.quantity"
                                               class="w-full rounded border border-slate-300 p-1 text-xs focus:border-emerald-500 focus:outline-none">
                                    </div>
                                    <div>
                                        <label class="text-[10px] text-slate-500 block">මිල (Rs)</label>
                                        @php
                                            $canEditPrice = ($line['is_unweighed'] ?? false) || auth()->user()?->can('override pos price');
                                        @endphp
                                        <input type="number" min="0.01" step="0.01"
                                               wire:model.live.debounce.300ms="cart.{{ $key }}.unit_price"
                                               @readonly(!$canEditPrice)
                                               class="w-full rounded border border-slate-300 p-1 text-xs focus:border-emerald-500 focus:outline-none {{ !$canEditPrice ? 'bg-slate-100 text-slate-600 cursor-not-allowed' : '' }}">
                                    </div>
                                    <div class="text-right pb-0.5">
                                        <span class="block text-[10px] text-slate-400">එකතුව</span>
                                        <span class="font-bold text-xs text-slate-900">
                                            Rs {{ \App\Support\Decimal::format(\App\Support\Decimal::mul(is_numeric($line['quantity'] ?? null) ? $line['quantity'] : '0', is_numeric($line['unit_price'] ?? null) ? $line['unit_price'] : '0', 2), 2) }}
                                        </span>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="p-6 text-center text-slate-400 text-xs">
                        බිල්පත හිස්ය. භාණ්ඩය, වෙළෙන්දා සහ ප්‍රමාණය තෝරා බිලට එක් කරන්න.
                    </div>
                @endif
            </div>

            <!-- Buyer & Payment Summary -->
            <div class="space-y-2.5">
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="block text-xs text-slate-600">ගැනුම්කරු {{ $paymentMethod === 'credit' || \App\Support\Decimal::gt($this->creditDue, '0.00', 2) ? '(ණයට දීම සඳහා අත්‍යවශ්‍යයි *)' : '(විකල්ප / Optional)' }}</label>
                        @can('manage customers')
                            <button type="button" wire:click="openQuickCustomerModal"
                                    class="text-[11px] font-bold text-emerald-700 hover:text-emerald-900 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded px-2 py-0.5 transition">
                                + එක් කරන්න
                            </button>
                        @endcan
                    </div>
                    @php
                        $wholesaleCustomers = $customers->where('customer_type', 'wholesale');
                        $retailCustomers = $customers->where('customer_type', '!=', 'wholesale');
                    @endphp
                    <select wire:model.live="customerId" class="w-full rounded border border-slate-300 p-1.5 text-xs focus:border-emerald-500 focus:outline-none">
                        <option value="">සාමාන්‍ය පාරිභෝගිකයා (Walk-in)</option>
                        @if($wholesaleCustomers->isNotEmpty())
                            <optgroup label="තොග ගන්න අය (Wholesale Buyers)">
                                @foreach($wholesaleCustomers as $c)
                                    <option value="{{ $c->id }}">[තොග] {{ $c->name }}{{ $c->phone ? ' (' . $c->phone . ')' : '' }}</option>
                                @endforeach
                            </optgroup>
                        @endif
                        @if($retailCustomers->isNotEmpty())
                            <optgroup label="සිල්ලර ගැනුම්කරුවන් (Retail)">
                                @foreach($retailCustomers as $c)
                                    <option value="{{ $c->id }}">{{ $c->name }}{{ $c->phone ? ' (' . $c->phone . ')' : '' }}</option>
                                @endforeach
                            </optgroup>
                        @endif
                    </select>
                    @if($this->selectedCustomer)
                        @php
                            $custBal = $this->selectedCustomer->balance;
                            $custLimit = \App\Support\Decimal::money($this->selectedCustomer->credit_limit);
                        @endphp
                        <div class="mt-1 rounded bg-slate-50 border border-slate-200 px-2.5 py-1 text-[11px] flex justify-between items-center text-slate-600">
                            <span>පවතින ණය: <strong class="{{ \App\Support\Decimal::gt($custBal, '0.00', 2) ? 'text-rose-600' : 'text-emerald-700' }}">Rs {{ \App\Support\Decimal::format($custBal, 2) }}</strong></span>
                            <span>සීමාව: <strong>{{ \App\Support\Decimal::gt($custLimit, '0.00', 2) ? 'Rs ' . \App\Support\Decimal::format($custLimit, 2) : 'සීමා නැත' }}</strong></span>
                        </div>
                    @endif
                    @error('customerId') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                </div>

                <div class="flex justify-between text-xs text-slate-600">
                    <span>උප එකතුව (Subtotal):</span>
                    <span class="font-medium">Rs {{ \App\Support\Decimal::format($this->subtotal, 2) }}</span>
                </div>

                <div class="flex justify-between items-center text-xs">
                    <span class="text-slate-600">වට්ටම (Rs):</span>
                    <input type="number" min="0" step="0.01" wire:model.live.debounce.300ms="discount"
                           class="w-28 rounded border border-slate-300 p-1 text-right text-xs focus:border-emerald-500 focus:outline-none">
                </div>
                @error('discount') <p class="text-xs text-rose-600 text-right">{{ $message }}</p> @enderror

                <div class="flex justify-between items-center text-base font-bold text-slate-900 border-t border-slate-200 pt-2">
                    <span>මුළු මුදල:</span>
                    <span class="text-emerald-700 text-lg">Rs {{ \App\Support\Decimal::format($this->total, 2) }}</span>
                </div>

                <div class="grid grid-cols-2 gap-2 text-xs pt-1">
                    <div>
                        <label class="block text-xs text-slate-600 mb-1">ගෙවීමේ ක්‍රමය</label>
                        <select id="pos-payment-method" wire:model.live="paymentMethod" class="w-full rounded border border-slate-300 p-1.5 text-sm focus:border-emerald-500 focus:outline-none">
                            <option value="cash">මුදල් (Cash)</option>
                            <option value="card">කාඩ් (Card)</option>
                            <option value="bank">බැංකු (Bank)</option>
                            <option value="cheque">චෙක්පත් (Cheque)</option>
                            <option value="credit">ණයට (Credit Sale)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs text-slate-600 mb-1">ලැබුණු මුදල (Rs) · F8</label>
                        <input id="pos-paid-amount" type="number" min="0" step="0.01" wire:model.live="paidAmount"
                               wire:keydown.enter.prevent="checkout"
                               class="w-full rounded border border-slate-300 p-1.5 text-sm font-semibold focus:border-emerald-500 focus:outline-none">
                    </div>
                </div>

                @if($paymentMethod === 'cash' && \App\Support\Decimal::gt($this->total, '0.00', 2))
                    <div class="flex flex-wrap gap-1.5">
                        <button type="button" wire:click="setQuickCash('exact')"
                                class="rounded border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-800">
                            නිවැරදි මුදල
                        </button>
                        @foreach(['500', '1000', '2000', '5000'] as $cashNote)
                            <button type="button" wire:click="setQuickCash('{{ $cashNote }}')"
                                    class="rounded border border-slate-200 bg-slate-50 hover:bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-700">
                                {{ $cashNote }}
                            </button>
                        @endforeach
                    </div>
                @endif

                @if($paymentMethod === 'credit' && is_numeric($paidAmount) && \App\Support\Decimal::gt($paidAmount, '0.00', 2))
                    <div class="text-xs">
                        <label class="block text-xs text-slate-600 mb-1">මූලික ගෙවීම් ක්‍රමය (Down-Payment Channel)</label>
                        <select wire:model="downPaymentMethod" class="w-full rounded border border-slate-300 p-1.5 text-sm focus:border-emerald-500 focus:outline-none">
                            <option value="cash">මුදල් (Cash)</option>
                            <option value="card">කාඩ් (Card)</option>
                            <option value="bank">බැංකු (Bank)</option>
                            <option value="cheque">චෙක්පත් (Cheque)</option>
                        </select>
                    </div>
                @endif

                @if(\App\Support\Decimal::gt($this->changeAmount, '0.00', 2))
                    <div class="flex justify-between text-xs bg-emerald-50 p-2 rounded border border-emerald-200 text-emerald-800 font-bold">
                        <span>ඉතිරි මුදල (Change):</span>
                        <span>Rs {{ \App\Support\Decimal::format($this->changeAmount, 2) }}</span>
                    </div>
                @endif

                @if(\App\Support\Decimal::gt($this->creditDue, '0.00', 2))
                    <div class="flex justify-between text-xs bg-amber-50 p-2 rounded border border-amber-300 text-amber-900 font-bold">
                        <span>ණයට දෙන මුදල (Credit Due):</span>
                        <span>Rs {{ \App\Support\Decimal::format($this->creditDue, 2) }}</span>
                    </div>
                @endif

                <button id="pos-checkout-btn"
                        type="button"
                        wire:click="checkout"
                        wire:loading.attr="disabled"
                        wire:target="checkout"
                        @disabled(count($cart) === 0 || $showReceiptModal || $showQuickCustomerModal)
                        class="w-full rounded-lg bg-emerald-700 hover:bg-emerald-600 py-3 font-bold text-white shadow-md transition disabled:opacity-40">
                    <span wire:loading.remove wire:target="checkout">බිල්පත සම්පූර්ණ කරන්න (F12)</span>
                    <span wire:loading wire:target="checkout">සකසමින් පවතී...</span>
                </button>
            </div>
        </aside>
    </div>

    <!-- Receipt Modal -->
    @if($showReceiptModal && $lastCompletedSale)
        <div class="print-modal-wrapper fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
            <div class="print-receipt-card w-full max-w-[360px] rounded-xl bg-white p-5 shadow-2xl space-y-4 max-h-[90vh] overflow-y-auto text-slate-950">
                @include('components.bill-receipt', [
                    'sale' => $lastCompletedSale,
                    'tenderedAmount' => $lastTenderedAmount,
                    'changeAmount' => $lastChangeAmount,
                ])

                <div class="no-print flex gap-2 pt-3 border-t border-slate-200">
                    <button type="button" onclick="window.print()" class="flex-1 rounded-lg bg-slate-800 hover:bg-slate-700 py-2.5 text-xs font-semibold text-white transition">
                        🖨️ මුද්‍රණය (Print)
                    </button>
                    <button id="pos-close-receipt-btn" type="button" wire:click="closeReceiptModal" class="flex-1 rounded-lg bg-emerald-600 hover:bg-emerald-500 py-2.5 text-xs font-semibold text-white transition">
                        නව බිල්පතක් (Esc)
                    </button>
                </div>
            </div>
        </div>
    @endif

    <!-- Quick Add Customer (Wholesale / Retail) Modal -->
    @if($showQuickCustomerModal)
        <div class="no-print fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl space-y-4">
                <div class="flex justify-between items-start border-b pb-3">
                    <div>
                        <h2 class="text-lg font-bold text-slate-900">නව ගැනුම්කරුවෙකු එක් කරන්න</h2>
                        <p class="text-xs text-slate-500">තොග ගන්න අය හෝ සිල්ලර ගැනුම්කරුවන් ඉක්මනින් ලියාපදිංචි කරන්න</p>
                    </div>
                    <button id="pos-close-quick-customer-btn" type="button" wire:click="closeQuickCustomerModal" class="text-slate-400 hover:text-slate-600">✕</button>
                </div>
                <form wire:submit.prevent="saveQuickCustomer" class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">වර්ගය (Buyer Type) *</label>
                        <select wire:model="newCustomerType" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                            <option value="wholesale">තොග ගන්න අය (Wholesale Buyer)</option>
                            <option value="retail">සිල්ලර ගැනුම්කරු (Retail Buyer)</option>
                        </select>
                        @error('newCustomerType') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">නම / ව්‍යාපාර නාමය *</label>
                        <input type="text" wire:model="newCustomerName" placeholder="උදා: කමල් තොග වෙළඳසැල" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none" required>
                        @error('newCustomerName') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">දුරකථන</label>
                            <input type="text" wire:model="newCustomerPhone" placeholder="077..." class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">ණය සීමාව (Rs, 0 = අසීමිත)</label>
                            <input type="number" step="0.01" min="0" wire:model="newCustomerCreditLimit" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none" required>
                            @error('newCustomerCreditLimit') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">ලිපිනය</label>
                        <input type="text" wire:model="newCustomerAddress" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                    </div>
                    <div class="flex justify-end gap-2 pt-3 border-t">
                        <button type="button" wire:click="closeQuickCustomerModal" class="rounded-lg border px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">අවලංගු කරන්න</button>
                        <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-4 py-2 text-xs font-semibold text-white disabled:opacity-50">
                            සුරකින්න සහ තෝරන්න
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- Smart POS Keyboard Shortcuts & Auto-Focus Controller -->
    <script>
        (function () {
            if (window.__smartPosBound) return;
            window.__smartPosBound = true;

            let productNavIdx = -1;
            let farmerNavIdx = -1;

            function focusEl(id, selectText = false) {
                setTimeout(() => {
                    const el = document.getElementById(id);
                    if (el) {
                        el.focus();
                        if (selectText && typeof el.select === 'function') {
                            el.select();
                        }
                    }
                }, 40);
            }

            function highlightList(selector, index) {
                const items = Array.from(document.querySelectorAll(selector));
                items.forEach((btn, idx) => {
                    if (idx === index) {
                        btn.classList.add('ring-2', 'ring-emerald-600');
                        btn.scrollIntoView({ block: 'nearest' });
                    } else {
                        btn.classList.remove('ring-2', 'ring-emerald-600');
                    }
                });
                return items;
            }

            window.addEventListener('pos-focus-search', () => {
                productNavIdx = -1;
                focusEl('pos-product-search', true);
            });
            window.addEventListener('pos-focus-farmer', () => {
                farmerNavIdx = -1;
                focusEl('pos-farmer-search', true);
            });
            window.addEventListener('pos-focus-qty', () => focusEl('pos-entry-qty', true));
            window.addEventListener('pos-focus-payment', () => focusEl('pos-paid-amount', true));

            document.addEventListener('keydown', function (e) {
                const root = document.getElementById('smart-pos-root');
                if (!root) return;

                const activeEl = document.activeElement;
                const inNumberOrSelect = activeEl && (
                    (activeEl.tagName === 'INPUT' && activeEl.type === 'number') ||
                    activeEl.tagName === 'SELECT'
                );

                if (e.key === 'F2') {
                    e.preventDefault();
                    productNavIdx = -1;
                    focusEl('pos-product-search', true);
                    return;
                }

                if (e.key === 'F3') {
                    e.preventDefault();
                    farmerNavIdx = -1;
                    if (document.getElementById('pos-farmer-search')) {
                        focusEl('pos-farmer-search', true);
                    } else {
                        const firstFarmer = document.querySelector('[data-pos-farmer]');
                        if (firstFarmer) firstFarmer.focus();
                    }
                    return;
                }

                if (e.key === 'F4') {
                    e.preventDefault();
                    if (document.getElementById('pos-entry-qty')) {
                        focusEl('pos-entry-qty', true);
                    } else {
                        const firstCartQty = document.querySelector('[data-pos-cart-qty]');
                        if (firstCartQty) {
                            firstCartQty.focus();
                            firstCartQty.select();
                        }
                    }
                    return;
                }

                if (e.key === 'F8') {
                    e.preventDefault();
                    focusEl('pos-paid-amount', true);
                    return;
                }

                if (e.key === 'F12') {
                    const btn = document.getElementById('pos-checkout-btn');
                    if (btn && !btn.disabled) {
                        e.preventDefault();
                        btn.click();
                    }
                    return;
                }

                if (e.key === 'Escape') {
                    const closeCust = document.getElementById('pos-close-quick-customer-btn');
                    const closeReceipt = document.getElementById('pos-close-receipt-btn');
                    const backFarmer = document.getElementById('pos-back-farmer-btn');
                    const backProduct = document.getElementById('pos-back-product-btn');
                    const clearSearch = document.getElementById('pos-clear-search-btn');

                    if (closeCust) { e.preventDefault(); closeCust.click(); return; }
                    if (closeReceipt) { e.preventDefault(); closeReceipt.click(); return; }
                    if (backFarmer) { e.preventDefault(); backFarmer.click(); return; }
                    if (backProduct) { e.preventDefault(); backProduct.click(); return; }
                    if (clearSearch) { e.preventDefault(); clearSearch.click(); return; }
                    return;
                }

                // Arrow-key navigation across Product Grid (when focused in product search or product card)
                const inProductZone = activeEl && (
                    activeEl.id === 'pos-product-search' ||
                    activeEl.hasAttribute('data-pos-product')
                );
                if (inProductZone && !inNumberOrSelect) {
                    const prodBtns = Array.from(document.querySelectorAll('[data-pos-product]'));
                    if (prodBtns.length > 0 && ['ArrowDown', 'ArrowRight', 'ArrowUp', 'ArrowLeft'].includes(e.key)) {
                        e.preventDefault();
                        const step = (e.key === 'ArrowDown' || e.key === 'ArrowRight') ? 1 : -1;
                        productNavIdx = (productNavIdx + step + prodBtns.length) % prodBtns.length;
                        highlightList('[data-pos-product]', productNavIdx);
                        return;
                    }
                    if (e.key === 'Enter' && prodBtns.length > 0) {
                        e.preventDefault();
                        const target = prodBtns[productNavIdx >= 0 && productNavIdx < prodBtns.length ? productNavIdx : 0];
                        if (target) {
                            productNavIdx = -1;
                            target.click();
                        }
                        return;
                    }
                }

                // Arrow-key navigation across Farmer List (when focused in farmer search or farmer card)
                const inFarmerZone = activeEl && (
                    activeEl.id === 'pos-farmer-search' ||
                    activeEl.hasAttribute('data-pos-farmer')
                );
                if (inFarmerZone && !inNumberOrSelect) {
                    const farmerBtns = Array.from(document.querySelectorAll('[data-pos-farmer]'));
                    if (farmerBtns.length > 0 && ['ArrowDown', 'ArrowUp'].includes(e.key)) {
                        e.preventDefault();
                        const step = e.key === 'ArrowDown' ? 1 : -1;
                        farmerNavIdx = (farmerNavIdx + step + farmerBtns.length) % farmerBtns.length;
                        highlightList('[data-pos-farmer]', farmerNavIdx);
                        return;
                    }
                    if (e.key === 'Enter' && farmerBtns.length > 0) {
                        e.preventDefault();
                        const target = farmerBtns[farmerNavIdx >= 0 && farmerNavIdx < farmerBtns.length ? farmerNavIdx : 0];
                        if (target) {
                            farmerNavIdx = -1;
                            target.click();
                        }
                    }
                }
            });
        })();
    </script>
</div>
