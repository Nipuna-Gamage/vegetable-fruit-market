<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">Market Dashboard</h1>
            <p class="text-sm text-slate-500">Vegetable & Fruit Wholesale & Retail daily operations overview</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('pos') }}" class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-emerald-500 transition">
                + Launch POS
            </a>
            <a href="{{ route('stock.receivings.create') }}" class="rounded-lg bg-slate-800 px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-slate-700 transition">
                + Receive Goods (GRN)
            </a>
        </div>
    </div>

    <!-- Quick Stats Cards -->
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <p class="text-xs font-medium uppercase text-slate-500">Today's Sales</p>
            <p class="mt-2 text-2xl font-bold text-emerald-700">Rs {{ number_format((float)$todaySales, 2) }}</p>
            <p class="text-xs text-slate-400 mt-1">{{ $todayInvoices }} completed transactions</p>
        </div>

        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <p class="text-xs font-medium uppercase text-slate-500">Today's Est. Gross Profit</p>
            <p class="mt-2 text-2xl font-bold text-slate-900">Rs {{ number_format((float)$todayGrossProfit, 2) }}</p>
            <p class="text-xs text-emerald-600 font-medium mt-1">Trading margin above cost</p>
        </div>

        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <p class="text-xs font-medium uppercase text-slate-500">Today's Operating Expenses</p>
            <p class="mt-2 text-2xl font-bold text-rose-600">Rs {{ number_format((float)$todayExpenses, 2) }}</p>
            <p class="text-xs text-slate-400 mt-1">Daily market costs</p>
        </div>

        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <p class="text-xs font-medium uppercase text-slate-500">Total Farmer Payables</p>
            <p class="mt-2 text-2xl font-bold text-amber-700">Rs {{ number_format((float)$totalFarmerBalance, 2) }}</p>
            <p class="text-xs text-slate-400 mt-1">{{ $activeFarmersCount }} active farmers</p>
        </div>
    </div>

    <!-- Main Dashboard Grid -->
    <div class="grid gap-6 lg:grid-cols-2">
        <!-- Low Stock Batches -->
        <section class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <div class="flex justify-between items-center mb-4">
                <h2 class="text-base font-bold text-slate-800">⚠️ Low Stock Batches (10 or less)</h2>
                <a href="{{ route('stock.receivings.create') }}" class="text-xs font-semibold text-emerald-600 hover:text-emerald-800">Receive More</a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 border-b text-slate-500 font-semibold uppercase">
                        <tr>
                            <th class="p-2.5">Batch #</th>
                            <th class="p-2.5">Product</th>
                            <th class="p-2.5">Farmer</th>
                            <th class="p-2.5 text-right">Remaining Stock</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($lowStockBatches as $batch)
                            <tr class="hover:bg-slate-50">
                                <td class="p-2.5 font-mono font-semibold">#{{ $batch->id }}</td>
                                <td class="p-2.5 font-medium text-slate-800">{{ $batch->product->name }}</td>
                                <td class="p-2.5 text-slate-600">{{ $batch->farmer->name }}</td>
                                <td class="p-2.5 text-right font-bold text-amber-600">
                                    {{ $batch->remaining_quantity }} {{ $batch->product->unit->symbol ?? '' }}
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="p-4 text-center text-slate-400">All active stock batches have adequate levels.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Recent Sales -->
        <section class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <div class="flex justify-between items-center mb-4">
                <h2 class="text-base font-bold text-slate-800">Recent Transactions</h2>
                <a href="{{ route('sales.index') }}" class="text-xs font-semibold text-emerald-600 hover:text-emerald-800">View All</a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 border-b text-slate-500 font-semibold uppercase">
                        <tr>
                            <th class="p-2.5">Invoice #</th>
                            <th class="p-2.5">Time</th>
                            <th class="p-2.5">Status</th>
                            <th class="p-2.5 text-right">Total Amount</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($recentSales as $sale)
                            <tr class="hover:bg-slate-50">
                                <td class="p-2.5 font-semibold text-slate-900 font-mono">{{ $sale->invoice_no }}</td>
                                <td class="p-2.5 text-slate-500">{{ $sale->sold_at->format('h:i A') }}</td>
                                <td class="p-2.5">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold {{ $sale->status === 'completed' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                                        {{ ucfirst($sale->status) }}
                                    </span>
                                </td>
                                <td class="p-2.5 text-right font-bold text-slate-900">Rs {{ number_format((float)$sale->total, 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="p-4 text-center text-slate-400">No transactions recorded yet today.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>
