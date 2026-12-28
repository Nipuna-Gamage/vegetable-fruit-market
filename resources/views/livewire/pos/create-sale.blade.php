<div class="mx-auto grid max-w-7xl gap-6 xl:grid-cols-3">
    <!-- Left: Step-by-Step Product -> Farmer -> Batch -> Quantity Selection + Cart -->
    <section class="space-y-4 xl:col-span-2 {{ $showReceiptModal ? 'no-print' : '' }}">
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-2">
            <div>
                <h1 class="text-2xl font-bold text-slate-800">බිල්පත් දැමීම (POS)</h1>
                <p class="text-sm text-slate-500">1. භාණ්ඩය තෝරන්න → 2. වෙළෙන්දා තෝරන්න → 3. ප්‍රමාණය ඇතුළත් කර බිලට එක් කරන්න.</p>
            </div>
            <a href="{{ route('sales.index') }}" class="text-xs font-semibold text-emerald-600 hover:text-emerald-800 underline">
                පෙර බිල්පත් බලන්න
            </a>
        </div>

        @if (session()->has('success'))
            <div class="rounded-lg bg-emerald-50 border border-emerald-200 p-3 text-sm font-medium text-emerald-800">
                {{ session('success') }}
            </div>
        @endif

        @error('cart')
            <div class="rounded-lg bg-rose-50 border border-rose-200 p-3 text-xs font-medium text-rose-700">
                {{ $message }}
            </div>
        @enderror

        <!-- STEP 1: Search & Select Main Product Only (No farmer names here) -->
        <div class="relative">
            <input wire:model.live.debounce.200ms="search"
                   class="w-full rounded-xl border border-slate-300 bg-white p-3.5 pl-10 pr-10 text-sm shadow-sm focus:border-emerald-500 focus:outline-none"
                   placeholder="භාණ්ඩයේ නම හෝ SKU අනුව සොයන්න...">
            <span class="absolute left-3.5 top-3.5 text-slate-400">🔍</span>
            @if(trim($search) !== '')
                <button type="button" wire:click="clearSearch"
                        class="absolute right-3.5 top-3 rounded-md px-1.5 py-0.5 text-xs font-semibold text-slate-400 hover:bg-slate-100 hover:text-slate-700">
                    ✕
                </button>

                <div class="absolute left-0 right-0 top-full mt-1.5 z-30 max-h-80 overflow-y-auto rounded-xl border border-slate-200 bg-white p-2.5 shadow-2xl space-y-1.5">
                    @forelse($products as $product)
                        <button type="button" wire:click="selectProduct({{ $product->id }})"
                                class="w-full rounded-lg border border-slate-200 bg-white px-3.5 py-2.5 text-left hover:border-emerald-500 hover:bg-emerald-50/70 transition flex items-center justify-between gap-3">
                            <div>
                                <span class="font-bold text-slate-900 text-sm">{{ $product->name }}</span>
                                <span class="text-xs text-slate-500 ml-1">({{ $product->unit->symbol ?? '' }})</span>
                                @if($product->category)
                                    <span class="ml-2 inline-block rounded bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600">
                                        {{ $product->category->name }}
                                    </span>
                                @endif
                            </div>
                            <span class="text-xs font-semibold text-emerald-700 shrink-0">තෝරන්න →</span>
                        </button>
                    @empty
                        <div class="p-4 text-center text-xs text-slate-500">
                            "{{ $search }}" සඳහා භාණ්ඩ කිසිවක් හමු නොවීය.
                        </div>
                    @endforelse
                </div>
            @endif
        </div>

        <!-- STEP 2: Select Farmer / Supplier for Selected Product -->
        @if($selectedProduct && !$selectedFarmerId)
            <div class="rounded-xl bg-white shadow-sm border border-emerald-200 p-4 space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-100 pb-3">
                    <div>
                        <span class="text-xs font-semibold uppercase tracking-wide text-emerald-700">පියවර 2 · වෙළෙන්දා තෝරන්න</span>
                        <h2 class="text-lg font-bold text-slate-900">
                            තෝරාගත් භාණ්ඩය: {{ $selectedProduct->name }}
                            <span class="text-xs font-normal text-slate-500">({{ $selectedProduct->unit->symbol ?? '' }})</span>
                        </h2>
                    </div>
                    <button type="button" wire:click="clearSelectedProduct"
                            class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-700 self-start sm:self-auto">
                        ← ආපසු (වෙනත් භාණ්ඩයක්)
                    </button>
                </div>

                @if($farmerOptions->isNotEmpty())
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach($farmerOptions as $opt)
                            @php
                                $unitSym = $selectedProduct->unit->symbol ?? '';
                            @endphp
                            <button type="button" wire:click="selectFarmer({{ $opt['farmer']->id }})"
                                    class="rounded-xl border {{ $opt['has_unweighed'] && !$opt['has_weighed'] ? 'border-amber-300 bg-amber-50/40' : 'border-slate-200 bg-slate-50/50' }} p-3.5 text-left hover:border-emerald-500 hover:bg-emerald-50/60 transition flex flex-col justify-between gap-2">
                                <div class="flex items-start justify-between gap-2">
                                    <span class="font-bold text-sm text-slate-900">{{ $opt['farmer']->name }}</span>
                                    @if($opt['batch_count'] > 1)
                                        <span class="rounded bg-slate-200/80 px-1.5 py-0.5 text-[11px] font-semibold text-slate-700 shrink-0">
                                            Batch {{ $opt['batch_count'] }}
                                        </span>
                                    @endif
                                </div>
                                <div class="space-y-1 text-xs">
                                    <div class="flex justify-between gap-2">
                                        <span class="text-slate-500">පවතින තොගය:</span>
                                        @if($opt['has_weighed'] && $opt['has_unweighed'])
                                            <span class="font-bold text-slate-900">{{ $opt['total_available'] }} {{ $unitSym }} + නොමැන්න</span>
                                        @elseif($opt['has_unweighed'])
                                            <span class="font-bold text-amber-700">නොමැන්න තොග</span>
                                        @else
                                            <span class="font-bold text-slate-900">{{ $opt['total_available'] }} {{ $unitSym }}</span>
                                        @endif
                                    </div>
                                    <div class="flex justify-between gap-2">
                                        <span class="text-slate-500">විකුණුම් මිල:</span>
                                        <span class="font-bold text-emerald-700">
                                            @if(\App\Support\Decimal::gt($opt['min_price'], '0.00', 2))
                                                @if(\App\Support\Decimal::eq($opt['min_price'], $opt['max_price'], 2))
                                                    Rs {{ \App\Support\Decimal::format($opt['min_price'], 2) }}{{ $unitSym ? ' / ' . $unitSym : '' }}
                                                @else
                                                    Rs {{ \App\Support\Decimal::format($opt['min_price'], 2) }} – {{ \App\Support\Decimal::format($opt['max_price'], 2) }}
                                                @endif
                                            @else
                                                POS හි මිල යොදන්න
                                            @endif
                                        </span>
                                    </div>
                                </div>
                            </button>
                        @endforeach
                    </div>
                @else
                    <div class="rounded-lg bg-slate-50 border border-slate-200 p-6 text-center text-xs text-slate-500">
                        මෙම භාණ්ඩය සඳහා දැනට කිසිදු වෙළෙන්දෙකු සතුව තොග නොමැත.
                    </div>
                @endif
            </div>
        @endif

        <!-- STEP 3: Batch Selection (if multiple) + Enter Quantity & Add to Bill -->
        @if($selectedProduct && $selectedFarmerId && $selectedBatch)
            @php
                $unitSym = $selectedProduct->unit->symbol ?? '';
                $isBatchUnweighed = $selectedBatch->isUnweighed();
                $canEditEntryPrice = $isBatchUnweighed || auth()->user()?->can('override pos price');
            @endphp
            <div class="rounded-xl bg-white shadow-sm border border-emerald-300 p-4 space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-100 pb-3">
                    <div class="space-y-0.5">
                        <span class="text-xs font-semibold uppercase tracking-wide text-emerald-700">පියවර 3 · ප්‍රමාණය ඇතුළත් කර බිලට එක් කරන්න</span>
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                            <span>භාණ්ඩය: <strong class="text-slate-900">{{ $selectedProduct->name }}</strong></span>
                            <span>වෙළෙන්දා: <strong class="text-emerald-800">{{ $selectedBatch->farmer?->name }}</strong></span>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" wire:click="clearSelectedFarmer"
                                class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-700">
                            ← වෙනත් වෙළෙන්දෙකු
                        </button>
                        <button type="button" wire:click="clearSelectedProduct"
                                class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-700">
                            භාණ්ඩ වෙනස් කරන්න
                        </button>
                    </div>
                </div>

                @if($selectedFarmerBatches->count() > 1)
                    <div class="space-y-2">
                        <label class="block text-xs font-semibold text-slate-600">ලබාගත හැකි Batch එක තෝරන්න ({{ $selectedFarmerBatches->count() }}):</label>
                        <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach($selectedFarmerBatches as $b)
                                <button type="button" wire:click="selectBatch({{ $b->id }})"
                                        class="rounded-lg border p-2.5 text-left text-xs transition {{ (int)$selectedBatchId === (int)$b->id ? 'border-emerald-600 bg-emerald-50 ring-1 ring-emerald-500' : 'border-slate-200 bg-white hover:border-slate-300' }}">
                                    <div class="flex justify-between items-center font-bold text-slate-900">
                                        <span class="font-mono">Batch #{{ $b->id }}</span>
                                        <span class="text-emerald-700">
                                            {{ \App\Support\Decimal::gt($b->selling_price, '0.00', 2) ? 'Rs ' . \App\Support\Decimal::format($b->selling_price, 2) : 'POS හි මිල' }}
                                        </span>
                                    </div>
                                    <div class="mt-1 flex justify-between text-slate-500">
                                        <span>{{ $b->receiving?->received_at?->format('M d, h:i A') ?? '' }}</span>
                                        <span class="font-semibold text-slate-800">
                                            {{ $b->isOpenUnweighed() ? 'නොමැන්න තොග' : $b->remaining_quantity . ' ' . $unitSym }}
                                        </span>
                                    </div>
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="rounded-lg bg-slate-50 border border-slate-200 p-3.5 grid gap-3 sm:grid-cols-12 items-end">
                    <div class="sm:col-span-3 text-xs space-y-1">
                        <span class="block text-slate-500">Batch #{{ $selectedBatch->id }} · පවතින තොගය</span>
                        @if($isBatchUnweighed)
                            <span class="inline-block font-bold text-amber-700 text-sm">මුලින් නොමැන්න තොග</span>
                        @else
                            <span class="inline-block font-bold text-slate-900 text-base">{{ $selectedBatch->remaining_quantity }} {{ $unitSym }}</span>
                        @endif
                    </div>

                    <div class="sm:col-span-3">
                        <label class="block text-xs font-medium text-slate-700 mb-1">විකුණුම් මිල (Rs{{ $unitSym ? ' / ' . $unitSym : '' }})</label>
                        <input type="number" step="0.01" min="0.01"
                               wire:model.live.debounce.200ms="entryUnitPrice"
                               @readonly(!$canEditEntryPrice)
                               class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none {{ !$canEditEntryPrice ? 'bg-slate-100 text-slate-600 cursor-not-allowed' : 'bg-white' }}">
                        @error('entryUnitPrice') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div class="sm:col-span-3">
                        <label class="block text-xs font-medium text-slate-700 mb-1">විකුණුම් ප්‍රමාණය ({{ $unitSym ?: 'Qty' }}) *</label>
                        <input type="number" step="0.001" min="0.001"
                               @if(!$isBatchUnweighed) max="{{ $selectedBatch->remaining_quantity }}" @endif
                               wire:model.live.debounce.200ms="entryQuantity"
                               wire:keydown.enter.prevent="addEntryToCart"
                               class="w-full rounded-lg border border-slate-300 bg-white p-2 text-sm font-semibold focus:border-emerald-500 focus:outline-none">
                        @error('entryQuantity') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div class="sm:col-span-3 flex flex-col gap-1.5">
                        <div class="flex justify-between text-xs text-slate-600">
                            <span>එකතුව:</span>
                            <strong class="text-emerald-700 text-sm">Rs {{ \App\Support\Decimal::format($this->entryLineTotal, 2) }}</strong>
                        </div>
                        <button type="button" wire:click="addEntryToCart" wire:loading.attr="disabled"
                                class="w-full rounded-lg bg-emerald-600 hover:bg-emerald-500 py-2 px-3 text-xs font-bold text-white shadow-sm transition disabled:opacity-50">
                            + බිල්පතට එක් කරන්න
                        </button>
                    </div>
                </div>
            </div>
        @endif

        <!-- Cart Items Table (Below Selection / Search Area) -->
        <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
            <div class="flex justify-between items-center border-b border-slate-100 px-4 py-3 bg-slate-50/60">
                <h2 class="text-sm font-bold text-slate-800">බිල්පතට එක් කළ අයිතම</h2>
                <span class="rounded bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">
                    අයිතම {{ count($cart) }}
                </span>
            </div>

            @if(count($cart) > 0)
                <div class="divide-y divide-slate-100">
                    @foreach($cart as $key => $line)
                        <div class="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:bg-slate-50/50">
                            <div class="min-w-0 flex-1">
                                <p class="font-bold text-sm text-slate-900">{{ $line['product'] }} <span class="text-xs font-normal text-slate-400">{{ $line['unit'] ? '(' . $line['unit'] . ')' : '' }}</span></p>
                                <p class="text-xs text-slate-500">
                                    {{ $line['farmer'] }} · Batch #{{ $line['batch_id'] }}
                                    @if($line['is_unweighed'] ?? false)
                                        · <span class="font-semibold text-amber-700">මුලින් නොමැන්න තොග (මිල වෙනස් කළ හැක)</span>
                                    @else
                                        · උපරිම {{ $line['available'] }}
                                    @endif
                                </p>
                            </div>

                            <div class="flex flex-wrap sm:flex-nowrap items-end gap-2.5">
                                <div class="w-28">
                                    <label class="text-[11px] text-slate-500 block mb-0.5">ප්‍රමාණය</label>
                                    <input type="number" min="0.001"
                                           @if(!($line['is_unweighed'] ?? false) && $line['available'] !== null) max="{{ $line['available'] }}" @endif
                                           step="0.001"
                                           wire:model.live.debounce.300ms="cart.{{ $key }}.quantity"
                                           class="w-full rounded border border-slate-300 p-1.5 text-sm focus:border-emerald-500 focus:outline-none">
                                </div>
                                <div class="w-28">
                                    <label class="text-[11px] text-slate-500 block mb-0.5">මිල (Rs)</label>
                                    @php
                                        $canEditPrice = ($line['is_unweighed'] ?? false) || auth()->user()?->can('override pos price');
                                    @endphp
                                    <input type="number" min="0.01" step="0.01"
                                           wire:model.live.debounce.300ms="cart.{{ $key }}.unit_price"
                                           @readonly(!$canEditPrice)
                                           class="w-full rounded border border-slate-300 p-1.5 text-sm focus:border-emerald-500 focus:outline-none {{ !$canEditPrice ? 'bg-slate-100 text-slate-600 cursor-not-allowed' : '' }}">
                                </div>
                                <div class="w-28 text-right pb-1.5">
                                    <span class="block text-[11px] text-slate-400">එකතුව</span>
                                    <span class="font-bold text-sm text-slate-900">
                                        Rs {{ \App\Support\Decimal::format(\App\Support\Decimal::mul(is_numeric($line['quantity'] ?? null) ? $line['quantity'] : '0', is_numeric($line['unit_price'] ?? null) ? $line['unit_price'] : '0', 2), 2) }}
                                    </span>
                                </div>
                                <button type="button" wire:click="removeBatch('{{ $key }}')"
                                        title="ඉවත් කරන්න"
                                        class="mb-1 rounded-md p-1.5 text-rose-600 hover:bg-rose-50 hover:text-rose-800 text-xs font-bold transition">
                                    ✕
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="p-10 text-center text-slate-400 text-xs">
                    බිල්පත හිස්ය. ඉහත සෙවුම් කොටුවේ භාණ්ඩයේ නම හෝ SKU ටයිප් කර අදාළ Batch එක තෝරන්න.
                </div>
            @endif
        </div>
    </section>

    <!-- Right: Current Invoice Totals & Checkout Controls -->
    <aside class="h-fit rounded-xl bg-white p-5 shadow-sm border border-slate-200 space-y-4 {{ $showReceiptModal ? 'no-print' : '' }}">
        <div class="flex justify-between items-center border-b border-slate-100 pb-3">
            <h2 class="text-lg font-bold text-slate-900">වත්මන් බිල්පත</h2>
            <span class="rounded bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">
                අයිතම {{ count($cart) }}
            </span>
        </div>

        <!-- Summary & Checkout Controls -->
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
                <select wire:model.live="customerId" class="w-full rounded border border-slate-300 p-1.5 text-sm focus:border-emerald-500 focus:outline-none">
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
                    <div class="mt-1.5 rounded bg-slate-50 border border-slate-200 px-2.5 py-1.5 text-[11px] flex justify-between items-center text-slate-600">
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
                    <select wire:model.live="paymentMethod" class="w-full rounded border border-slate-300 p-1.5 text-sm focus:border-emerald-500 focus:outline-none">
                        <option value="cash">මුදල් (Cash)</option>
                        <option value="card">කාඩ් (Card)</option>
                        <option value="bank">බැංකු (Bank)</option>
                        <option value="cheque">චෙක්පත් (Cheque)</option>
                        <option value="credit">ණයට (Credit Sale)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs text-slate-600 mb-1">ලැබුණු මුදල (Rs)</label>
                    <input type="number" min="0" step="0.01" wire:model.live="paidAmount"
                           class="w-full rounded border border-slate-300 p-1.5 text-sm focus:border-emerald-500 focus:outline-none">
                </div>
            </div>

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

            <button id="pos-checkout-btn" wire:click="checkout" wire:loading.attr="disabled"
                    @disabled(count($cart) === 0 || $showReceiptModal || $showQuickCustomerModal)
                    class="w-full rounded-lg bg-emerald-700 hover:bg-emerald-600 py-3 font-bold text-white shadow-md transition disabled:opacity-40">
                <span wire:loading.remove>බිල්පත සම්පූර්ණ කරන්න (F12)</span>
                <span wire:loading>සකසමින් පවතී...</span>
            </button>
        </div>
    </aside>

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
                    <button type="button" wire:click="closeReceiptModal" class="flex-1 rounded-lg bg-emerald-600 hover:bg-emerald-500 py-2.5 text-xs font-semibold text-white transition">
                        නව බිල්පතක්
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
                    <button type="button" wire:click="closeQuickCustomerModal" class="text-slate-400 hover:text-slate-600">✕</button>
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

    <script>
        (function () {
            if (window.__posF12Bound) return;
            window.__posF12Bound = true;
            document.addEventListener('keydown', function (e) {
                if (e.key === 'F12') {
                    const btn = document.getElementById('pos-checkout-btn');
                    if (btn && !btn.disabled) {
                        e.preventDefault();
                        btn.click();
                    }
                }
            });
        })();
    </script>
</div>
