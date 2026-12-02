<div class="mx-auto grid max-w-7xl gap-6 xl:grid-cols-3">
    <!-- Left: Product & Batch Selector -->
    <section class="space-y-4 xl:col-span-2 {{ $showReceiptModal ? 'no-print' : '' }}">
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-2">
            <div>
                <h1 class="text-2xl font-bold text-slate-800">බිල්පත් දැමීම (POS)</h1>
                <p class="text-sm text-slate-500">එක් එක් අයිතමය සඳහා නිවැරදි ගොවියාගේ Batch එක තෝරන්න.</p>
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

        <div class="relative">
            <input wire:model.live.debounce.250ms="search"
                   class="w-full rounded-xl border border-slate-300 bg-white p-3.5 pl-10 text-sm shadow-sm focus:border-emerald-500 focus:outline-none"
                   placeholder="භාණ්ඩයේ නම හෝ SKU අනුව සොයන්න...">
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
                        <span class="text-xs text-slate-500">Batch {{ $availableBatches->count() }} ක් ඇත</span>
                    </div>

                    @if($availableBatches->count() > 0)
                        <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach($availableBatches as $batch)
                                <button type="button" wire:click="addBatch({{ $batch->id }})"
                                        class="rounded-lg border border-slate-200 p-2.5 text-left hover:border-emerald-500 hover:bg-emerald-50/50 transition group">
                                    <div class="flex justify-between items-start">
                                        <span class="block font-semibold text-xs text-slate-800 group-hover:text-emerald-800">{{ $batch->farmer->name }}</span>
                                        <span class="font-mono text-xs text-slate-400 bg-slate-100 px-1.5 py-0.5 rounded">#{{ $batch->id }}</span>
                                    </div>
                                    <div class="mt-1 flex justify-between items-center text-xs">
                                        <span class="text-slate-500">තොගය: <strong class="text-slate-800">{{ $batch->remaining_quantity }}</strong></span>
                                        <span class="font-bold text-emerald-700">Rs {{ number_format((float)$batch->selling_price, 2) }}</span>
                                    </div>
                                </button>
                            @endforeach
                        </div>
                    @else
                        <p class="text-xs text-slate-400 italic">මෙම භාණ්ඩය සඳහා දැනට තොග නොමැත.</p>
                    @endif
                </div>
            @empty
                <div class="rounded-xl bg-white p-8 text-center text-slate-500 border border-slate-200">
                    "{{ $search }}" සඳහා භාණ්ඩ කිසිවක් හමු නොවීය.
                </div>
            @endforelse
        </div>
    </section>

    <!-- Right: Current Cart / Invoice -->
    <aside class="h-fit rounded-xl bg-white p-5 shadow-sm border border-slate-200 space-y-4 {{ $showReceiptModal ? 'no-print' : '' }}">
        <div class="flex justify-between items-center border-b border-slate-100 pb-3">
            <h2 class="text-lg font-bold text-slate-900">වත්මන් බිල්පත</h2>
            <span class="rounded bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">
                අයිතම {{ count($cart) }}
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
                            <p class="font-semibold text-sm text-slate-900">{{ $line['product'] }}</p>
                            <p class="text-xs text-slate-500">{{ $line['farmer'] }} · Batch #{{ $line['batch_id'] }}</p>
                        </div>
                        <button type="button" wire:click="removeBatch('{{ $key }}')" class="text-xs text-rose-600 hover:text-rose-800 font-medium">
                            ✕
                        </button>
                    </div>
                    <div class="grid grid-cols-2 gap-2 text-xs">
                        <div>
                            <label class="text-xs text-slate-500 block mb-0.5">ප්‍රමාණය (උපරිම {{ $line['available'] }})</label>
                            <input type="number" min="0.001" max="{{ $line['available'] }}" step="0.001"
                                   wire:model.live.debounce.300ms="cart.{{ $key }}.quantity"
                                   class="w-full rounded border border-slate-300 p-1.5 text-sm focus:border-emerald-500 focus:outline-none">
                        </div>
                        <div>
                            <label class="text-xs text-slate-500 block mb-0.5">මිල (Rs)</label>
                            <input type="number" min="0.01" step="0.01"
                                   wire:model.live.debounce.300ms="cart.{{ $key }}.unit_price"
                                   @readonly(!auth()->user()?->can('override pos price'))
                                   class="w-full rounded border border-slate-300 p-1.5 text-sm focus:border-emerald-500 focus:outline-none {{ !auth()->user()?->can('override pos price') ? 'bg-slate-100 text-slate-600 cursor-not-allowed' : '' }}">
                        </div>
                    </div>
                    <div class="text-right text-xs font-bold text-slate-800 pt-1 border-t border-slate-200/60">
                        එකතුව: Rs {{ \App\Support\Decimal::format(\App\Support\Decimal::mul(is_numeric($line['quantity'] ?? null) ? $line['quantity'] : '0', is_numeric($line['unit_price'] ?? null) ? $line['unit_price'] : '0', 2), 2) }}
                    </div>
                </div>
            @empty
                <div class="text-center py-6 text-slate-400 text-xs">
                    බිල්පත හිස්ය. අයිතම එක් කිරීමට ගොවි Batch එකක් මත ක්ලික් කරන්න.
                </div>
            @endforelse
        </div>

        <!-- Summary & Checkout Controls -->
        <div class="border-t border-slate-200 pt-3 space-y-2.5">
            <div>
                <label class="block text-xs text-slate-600 mb-1">ගැනුම්කරු {{ $paymentMethod === 'credit' || \App\Support\Decimal::gt($this->creditDue, '0.00', 2) ? '(ණයට දීම සඳහා අත්‍යවශ්‍යයි *)' : '(විකල්ප / Optional)' }}</label>
                <select wire:model.live="customerId" class="w-full rounded border border-slate-300 p-1.5 text-sm focus:border-emerald-500 focus:outline-none">
                    <option value="">සාමාන්‍ය පාරිභෝගිකයා (Walk-in)</option>
                    @foreach($customers as $c)
                        <option value="{{ $c->id }}">{{ $c->name }}{{ $c->phone ? ' (' . $c->phone . ')' : '' }}</option>
                    @endforeach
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

            <button wire:click="checkout" wire:loading.attr="disabled"
                    @disabled(count($cart) === 0)
                    class="w-full rounded-lg bg-emerald-700 hover:bg-emerald-600 py-3 font-bold text-white shadow-md transition disabled:opacity-40">
                <span wire:loading.remove>බිල්පත සම්පූර්ණ කරන්න (F12)</span>
                <span wire:loading>සකසමින් පවතී...</span>
            </button>
        </div>
    </aside>

    <!-- Receipt Modal -->
    @if($showReceiptModal && $lastCompletedSale)
        @php
            $firstMethod = $lastCompletedSale->payments->first()?->method;
            $paymentMethodLabel = match(true) {
                $firstMethod === null && \App\Support\Decimal::gt($lastCompletedSale->balance_amount, '0.00', 2) => 'ණයට (Credit Sale)',
                $firstMethod === 'cash' => 'මුදල් (Cash)',
                $firstMethod === 'card' => 'කාඩ් (Card)',
                $firstMethod === 'bank' => 'බැංකු (Bank)',
                $firstMethod === 'cheque' => 'චෙක්පත් (Cheque)',
                $firstMethod === 'credit' => 'ණයට (Credit Sale)',
                default => ucfirst((string) $firstMethod),
            };
            $tenderedDisplay = \App\Support\Decimal::gt($lastTenderedAmount, '0.00', 2) ? $lastTenderedAmount : $lastCompletedSale->paid_amount;
        @endphp
        <div class="print-modal-wrapper fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
            <div class="print-receipt-card w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl space-y-4 max-h-[90vh] overflow-y-auto text-slate-900">
                <!-- Receipt Store Header -->
                <div class="text-center border-b border-dashed border-slate-300 pb-3">
                    <div class="text-3xl mb-1">🥬</div>
                    <h2 class="font-extrabold text-lg tracking-tight text-slate-900">Market Manager</h2>
                    <p class="text-xs text-slate-500">එළවළු සහ පලතුරු වෙළඳපොළ</p>
                </div>

                <!-- Invoice Metadata -->
                <div class="text-xs space-y-1 border-b border-dashed border-slate-300 pb-3">
                    <div class="flex justify-between gap-2">
                        <span class="text-slate-500">බිල්පත් අංකය:</span>
                        <span class="font-mono font-semibold text-slate-900">{{ $lastCompletedSale->invoice_no }}</span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="text-slate-500">දිනය සහ වේලාව:</span>
                        <span class="text-slate-800">{{ $lastCompletedSale->sold_at->format('Y-m-d h:i A') }}</span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="text-slate-500">කැෂියර්:</span>
                        <span class="text-slate-800">{{ $lastCompletedSale->creator->name ?? auth()->user()?->name ?? 'Cashier' }}</span>
                    </div>
                    @if($lastCompletedSale->customer)
                    <div class="flex justify-between gap-2">
                        <span class="text-slate-500">ගැනුම්කරු:</span>
                        <span class="text-slate-800 font-medium">{{ $lastCompletedSale->customer->name }}</span>
                    </div>
                    @endif
                    <div class="flex justify-between gap-2">
                        <span class="text-slate-500">ගෙවීමේ ක්‍රමය:</span>
                        <span class="text-slate-800">{{ $paymentMethodLabel }}</span>
                    </div>
                </div>

                <!-- Receipt Items Table -->
                <div class="border-b border-dashed border-slate-300 pb-3">
                    <table class="w-full text-xs">
                        <thead>
                            <tr class="border-b border-slate-200 text-slate-500">
                                <th class="pb-1.5 text-left font-semibold">භාණ්ඩය</th>
                                <th class="pb-1.5 text-right font-semibold">ප්‍රමාණය</th>
                                <th class="pb-1.5 text-right font-semibold">මිල</th>
                                <th class="pb-1.5 text-right font-semibold">එකතුව</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($lastCompletedSale->items as $item)
                                <tr>
                                    <td class="py-1.5 pr-2 align-top">
                                        <span class="font-semibold text-slate-900 block">{{ $item->product->name }}</span>
                                        <span class="text-slate-400 text-[11px] block">
                                            {{ $item->batch->farmer->name ?? '' }} · #{{ $item->stock_receiving_item_id }}
                                        </span>
                                    </td>
                                    <td class="py-1.5 text-right align-top whitespace-nowrap font-mono">
                                        {{ rtrim(rtrim(number_format((float)$item->quantity, 3, '.', ''), '0'), '.') }} {{ $item->product->unit->symbol ?? '' }}
                                    </td>
                                    <td class="py-1.5 text-right align-top whitespace-nowrap font-mono">
                                        {{ number_format((float)$item->unit_price, 2) }}
                                    </td>
                                    <td class="py-1.5 text-right align-top whitespace-nowrap font-semibold font-mono text-slate-900">
                                        {{ number_format((float)$item->line_total, 2) }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <!-- Receipt Totals -->
                <div class="space-y-1.5 text-xs">
                    <div class="flex justify-between text-slate-600">
                        <span>උප එකතුව (Subtotal):</span>
                        <span class="font-mono">Rs {{ number_format((float)$lastCompletedSale->subtotal, 2) }}</span>
                    </div>
                    @if((float)$lastCompletedSale->discount > 0)
                        <div class="flex justify-between text-rose-600">
                            <span>වට්ටම (Discount):</span>
                            <span class="font-mono">- Rs {{ number_format((float)$lastCompletedSale->discount, 2) }}</span>
                        </div>
                    @endif
                    <div class="flex justify-between font-extrabold text-sm text-slate-900 border-t border-dashed border-slate-300 pt-2">
                        <span>මුළු මුදල (Total):</span>
                        <span class="font-mono">Rs {{ number_format((float)$lastCompletedSale->total, 2) }}</span>
                    </div>
                    <div class="flex justify-between text-slate-700">
                        <span>ලැබුණු මුදල (Paid):</span>
                        <span class="font-mono">Rs {{ \App\Support\Decimal::format($tenderedDisplay, 2) }}</span>
                    </div>
                    @if(\App\Support\Decimal::gt($lastChangeAmount, '0.00', 2))
                        <div class="flex justify-between font-bold text-emerald-700">
                            <span>ඉතිරි මුදල (Change):</span>
                            <span class="font-mono">Rs {{ \App\Support\Decimal::format($lastChangeAmount, 2) }}</span>
                        </div>
                    @endif
                    @if((float)$lastCompletedSale->balance_amount > 0)
                        <div class="flex justify-between font-bold text-rose-600">
                            <span>හිඟ මුදල (Balance):</span>
                            <span class="font-mono">Rs {{ number_format((float)$lastCompletedSale->balance_amount, 2) }}</span>
                        </div>
                    @endif
                </div>

                <!-- Receipt Footer -->
                <div class="text-center border-t border-dashed border-slate-300 pt-3 text-xs text-slate-500">
                    <p class="font-semibold text-slate-700">ස්තුතියි! නැවත පැමිණෙන්න!</p>
                    <p class="text-[11px] mt-0.5">Thank you for shopping with us.</p>
                </div>

                <div class="no-print flex gap-2 pt-2">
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
</div>
