<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">Market Analytics & Reports</h1>
            <p class="text-sm text-slate-500">Comprehensive sales, inventory valuation, farmer payouts, and system audit trail</p>
        </div>
        <button onclick="window.print()" class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 px-4 py-2 text-xs font-semibold text-slate-700 shadow-sm">
            🖨️ Print Report View
        </button>
    </div>

    <!-- Navigation Tabs -->
    <div class="flex border-b border-slate-200 gap-2 overflow-x-auto text-sm font-medium">
        <button wire:click="setTab('sales')" class="py-3 px-4 border-b-2 transition {{ $activeTab === 'sales' ? 'border-emerald-600 text-emerald-700 font-bold' : 'border-transparent text-slate-500 hover:text-slate-800' }}">
            📊 Sales & Revenue
        </button>
        <button wire:click="setTab('inventory')" class="py-3 px-4 border-b-2 transition {{ $activeTab === 'inventory' ? 'border-emerald-600 text-emerald-700 font-bold' : 'border-transparent text-slate-500 hover:text-slate-800' }}">
            📦 Stock & Valuation
        </button>
        <button wire:click="setTab('farmers')" class="py-3 px-4 border-b-2 transition {{ $activeTab === 'farmers' ? 'border-emerald-600 text-emerald-700 font-bold' : 'border-transparent text-slate-500 hover:text-slate-800' }}">
            🧑‍🌾 Farmer Settlements
        </button>
        <button wire:click="setTab('pnl')" class="py-3 px-4 border-b-2 transition {{ $activeTab === 'pnl' ? 'border-emerald-600 text-emerald-700 font-bold' : 'border-transparent text-slate-500 hover:text-slate-800' }}">
            💰 Profit & Loss
        </button>
        <button wire:click="setTab('audit')" class="py-3 px-4 border-b-2 transition {{ $activeTab === 'audit' ? 'border-emerald-600 text-emerald-700 font-bold' : 'border-transparent text-slate-500 hover:text-slate-800' }}">
            🛡️ Audit Trail Logs
        </button>
    </div>

    <!-- Date Range Picker for periodic tabs -->
    @if(in_array($activeTab, ['sales', 'pnl']))
        <div class="rounded-xl bg-white p-4 shadow-sm border border-slate-200 flex flex-wrap gap-4 items-center text-sm">
            <span class="font-semibold text-slate-700">Reporting Period:</span>
            <div class="flex items-center gap-2">
                <span>From:</span>
                <input type="date" wire:model.live="fromDate" class="rounded-lg border border-slate-300 px-2 py-1.5 text-xs">
                <span>To:</span>
                <input type="date" wire:model.live="toDate" class="rounded-lg border border-slate-300 px-2 py-1.5 text-xs">
            </div>
        </div>
    @endif

    <!-- TAB 1: SALES & REVENUE -->
    @if($activeTab === 'sales')
        <div class="space-y-6">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
                    <p class="text-xs font-medium uppercase text-slate-500">Gross Sales Revenue</p>
                    <p class="mt-2 text-2xl font-bold text-emerald-700">Rs {{ number_format($totalRevenue, 2) }}</p>
                    <p class="text-xs text-slate-400 mt-1">{{ $invoiceCount }} completed invoices</p>
                </div>
                <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
                    <p class="text-xs font-medium uppercase text-slate-500">Cost of Goods Sold (COGS)</p>
                    <p class="mt-2 text-2xl font-bold text-slate-900">Rs {{ number_format((float)$cogs, 2) }}</p>
                    <p class="text-xs text-slate-400 mt-1">Batch purchase cost base</p>
                </div>
                <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
                    <p class="text-xs font-medium uppercase text-slate-500">Gross Trade Profit</p>
                    <p class="mt-2 text-2xl font-bold text-emerald-700">Rs {{ number_format($grossProfit, 2) }}</p>
                    <p class="text-xs text-emerald-600 mt-1 font-semibold">{{ $profitMargin }}% Gross Margin</p>
                </div>
                <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
                    <p class="text-xs font-medium uppercase text-slate-500">Discounts Given</p>
                    <p class="mt-2 text-2xl font-bold text-rose-600">Rs {{ number_format($totalDiscounts, 2) }}</p>
                    <p class="text-xs text-slate-400 mt-1">Voided Sales: {{ $voidedSales->count() }}</p>
                </div>
            </div>

            <!-- Invoices breakdown -->
            <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
                <div class="p-4 border-b bg-slate-50">
                    <h2 class="text-sm font-bold text-slate-800">Invoices in Selected Period</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 border-b text-xs font-semibold uppercase text-slate-500">
                            <tr>
                                <th class="p-3">Invoice #</th>
                                <th class="p-3">Date</th>
                                <th class="p-3">Status</th>
                                <th class="p-3 text-right">Subtotal</th>
                                <th class="p-3 text-right">Discount</th>
                                <th class="p-3 text-right">Net Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($completedSales as $sale)
                                <tr class="hover:bg-slate-50">
                                    <td class="p-3 font-semibold text-slate-900">{{ $sale->invoice_no }}</td>
                                    <td class="p-3 text-slate-600">{{ $sale->sold_at->format('M d, Y h:i A') }}</td>
                                    <td class="p-3">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-emerald-100 text-emerald-800">
                                            Completed
                                        </span>
                                    </td>
                                    <td class="p-3 text-right">Rs {{ number_format((float)$sale->subtotal, 2) }}</td>
                                    <td class="p-3 text-right text-rose-600">Rs {{ number_format((float)$sale->discount, 2) }}</td>
                                    <td class="p-3 text-right font-bold text-slate-900">Rs {{ number_format((float)$sale->total, 2) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="p-6 text-center text-slate-500">No completed sales in this period.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    <!-- TAB 2: INVENTORY & VALUATION -->
    @if($activeTab === 'inventory')
        <div class="space-y-6">
            <div class="grid gap-4 sm:grid-cols-3">
                <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
                    <p class="text-xs font-medium uppercase text-slate-500">Total Stock Inventory (Cost Value)</p>
                    <p class="mt-2 text-2xl font-bold text-slate-900">Rs {{ number_format($stockCostValuation, 2) }}</p>
                    <p class="text-xs text-slate-400 mt-1">Capital invested in standing stock</p>
                </div>
                <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
                    <p class="text-xs font-medium uppercase text-slate-500">Total Stock Inventory (Retail Value)</p>
                    <p class="mt-2 text-2xl font-bold text-emerald-700">Rs {{ number_format($stockRetailValuation, 2) }}</p>
                    <p class="text-xs text-emerald-600 mt-1 font-semibold">Expected revenue upon full sale</p>
                </div>
                <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
                    <p class="text-xs font-medium uppercase text-slate-500">Projected Inventory Margin</p>
                    <p class="mt-2 text-2xl font-bold text-emerald-700">
                        Rs {{ number_format(max(0, $stockRetailValuation - $stockCostValuation), 2) }}
                    </p>
                    <p class="text-xs text-slate-400 mt-1">{{ count($lowStockBatches) }} batches low on stock</p>
                </div>
            </div>

            <!-- Batches table -->
            <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
                <div class="p-4 border-b bg-slate-50">
                    <h2 class="text-sm font-bold text-slate-800">Current Stock Batches Breakdown</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 border-b text-xs font-semibold uppercase text-slate-500">
                            <tr>
                                <th class="p-3">Batch ID</th>
                                <th class="p-3">Product</th>
                                <th class="p-3">Farmer</th>
                                <th class="p-3 text-right">Available Qty</th>
                                <th class="p-3 text-right">Cost Price</th>
                                <th class="p-3 text-right">Retail Price</th>
                                <th class="p-3 text-right">Stock Valuation</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($allBatches as $batch)
                                @php
                                    $rem = (float)$batch->remaining_quantity;
                                    $batchVal = $rem * (float)$batch->buying_price;
                                @endphp
                                <tr class="hover:bg-slate-50 {{ $rem <= 0 ? 'opacity-50 bg-slate-50' : '' }}">
                                    <td class="p-3 font-mono font-semibold">#{{ $batch->id }}</td>
                                    <td class="p-3 font-medium text-slate-900">{{ $batch->product->name }}</td>
                                    <td class="p-3 text-slate-600">{{ $batch->farmer->name }}</td>
                                    <td class="p-3 text-right font-bold {{ $rem <= 5 && $rem > 0 ? 'text-amber-600' : ($rem <= 0 ? 'text-slate-400' : 'text-emerald-700') }}">
                                        {{ $batch->remaining_quantity }} {{ $batch->product->unit->symbol }}
                                    </td>
                                    <td class="p-3 text-right">Rs {{ number_format((float)$batch->buying_price, 2) }}</td>
                                    <td class="p-3 text-right font-medium">Rs {{ number_format((float)$batch->selling_price, 2) }}</td>
                                    <td class="p-3 text-right font-bold text-slate-900">Rs {{ number_format($batchVal, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    <!-- TAB 3: FARMERS SETTLEMENTS -->
    @if($activeTab === 'farmers')
        <div class="space-y-6">
            <div class="grid gap-4 sm:grid-cols-3">
                <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
                    <p class="text-xs font-medium uppercase text-slate-500">Total Produce Delivered (All Time)</p>
                    <p class="mt-2 text-2xl font-bold text-slate-900">Rs {{ number_format($totalFarmerDelivered, 2) }}</p>
                </div>
                <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
                    <p class="text-xs font-medium uppercase text-slate-500">Total Payouts Made to Farmers</p>
                    <p class="mt-2 text-2xl font-bold text-emerald-700">Rs {{ number_format($totalFarmerPaid, 2) }}</p>
                </div>
                <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
                    <p class="text-xs font-medium uppercase text-slate-500">Net Outstanding Farmer Payables</p>
                    <p class="mt-2 text-2xl font-bold {{ $totalFarmerPayable > 0 ? 'text-rose-600' : 'text-slate-900' }}">
                        Rs {{ number_format($totalFarmerPayable, 2) }}
                    </p>
                </div>
            </div>

            <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 border-b text-xs font-semibold uppercase text-slate-500">
                            <tr>
                                <th class="p-3">Farmer Name</th>
                                <th class="p-3">Phone</th>
                                <th class="p-3 text-right">Total Goods Delivered</th>
                                <th class="p-3 text-right">Total Payments Made</th>
                                <th class="p-3 text-right">Outstanding Balance</th>
                                <th class="p-3 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($farmers as $f)
                                <tr class="hover:bg-slate-50">
                                    <td class="p-3 font-semibold text-slate-900">{{ $f->name }}</td>
                                    <td class="p-3 text-slate-600">{{ $f->phone ?? '-' }}</td>
                                    <td class="p-3 text-right">Rs {{ number_format($f->total_received, 2) }}</td>
                                    <td class="p-3 text-right text-emerald-700 font-medium">Rs {{ number_format($f->total_paid, 2) }}</td>
                                    <td class="p-3 text-right font-bold {{ $f->balance > 0 ? 'text-rose-600' : 'text-slate-900' }}">
                                        Rs {{ number_format($f->balance, 2) }}
                                    </td>
                                    <td class="p-3 text-right">
                                        <a href="{{ route('farmers.show', $f->id) }}" class="text-xs font-semibold text-emerald-600 hover:text-emerald-800 underline">
                                            View Statement
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    <!-- TAB 4: PROFIT & LOSS -->
    @if($activeTab === 'pnl')
        <div class="rounded-xl bg-white shadow-sm border border-slate-200 p-6 max-w-3xl mx-auto space-y-4">
            <h2 class="text-lg font-bold text-slate-900 border-b pb-3">Income & Operating Profit Statement</h2>
            <div class="space-y-3 text-sm">
                <div class="flex justify-between py-1">
                    <span class="text-slate-700 font-medium">Sales Revenue (Completed Invoices)</span>
                    <span class="font-bold text-slate-900">Rs {{ number_format($totalRevenue, 2) }}</span>
                </div>
                <div class="flex justify-between py-1 text-slate-600 pl-4">
                    <span>Less: Cost of Goods Sold (Purchase Cost of Produce)</span>
                    <span class="text-rose-600">- Rs {{ number_format((float)$cogs, 2) }}</span>
                </div>
                <div class="flex justify-between py-2 border-t border-b font-bold text-base bg-slate-50 px-3 rounded">
                    <span>Gross Profit</span>
                    <span class="text-emerald-700">Rs {{ number_format($grossProfit, 2) }}</span>
                </div>
                <div class="flex justify-between py-1 text-slate-600 pl-4">
                    <span>Less: Operating Expenses (Utilities, Logistics, Labor, Waste)</span>
                    <span class="text-rose-600">- Rs {{ number_format((float)$periodExpenses, 2) }}</span>
                </div>
                <div class="flex justify-between py-3 border-t-2 border-slate-900 font-bold text-lg bg-emerald-50 px-3 rounded">
                    <span class="text-slate-900">Net Operating Profit</span>
                    <span class="{{ $netOperatingProfit >= 0 ? 'text-emerald-700' : 'text-rose-600' }}">
                        Rs {{ number_format($netOperatingProfit, 2) }}
                    </span>
                </div>
            </div>
        </div>
    @endif

    <!-- TAB 5: AUDIT TRAIL LOGS -->
    @if($activeTab === 'audit')
        <div class="space-y-4">
            <div class="rounded-xl bg-white p-4 shadow-sm border border-slate-200 flex flex-wrap gap-4 items-center">
                <div class="flex-1 min-w-[200px]">
                    <input type="text" wire:model.live.debounce.300ms="auditSearch" placeholder="Search audit logs..."
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                </div>
                <div>
                    <select wire:model.live="auditAction" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                        <option value="">All Actions</option>
                        <option value="sale.created">Sale Created</option>
                        <option value="sale.voided">Sale Voided</option>
                        <option value="stock.received">Stock Received</option>
                        <option value="stock.adjusted">Stock Adjusted</option>
                        <option value="farmer.payment">Farmer Payment</option>
                        <option value="expense.created">Expense Created</option>
                    </select>
                </div>
            </div>

            <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 border-b text-xs font-semibold uppercase text-slate-500">
                        <tr>
                            <th class="p-3">Timestamp</th>
                            <th class="p-3">User</th>
                            <th class="p-3">Action</th>
                            <th class="p-3">Subject</th>
                            <th class="p-3">Audit Details</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($auditLogs as $log)
                            <tr class="hover:bg-slate-50">
                                <td class="p-3 text-slate-500 text-xs font-mono">{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
                                <td class="p-3 font-medium text-slate-800">{{ $log->user->name ?? 'System' }}</td>
                                <td class="p-3">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium
                                        {{ str_contains($log->action, 'void') ? 'bg-rose-100 text-rose-800' : 'bg-slate-100 text-slate-800' }}">
                                        {{ $log->action }}
                                    </span>
                                </td>
                                <td class="p-3 text-xs text-slate-500 font-mono">{{ class_basename($log->subject_type ?? '') }} #{{ $log->subject_id }}</td>
                                <td class="p-3 text-slate-700 text-xs">{{ $log->description }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-6 text-center text-slate-500">No audit logs found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
