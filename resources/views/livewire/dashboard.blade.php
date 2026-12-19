<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">මුල් පිටුව (Dashboard)</h1>
            <p class="text-sm text-slate-500">එළවළු සහ පලතුරු වෙළඳපොළේ දෛනික කටයුතු සාරාංශය</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @can('manage pos')
            <a href="{{ route('pos') }}" class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-emerald-500 transition">
                + POS බිල්පත්
            </a>
            @endcan
            @can('manage stock')
            <a href="{{ route('stock.receivings.create', ['mode' => 'unweighed']) }}" class="rounded-lg bg-amber-600 px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-amber-500 transition">
                + නොමැන්න තොග
            </a>
            <a href="{{ route('stock.receivings.create') }}" class="rounded-lg bg-slate-800 px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-slate-700 transition">
                + තොග ලබාගන්න (GRN)
            </a>
            @endcan
        </div>
    </div>

    <!-- Quick Stats Cards -->
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <p class="text-xs font-medium text-slate-500">අද විකුණුම්</p>
            <p class="mt-2 text-2xl font-bold text-emerald-700">Rs {{ \App\Support\Decimal::format($todaySales, 2) }}</p>
            <p class="text-xs text-slate-400 mt-1">සම්පූර්ණ බිල්පත් {{ $todayInvoices }}</p>
        </div>

        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <p class="text-xs font-medium text-slate-500">අද දළ ලාභය (Est.)</p>
            <p class="mt-2 text-2xl font-bold text-slate-900">Rs {{ \App\Support\Decimal::format($todayGrossProfit, 2) }}</p>
            @if(\App\Support\Decimal::gt($todayPendingConsignmentRevenue ?? '0', '0.00', 2))
                <p class="text-[11px] text-amber-700 font-medium mt-1">නොපියවූ නොමැන්න විකුණුම් Rs {{ \App\Support\Decimal::format($todayPendingConsignmentRevenue, 2) }} ඇතුළත්ය</p>
            @else
                <p class="text-xs text-emerald-600 font-medium mt-1">විකුණුම් හා ගැනුම් වෙනස</p>
            @endif
        </div>

        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <p class="text-xs font-medium text-slate-500">අද වියදම්</p>
            <p class="mt-2 text-2xl font-bold text-rose-600">Rs {{ \App\Support\Decimal::format($todayExpenses, 2) }}</p>
            <p class="text-xs text-slate-400 mt-1">දෛනික මෙහෙයුම් වියදම්</p>
        </div>

        <a href="{{ route('credits.index', ['tab' => 'receivables']) }}" class="block rounded-xl bg-white p-5 shadow-sm border border-rose-200 hover:border-rose-400 transition">
            <p class="text-xs font-medium text-slate-500">ලැබිය යුතු ණය (ණයට දුන්)</p>
            <p class="mt-2 text-2xl font-bold text-rose-600">Rs {{ \App\Support\Decimal::format($totalCustomerReceivable, 2) }}</p>
            <p class="text-xs text-slate-400 mt-1">ණය ඇති ගැනුම්කරුවන් {{ $creditCustomersCount }}</p>
        </a>

        <a href="{{ route('credits.index', ['tab' => 'payables']) }}" class="block rounded-xl bg-white p-5 shadow-sm border border-amber-200 hover:border-amber-400 transition">
            <p class="text-xs font-medium text-slate-500">ගෙවිය යුතු ණය (ණයට ගත්)</p>
            <p class="mt-2 text-2xl font-bold text-amber-700">Rs {{ \App\Support\Decimal::format($totalFarmerBalance, 2) }}</p>
            <p class="text-xs text-slate-400 mt-1">සක්‍රීය ගොවීන් {{ $activeFarmersCount }}</p>
        </a>
    </div>

    <!-- Main Dashboard Grid -->
    <div class="grid gap-6 lg:grid-cols-2">
        <!-- Low Stock Batches -->
        <section class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <div class="flex justify-between items-center mb-4">
                <h2 class="text-base font-bold text-slate-800">⚠️ අඩු තොග ඇති Batch (10 හෝ ඊට අඩු)</h2>
                <a href="{{ route('stock.receivings.create') }}" class="text-xs font-semibold text-emerald-600 hover:text-emerald-800">තව ලබාගන්න</a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 border-b text-slate-500 font-semibold">
                        <tr>
                            <th class="p-2.5">Batch #</th>
                            <th class="p-2.5">භාණ්ඩය</th>
                            <th class="p-2.5">ගොවියා</th>
                            <th class="p-2.5 text-right">ඉතිරි තොගය</th>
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
                            <tr><td colspan="4" class="p-4 text-center text-slate-400">සියලුම සක්‍රීය තොග ප්‍රමාණවත් මට්ටමේ පවතී.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Recent Sales -->
        <section class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <div class="flex justify-between items-center mb-4">
                <h2 class="text-base font-bold text-slate-800">මෑත කාලීන විකුණුම්</h2>
                <a href="{{ route('sales.index') }}" class="text-xs font-semibold text-emerald-600 hover:text-emerald-800">සියල්ල බලන්න</a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 border-b text-slate-500 font-semibold">
                        <tr>
                            <th class="p-2.5">Invoice #</th>
                            <th class="p-2.5">වේලාව</th>
                            <th class="p-2.5">තත්ත්වය</th>
                            <th class="p-2.5 text-right">මුළු මුදල</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($recentSales as $sale)
                            <tr class="hover:bg-slate-50">
                                <td class="p-2.5 font-semibold text-slate-900 font-mono">{{ $sale->invoice_no }}</td>
                                <td class="p-2.5 text-slate-500">{{ $sale->sold_at->format('h:i A') }}</td>
                                <td class="p-2.5">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold {{ $sale->status === 'completed' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                                        {{ $sale->status === 'completed' ? 'සම්පූර්ණයි' : 'අවලංගුයි' }}
                                    </span>
                                </td>
                                <td class="p-2.5 text-right font-bold text-slate-900">Rs {{ number_format((float)$sale->total, 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="p-4 text-center text-slate-400">අද දින තවමත් ගනුදෙනු සටහන් වී නොමැත.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    @can('manage stock')
    <!-- Open Unweighed Consignments -->
    <section class="rounded-xl bg-white p-5 shadow-sm border border-amber-200">
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-2 mb-4">
            <div>
                <h2 class="text-base font-bold text-slate-800">🧺 විකිණෙමින් පවතින නොමැන්න තොග (Open Consignments: {{ $openConsignmentsCount }})</h2>
                <p class="text-xs text-slate-500">වෙළෙන්දෝ ගෙනා තොග විකුණා අවසන් වූ පසු ගණනය කර පියවීමට පිවිසෙන්න</p>
            </div>
            <a href="{{ route('stock.consignments') }}" class="text-xs font-semibold text-amber-700 hover:text-amber-900 underline">
                පියවීම් පිටුවට යන්න →
            </a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 border-b text-slate-500 font-semibold">
                    <tr>
                        <th class="p-2.5">Batch #</th>
                        <th class="p-2.5">වෙළෙන්දා</th>
                        <th class="p-2.5">භාණ්ඩය</th>
                        <th class="p-2.5 text-right">මෙතෙක් විකුණූ ප්‍රමාණය</th>
                        <th class="p-2.5 text-right">මෙතෙක් විකුණුම් එකතුව</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($openConsignments as $cb)
                        @php
                            $cItems = $cb->saleItems->filter(fn ($si) => $si->sale && $si->sale->status === 'completed');
                            $cQty = \App\Support\Decimal::sum($cItems->pluck('quantity'), 3);
                            $cGross = \App\Support\Decimal::sum($cItems->pluck('line_total'), 2);
                        @endphp
                        <tr class="hover:bg-amber-50/40">
                            <td class="p-2.5 font-mono font-semibold">#{{ $cb->id }}</td>
                            <td class="p-2.5 font-medium text-slate-800">{{ $cb->farmer?->name }}</td>
                            <td class="p-2.5 text-slate-700">{{ $cb->product?->name }}</td>
                            <td class="p-2.5 text-right font-semibold">{{ $cQty }} {{ $cb->product?->unit?->symbol ?? '' }}</td>
                            <td class="p-2.5 text-right font-bold text-emerald-700">Rs {{ \App\Support\Decimal::format($cGross, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="p-4 text-center text-slate-400">දැනට විවෘත නොමැන්න තොග කිසිවක් නොමැත.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    @endcan
</div>
