<div class="mx-auto grid max-w-7xl gap-6 xl:grid-cols-3">
    <!-- Left: Product & Batch Selector -->
    <section class="space-y-4 xl:col-span-2">
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-2">
            <div>
                <h1 class="text-2xl font-bold text-slate-800">Point of Sale (POS)</h1>
                <p class="text-sm text-slate-500">Manual batch selection: click the exact farmer batch for each item line.</p>
            </div>
            <a href="{{ route('sales.index') }}" class="text-xs font-semibold text-emerald-600 hover:text-emerald-800 underline">
                View Past Invoices
            </a>
        </div>

        @if (session()->has('success'))
            <div class="rounded-lg bg-emerald-50 border border-emerald-200 p-3 text-sm font-medium text-emerald-800">
                {{ session('success') }}
            </div>
        @endif

        <div class="relative">
            <input wire:model.live.debounce.250ms="search"
                   class="w-full rounded-xl border border-slate-300 bg-white p-3.5 pl-10 text-sm shadow-sm focus:border-emerald-500 focus:outline-none"
                   placeholder="Search product by name or SKU...">
            <span class="absolute left-3.5 top-3.5 text-slate-400">🔍</span>
        </div>

        <div class="space-y-3">
            @forelse($products as $product)
                @php
                    $availableBatches = $product->batches->filter(fn($b) => (float)$b->remaining_quantity > 0);
                @endphp
                <div class="rounded-xl bg-white p-4 shadow-sm border border-slate-200">
                    <div class="flex justify-between items-center mb-2">
                        <h2 class="font-bold text-slate-800">{{ $product->name }} <span class="text-xs text-slate-400 font-normal">({{ $product->unit->symbol ?? '' }})</span></h2>
                        <span class="text-xs text-slate-500">{{ $availableBatches->count() }} batches available</span>
                    </div>

                    @if($availableBatches->count() > 0)
                        <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach($availableBatches as $batch)
                                <button type="button" wire:click="addBatch({{ $batch->id }})"
                                        class="rounded-lg border border-slate-200 p-2.5 text-left hover:border-emerald-500 hover:bg-emerald-50/50 transition group">
                                    <div class="flex justify-between items-start">
                                        <span class="block font-semibold text-xs text-slate-800 group-hover:text-emerald-800">{{ $batch->farmer->name }}</span>
                                        <span class="font-mono text-[10px] text-slate-400 bg-slate-100 px-1.5 py-0.5 rounded">#{{ $batch->id }}</span>
                                    </div>
                                    <div class="mt-1 flex justify-between items-center text-xs">
                                        <span class="text-slate-500">Stock: <strong class="text-slate-800">{{ $batch->remaining_quantity }}</strong></span>
                                        <span class="font-bold text-emerald-700">Rs {{ number_format((float)$batch->selling_price, 2) }}</span>
                                    </div>
                                </button>
                            @endforeach
                        </div>
                    @else
                        <p class="text-xs text-slate-400 italic">No batches currently in stock for this product.</p>
                    @endif
                </div>
            @empty
                <div class="rounded-xl bg-white p-8 text-center text-slate-500 border border-slate-200">
                    No products found matching "{{ $search }}".
                </div>
            @endforelse
        </div>
    </section>

    <!-- Right: Current Cart / Invoice -->
    <aside class="h-fit rounded-xl bg-white p-5 shadow-sm border border-slate-200 space-y-4">
        <div class="flex justify-between items-center border-b border-slate-100 pb-3">
            <h2 class="text-lg font-bold text-slate-900">Current Invoice</h2>
            <span class="rounded bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">
                {{ count($cart) }} Lines
            </span>
        </div>

        @error('cart')
            <div class="rounded-lg bg-rose-50 border border-rose-200 p-2 text-xs font-medium text-rose-700">
                {{ $message }}
            </div>
        @enderror

        <!-- Cart Items List -->
        <div class="space-y-3 max-h-80 overflow-y-auto pr-1">
            @forelse($cart as $key => $line)
                <div class="rounded-lg border border-slate-100 bg-slate-50/60 p-3 space-y-2">
                    <div class="flex justify-between items-start">
                        <div>
                            <p class="font-semibold text-xs text-slate-900">{{ $line['product'] }}</p>
                            <p class="text-[11px] text-slate-500">{{ $line['farmer'] }} · Batch #{{ $line['batch_id'] }}</p>
                        </div>
                        <button type="button" wire:click="removeBatch('{{ $key }}')" class="text-xs text-rose-600 hover:text-rose-800 font-medium">
                            ✕
                        </button>
                    </div>
                    <div class="grid grid-cols-2 gap-2 text-xs">
                        <div>
                            <label class="text-[10px] text-slate-500 block mb-0.5">Quantity (max {{ $line['available'] }})</label>
                            <input type="number" min="0.001" max="{{ $line['available'] }}" step="0.001"
                                   wire:model.live.debounce.300ms="cart.{{ $key }}.quantity"
                                   class="w-full rounded border border-slate-300 p-1.5 text-xs focus:border-emerald-500 focus:outline-none">
                        </div>
                        <div>
                            <label class="text-[10px] text-slate-500 block mb-0.5">Price (Rs)</label>
                            <input type="number" min="0.01" step="0.01"
                                   wire:model.live.debounce.300ms="cart.{{ $key }}.unit_price"
                                   class="w-full rounded border border-slate-300 p-1.5 text-xs focus:border-emerald-500 focus:outline-none">
                        </div>
                    </div>
                    <div class="text-right text-xs font-bold text-slate-800 pt-1 border-t border-slate-200/60">
                        Line Total: Rs {{ number_format((float)$line['quantity'] * (float)$line['unit_price'], 2) }}
                    </div>
                </div>
            @empty
                <div class="text-center py-6 text-slate-400 text-xs">
                    Cart is empty. Click an available farmer batch to add items.
                </div>
            @endforelse
        </div>

        <!-- Summary & Checkout Controls -->
        <div class="border-t border-slate-200 pt-3 space-y-2.5">
            <div class="flex justify-between text-xs text-slate-600">
                <span>Subtotal:</span>
                <span class="font-medium">Rs {{ number_format($this->subtotal, 2) }}</span>
            </div>
            <div class="flex justify-between items-center text-xs">
                <span class="text-slate-600">Discount (Rs):</span>
                <input type="number" min="0" step="0.01" wire:model.live.debounce.300ms="discount"
                       class="w-28 rounded border border-slate-300 p-1 text-right text-xs focus:border-emerald-500 focus:outline-none">
            </div>
            @error('discount') <p class="text-xs text-rose-600 text-right">{{ $message }}</p> @enderror

            <div class="flex justify-between items-center text-base font-bold text-slate-900 border-t border-slate-200 pt-2">
                <span>Total Amount:</span>
                <span class="text-emerald-700 text-lg">Rs {{ number_format($this->total, 2) }}</span>
            </div>

            <div class="grid grid-cols-2 gap-2 text-xs pt-1">
                <div>
                    <label class="block text-[11px] text-slate-600 mb-1">Payment Method</label>
                    <select wire:model="paymentMethod" class="w-full rounded border border-slate-300 p-1.5 text-xs focus:border-emerald-500 focus:outline-none">
                        <option value="cash">Cash</option>
                        <option value="card">Card</option>
                        <option value="bank">Bank</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] text-slate-600 mb-1">Cash Received (Rs)</label>
                    <input type="number" min="0" step="0.01" wire:model.live="paidAmount"
                           class="w-full rounded border border-slate-300 p-1.5 text-xs focus:border-emerald-500 focus:outline-none">
                </div>
            </div>

            @if($this->changeAmount > 0)
                <div class="flex justify-between text-xs bg-emerald-50 p-2 rounded border border-emerald-200 text-emerald-800 font-bold">
                    <span>Change Due:</span>
                    <span>Rs {{ number_format($this->changeAmount, 2) }}</span>
                </div>
            @endif

            <button wire:click="checkout" wire:loading.attr="disabled"
                    @disabled(count($cart) === 0)
                    class="w-full rounded-lg bg-emerald-700 hover:bg-emerald-600 py-3 font-bold text-white shadow-md transition disabled:opacity-40">
                <span wire:loading.remove>Complete Checkout (F12)</span>
                <span wire:loading>Processing Stock Lock...</span>
            </button>
        </div>
    </aside>

    <!-- Receipt Modal -->
    @if($showReceiptModal && $lastCompletedSale)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
            <div class="w-full max-w-sm rounded-2xl bg-white p-6 shadow-2xl space-y-4">
                <div class="text-center border-b pb-3">
                    <div class="text-3xl mb-1">🥬</div>
                    <h2 class="font-bold text-lg text-slate-900">{{ config('app.name', 'Market Manager') }}</h2>
                    <p class="text-xs text-slate-500">Invoice: {{ $lastCompletedSale->invoice_no }}</p>
                    <p class="text-xs text-slate-400">{{ $lastCompletedSale->sold_at->format('M d, Y h:i A') }}</p>
                </div>

                <div class="space-y-1 text-xs border-b pb-3">
                    @foreach($lastCompletedSale->items as $item)
                        <div class="flex justify-between">
                            <div>
                                <span class="font-medium">{{ $item->product->name }}</span>
                                <span class="text-slate-400 block text-[10px]">Batch #{{ $item->stock_receiving_item_id }} ({{ $item->batch->farmer->name ?? '' }})</span>
                            </div>
                            <div class="text-right">
                                <span>{{ $item->quantity }} x {{ number_format((float)$item->unit_price, 2) }}</span>
                                <span class="block font-semibold">Rs {{ number_format((float)$item->line_total, 2) }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="space-y-1 text-xs text-right">
                    <div class="flex justify-between text-slate-500"><span>Subtotal:</span><span>Rs {{ number_format((float)$lastCompletedSale->subtotal, 2) }}</span></div>
                    @if((float)$lastCompletedSale->discount > 0)
                        <div class="flex justify-between text-rose-600"><span>Discount:</span><span>- Rs {{ number_format((float)$lastCompletedSale->discount, 2) }}</span></div>
                    @endif
                    <div class="flex justify-between font-bold text-sm text-slate-900 border-t pt-1">
                        <span>Total Paid:</span><span>Rs {{ number_format((float)$lastCompletedSale->paid_amount, 2) }}</span>
                    </div>
                </div>

                <div class="flex gap-2 pt-2">
                    <button onclick="window.print()" class="flex-1 rounded-lg bg-slate-100 hover:bg-slate-200 py-2 text-xs font-semibold text-slate-700">
                        Print Receipt
                    </button>
                    <button wire:click="closeReceiptModal" class="flex-1 rounded-lg bg-emerald-600 hover:bg-emerald-500 py-2 text-xs font-semibold text-white">
                        New Sale
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
