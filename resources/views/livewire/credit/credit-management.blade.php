<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">ණය පොත — ණයට ගත් සහ ණයට දුන්</h1>
            <p class="text-sm text-slate-500">ගැනුම්කරුවන්ගෙන් ලැබිය යුතු ණය (Receivables) සහ ගොවීන්ට ගෙවිය යුතු ණය (Payables) කළමනාකරණය</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @can('manage pos')
            <a href="{{ route('pos', ['mode' => 'credit']) }}" class="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-4 py-2 text-xs font-bold text-white shadow-sm">
                + නව ණය විකුණුමක් (POS)
            </a>
            @endcan
            @can('manage stock')
            <a href="{{ route('stock.receivings.create', ['type' => 'credit']) }}" class="rounded-lg bg-slate-800 hover:bg-slate-700 px-4 py-2 text-xs font-bold text-white shadow-sm">
                + නව ණය ගැනීමක් (GRN)
            </a>
            @endcan
        </div>
    </div>

    @if (session()->has('success'))
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 p-4 text-sm font-medium text-emerald-800">
            {{ session('success') }}
        </div>
    @endif

    <!-- Summary Cards -->
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl bg-white p-5 shadow-sm border border-rose-200">
            <p class="text-xs font-medium text-slate-500">ණයට දුන් (ලැබිය යුතු මුදල)</p>
            <p class="mt-2 text-2xl font-bold text-rose-600">Rs {{ \App\Support\Decimal::format($totalReceivable, 2) }}</p>
            <p class="text-xs text-slate-400 mt-1">හිඟ බිල්පත් {{ $openCreditSales->count() }}</p>
        </div>

        <div class="rounded-xl bg-white p-5 shadow-sm border border-amber-200">
            <p class="text-xs font-medium text-slate-500">ණයට ගත් (ගොවීන්ට ගෙවිය යුතු)</p>
            <p class="mt-2 text-2xl font-bold text-amber-700">Rs {{ \App\Support\Decimal::format($totalPayable, 2) }}</p>
            <p class="text-xs text-slate-400 mt-1">ණය හිමි ගොවීන් {{ $farmersWithBalance->count() }}</p>
        </div>

        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <p class="text-xs font-medium text-slate-500">ණය ඇති ගැනුම්කරුවන්</p>
            <p class="mt-2 text-2xl font-bold text-slate-900">{{ $customersWithBalance->count() }}</p>
            <p class="text-xs text-slate-400 mt-1">සක්‍රීය ණය ගිණුම්</p>
        </div>

        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <p class="text-xs font-medium text-slate-500">ශුද්ධ ණය ශේෂය (Receivable - Payable)</p>
            @php $netCredit = \App\Support\Decimal::sub($totalReceivable, $totalPayable, 2); @endphp
            <p class="mt-2 text-2xl font-bold {{ \App\Support\Decimal::gte($netCredit, '0.00', 2) ? 'text-emerald-700' : 'text-amber-700' }}">
                Rs {{ \App\Support\Decimal::format($netCredit, 2) }}
            </p>
            <p class="text-xs text-slate-400 mt-1">ලැබිය යුතු හා ගෙවිය යුතු වෙනස</p>
        </div>
    </div>

    <!-- Tabs & Search -->
    <div class="rounded-xl bg-white p-4 shadow-sm border border-slate-200 flex flex-col sm:flex-row justify-between items-stretch sm:items-center gap-3">
        <div class="flex gap-2">
            <button wire:click="setTab('receivables')"
                    class="px-4 py-2 rounded-lg text-xs font-bold transition {{ $activeTab === 'receivables' ? 'bg-rose-600 text-white shadow' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                📤 ණයට දුන් විකුණුම් (Receivables)
            </button>
            <button wire:click="setTab('payables')"
                    class="px-4 py-2 rounded-lg text-xs font-bold transition {{ $activeTab === 'payables' ? 'bg-amber-600 text-white shadow' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                📥 ණයට ගත් තොග (Payables)
            </button>
        </div>

        <div class="sm:w-72">
            <input type="text" wire:model.live.debounce.300ms="search"
                   placeholder="නම, Invoice # හෝ GRN # සොයන්න..."
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs focus:border-emerald-500 focus:outline-none">
        </div>
    </div>

    <!-- TAB 1: RECEIVABLES (ණයට දුන්) -->
    @if($activeTab === 'receivables')
        <div class="grid gap-6 lg:grid-cols-2">
            <!-- Customers owing credit -->
            <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
                <div class="p-4 border-b bg-slate-50 flex justify-between items-center">
                    <h2 class="text-sm font-bold text-slate-800">ගැනුම්කරුවන්ගෙන් ලැබිය යුතු ණය</h2>
                    <a href="{{ route('customers.index') }}" class="text-xs font-semibold text-emerald-700 hover:underline">සියලු ගැනුම්කරුවන්</a>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 border-b text-slate-500 font-semibold">
                            <tr>
                                <th class="p-3">ගැනුම්කරු</th>
                                <th class="p-3 text-right">ණය සීමාව</th>
                                <th class="p-3 text-right">හිඟ ශේෂය</th>
                                <th class="p-3 text-right">ක්‍රියා</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($customersWithBalance as $customer)
                                <tr class="hover:bg-slate-50">
                                    <td class="p-3">
                                        <a href="{{ route('customers.show', $customer->id) }}" class="font-bold text-slate-900 hover:text-emerald-700">{{ $customer->name }}</a>
                                        @if($customer->phone)<p class="text-[11px] text-slate-400">{{ $customer->phone }}</p>@endif
                                    </td>
                                    <td class="p-3 text-right text-slate-600">
                                        {{ \App\Support\Decimal::gt($customer->credit_limit, '0.00', 2) ? 'Rs ' . \App\Support\Decimal::format($customer->credit_limit, 2) : 'සීමා නැත' }}
                                    </td>
                                    <td class="p-3 text-right font-bold text-rose-600">Rs {{ \App\Support\Decimal::format($customer->balance, 2) }}</td>
                                    <td class="p-3 text-right">
                                        @can('manage customers')
                                            <button wire:click="openCollectModal({{ $customer->id }})"
                                                    class="rounded-md bg-emerald-600 hover:bg-emerald-500 px-2.5 py-1 text-[11px] font-semibold text-white">
                                                💰 ණය ලබාගන්න
                                            </button>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="p-6 text-center text-slate-400">ලැබිය යුතු ණය ශේෂයන් නොමැත.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Open Credit Invoices -->
            <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
                <div class="p-4 border-b bg-slate-50 flex justify-between items-center">
                    <h2 class="text-sm font-bold text-slate-800">නොපියවූ ණය බිල්පත් (Open Credit Invoices)</h2>
                    <a href="{{ route('sales.index') }}" class="text-xs font-semibold text-emerald-700 hover:underline">සියලු බිල්පත්</a>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 border-b text-slate-500 font-semibold">
                            <tr>
                                <th class="p-3">Invoice # / දිනය</th>
                                <th class="p-3">ගැනුම්කරු</th>
                                <th class="p-3 text-right">මුළු මුදල / ගෙවූ</th>
                                <th class="p-3 text-right">හිඟ මුදල</th>
                                <th class="p-3 text-right">ක්‍රියා</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($openCreditSales as $sale)
                                <tr class="hover:bg-slate-50">
                                    <td class="p-3">
                                        <span class="font-mono font-bold text-slate-900 block">{{ $sale->invoice_no }}</span>
                                        <span class="text-[11px] text-slate-400">{{ $sale->sold_at->format('Y-m-d h:i A') }}</span>
                                    </td>
                                    <td class="p-3 text-slate-700 font-medium">{{ $sale->customer?->name ?? 'Walk-in' }}</td>
                                    <td class="p-3 text-right">
                                        <span class="block text-slate-900 font-semibold">Rs {{ \App\Support\Decimal::format($sale->total, 2) }}</span>
                                        <span class="block text-[11px] text-emerald-600">ගෙවූ: Rs {{ \App\Support\Decimal::format($sale->paid_amount, 2) }}</span>
                                    </td>
                                    <td class="p-3 text-right font-bold text-rose-600">Rs {{ \App\Support\Decimal::format($sale->balance_amount, 2) }}</td>
                                    <td class="p-3 text-right">
                                        @if($sale->customer_id)
                                            @can('manage customers')
                                                <button wire:click="openCollectModal({{ $sale->customer_id }}, {{ $sale->id }})"
                                                        class="rounded-md bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 px-2.5 py-1 text-[11px] font-semibold text-emerald-700">
                                                    පියවන්න
                                                </button>
                                            @endcan
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="p-6 text-center text-slate-400">හිඟ ණය බිල්පත් නොමැත.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    <!-- TAB 2: PAYABLES (ණයට ගත්) -->
    @if($activeTab === 'payables')
        <div class="grid gap-6 lg:grid-cols-2">
            <!-- Farmers owed -->
            <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
                <div class="p-4 border-b bg-slate-50 flex justify-between items-center">
                    <h2 class="text-sm font-bold text-slate-800">ගොවීන්ට ගෙවිය යුතු ණය (Farmer Payables)</h2>
                    <a href="{{ route('farmers.index') }}" class="text-xs font-semibold text-emerald-700 hover:underline">සියලු ගොවීන්</a>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 border-b text-slate-500 font-semibold">
                            <tr>
                                <th class="p-3">ගොවියා</th>
                                <th class="p-3 text-right">මුළු සැපයුම්</th>
                                <th class="p-3 text-right">ගෙවිය යුතු ශේෂය</th>
                                <th class="p-3 text-right">ක්‍රියා</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($farmersWithBalance as $farmer)
                                <tr class="hover:bg-slate-50">
                                    <td class="p-3">
                                        <a href="{{ route('farmers.show', $farmer->id) }}" class="font-bold text-slate-900 hover:text-emerald-700">{{ $farmer->name }}</a>
                                        @if($farmer->phone)<p class="text-[11px] text-slate-400">{{ $farmer->phone }}</p>@endif
                                    </td>
                                    <td class="p-3 text-right text-slate-600">Rs {{ \App\Support\Decimal::format($farmer->total_received, 2) }}</td>
                                    <td class="p-3 text-right font-bold text-amber-700">Rs {{ \App\Support\Decimal::format($farmer->balance, 2) }}</td>
                                    <td class="p-3 text-right">
                                        @can('manage farmer payments')
                                            <button wire:click="openPayFarmerModal({{ $farmer->id }})"
                                                    class="rounded-md bg-amber-600 hover:bg-amber-500 px-2.5 py-1 text-[11px] font-semibold text-white">
                                                💸 ණය ගෙවන්න
                                            </button>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="p-6 text-center text-slate-400">ගොවීන්ට ගෙවිය යුතු ණය ශේෂයන් නොමැත.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Credit GRNs -->
            <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
                <div class="p-4 border-b bg-slate-50 flex justify-between items-center">
                    <h2 class="text-sm font-bold text-slate-800">ණයට / අර්ධ ගෙවීමට ගත් තොග (Credit GRNs)</h2>
                    <a href="{{ route('stock.receivings') }}" class="text-xs font-semibold text-emerald-700 hover:underline">සියලු GRN</a>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 border-b text-slate-500 font-semibold">
                            <tr>
                                <th class="p-3">GRN # / දිනය</th>
                                <th class="p-3">ගොවියා</th>
                                <th class="p-3 text-right">මුළු වටිනාකම</th>
                                <th class="p-3 text-right">ගෙවූ / ණය</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($creditGrns as $grn)
                                @php
                                    $costVal = \App\Support\Decimal::gt($grn->total_cost ?? '0', '0.00', 2)
                                        ? $grn->total_cost
                                        : \App\Support\Decimal::sum($grn->items->map(fn ($i) => \App\Support\Decimal::mul($i->quantity_received, $i->buying_price, 2)), 2);
                                    $paidVal = \App\Support\Decimal::money($grn->paid_amount ?? '0');
                                    $balVal = \App\Support\Decimal::gt($grn->total_cost ?? '0', '0.00', 2)
                                        ? $grn->balance_amount
                                        : $costVal;
                                    $farmerNames = $grn->items->pluck('farmer.name')->filter()->unique()->implode(', ');
                                @endphp
                                <tr class="hover:bg-slate-50">
                                    <td class="p-3">
                                        <span class="font-mono font-bold text-slate-900 block">{{ $grn->reference_no }}</span>
                                        @if($grn->purchase_type === 'consignment')
                                            <span class="inline-block text-[10px] font-semibold text-purple-700 bg-purple-100 px-1.5 py-0.5 rounded my-0.5">පියවූ නොමැන්න</span>
                                        @endif
                                        <span class="text-[11px] text-slate-400 block">{{ $grn->received_at->format('Y-m-d h:i A') }}</span>
                                    </td>
                                    <td class="p-3 text-slate-700">{{ $farmerNames ?: '-' }}</td>
                                    <td class="p-3 text-right font-semibold text-slate-900">Rs {{ \App\Support\Decimal::format($costVal, 2) }}</td>
                                    <td class="p-3 text-right">
                                        <span class="block text-[11px] text-emerald-700">ගෙවූ: Rs {{ \App\Support\Decimal::format($paidVal, 2) }}</span>
                                        <span class="block font-bold text-amber-700">ණය: Rs {{ \App\Support\Decimal::format($balVal, 2) }}</span>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="p-6 text-center text-slate-400">ණයට ගත් GRN වාර්තා නොමැත.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    <!-- Collect Customer Credit Modal -->
    @if($showCollectModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl space-y-4">
                <div class="flex justify-between items-start border-b pb-3">
                    <h2 class="text-lg font-bold text-slate-900">ගැනුම්කරුගෙන් ණය ලබාගැනීම</h2>
                    <button wire:click="closeCollectModal" class="text-slate-400 hover:text-slate-600">✕</button>
                </div>
                <form wire:submit.prevent="submitCustomerPayment" class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">ගෙවන මුදල (Rs) *</label>
                        <input type="number" step="0.01" min="0.01" wire:model="collectAmount" class="w-full rounded-lg border border-slate-300 p-2 text-sm" required>
                        @error('collectAmount') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">ගෙවීමේ ක්‍රමය *</label>
                            <select wire:model="collectMethod" class="w-full rounded-lg border border-slate-300 p-2 text-sm">
                                <option value="cash">මුදල් (Cash)</option>
                                <option value="bank">බැංකු (Bank)</option>
                                <option value="card">කාඩ් (Card)</option>
                                <option value="cheque">චෙක්පත් (Cheque)</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">යොමු අංකය</label>
                            <input type="text" wire:model="collectReference" class="w-full rounded-lg border border-slate-300 p-2 text-sm" placeholder="Slip / Chq #">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">සටහන්</label>
                        <input type="text" wire:model="collectNotes" class="w-full rounded-lg border border-slate-300 p-2 text-sm">
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="closeCollectModal" class="rounded-lg border border-slate-300 px-4 py-2 text-xs font-semibold text-slate-700">අවලංගු කරන්න</button>
                        <button type="submit" class="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-4 py-2 text-xs font-semibold text-white">ගෙවීම සටහන් කරන්න</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- Pay Farmer Credit Modal -->
    @if($showPayFarmerModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl space-y-4">
                <div class="flex justify-between items-start border-b pb-3">
                    <h2 class="text-lg font-bold text-slate-900">ගොවියාට ණය ගෙවීම</h2>
                    <button wire:click="closePayFarmerModal" class="text-slate-400 hover:text-slate-600">✕</button>
                </div>
                <form wire:submit.prevent="submitFarmerPayment" class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">ගෙවන මුදල (Rs) *</label>
                        <input type="number" step="0.01" min="0.01" wire:model="payFarmerAmount" class="w-full rounded-lg border border-slate-300 p-2 text-sm" required>
                        @error('payFarmerAmount') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">ගෙවීමේ ක්‍රමය *</label>
                            <select wire:model="payFarmerMethod" class="w-full rounded-lg border border-slate-300 p-2 text-sm">
                                <option value="cash">මුදල් (Cash)</option>
                                <option value="bank">බැංකු (Bank)</option>
                                <option value="cheque">චෙක්පත් (Cheque)</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">යොමු අංකය</label>
                            <input type="text" wire:model="payFarmerReference" class="w-full rounded-lg border border-slate-300 p-2 text-sm" placeholder="Slip / Chq #">
                        </div>
                    </div>
                    @can('allow farmer advance')
                        <label class="flex items-center gap-2 text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-lg p-2">
                            <input type="checkbox" wire:model="payFarmerIsAdvance" class="rounded border-amber-400">
                            <span>අත්තිකාරම් ගෙවීමක් ලෙස (ශේෂය ඉක්මවා ගෙවීමට අවසර)</span>
                        </label>
                    @endcan
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">සටහන්</label>
                        <input type="text" wire:model="payFarmerNotes" class="w-full rounded-lg border border-slate-300 p-2 text-sm">
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="closePayFarmerModal" class="rounded-lg border border-slate-300 px-4 py-2 text-xs font-semibold text-slate-700">අවලංගු කරන්න</button>
                        <button type="submit" class="rounded-lg bg-amber-600 hover:bg-amber-500 px-4 py-2 text-xs font-semibold text-white">ගෙවීම සටහන් කරන්න</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
