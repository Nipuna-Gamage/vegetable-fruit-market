<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">මුල් පිටුව (Dashboard)</h1>
            <p class="text-sm text-slate-500">එළවළු සහ පලතුරු වෙළඳපොළේ දෛනික කටයුතු සාරාංශය</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @can('manage pos')
            <a href="{{ route('pos') }}" class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-emerald-500 transition">
                + බිල්පත් / POS
            </a>
            @endcan
            @can('manage farmers')
            <a href="{{ route('farmers.index') }}" class="rounded-lg bg-slate-800 px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-slate-700 transition">
                🧑‍🌾 සැපයුම්කරුවන්
            </a>
            @endcan
            @can('manage stock')
            <a href="{{ route('stock.consignments') }}" class="rounded-lg bg-amber-600 px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-amber-500 transition">
                📋 නොමැන්න විකුණුම් / කොමිස්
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
            <p class="text-xs font-medium text-slate-500">අද දළ ආදායම් / කොමිස් (Est.)</p>
            <p class="mt-2 text-2xl font-bold text-slate-900">Rs {{ \App\Support\Decimal::format($todayGrossProfit, 2) }}</p>
            @if(\App\Support\Decimal::gt($todayPendingConsignmentRevenue ?? '0', '0.00', 2))
                <p class="text-[11px] text-amber-700 font-medium mt-1">නොපියවූ නොමැන්න විකුණුම් Rs {{ \App\Support\Decimal::format($todayPendingConsignmentRevenue, 2) }} ඇතුළත්ය</p>
            @else
                <p class="text-xs text-emerald-600 font-medium mt-1">පියවීමෙන් පසු කොමිස් ආදායම</p>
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
            <p class="text-xs font-medium text-slate-500">ගෙවිය යුතු ශේෂය (සැපයුම්කරුවන්)</p>
            <p class="mt-2 text-2xl font-bold text-amber-700">Rs {{ \App\Support\Decimal::format($totalFarmerBalance, 2) }}</p>
            @if(\App\Support\Decimal::gt($totalPendingUnweighedSales ?? '0', '0.00', 2))
                <p class="text-[11px] text-amber-800 font-medium mt-1">නොපියවූ විකුණුම් Rs {{ \App\Support\Decimal::format($totalPendingUnweighedSales, 2) }} (පියවීමට)</p>
            @else
                <p class="text-xs text-slate-400 mt-1">සක්‍රීය සැපයුම්කරුවන් {{ $activeFarmersCount }}</p>
            @endif
        </a>
    </div>

    <!-- Main Dashboard Grid -->
    <div class="grid gap-6 lg:grid-cols-2">
        <!-- Open Unweighed Supplier Sales -->
        @can('manage stock')
        <section class="rounded-xl bg-white p-5 shadow-sm border border-amber-200">
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-2 mb-4">
                <div>
                    <h2 class="text-base font-bold text-slate-800">🧺 පියවීමට ඇති නොමැන්න විකුණුම් ({{ $openConsignmentsCount }})</h2>
                    <p class="text-xs text-slate-500">සැපයුම්කරුවන්ගේ විකුණුම් ප්‍රමාණය හා කොමිස් ගණනය කර පියවීමට</p>
                </div>
                <a href="{{ route('stock.consignments') }}" class="text-xs font-semibold text-amber-700 hover:text-amber-900 underline">
                    පියවීම් පිටුවට යන්න →
                </a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 border-b text-slate-500 font-semibold">
                        <tr>
                            <th class="p-2.5">සැපයුම්කරු</th>
                            <th class="p-2.5">භාණ්ඩය</th>
                            <th class="p-2.5 text-right">විකුණූ ප්‍රමාණය</th>
                            <th class="p-2.5 text-right">විකුණුම් එකතුව</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($openConsignments as $cb)
                            <tr class="hover:bg-amber-50/40">
                                <td class="p-2.5 font-medium text-slate-800">{{ $cb['farmer'] }}</td>
                                <td class="p-2.5 text-slate-700">{{ $cb['product'] }}</td>
                                <td class="p-2.5 text-right font-semibold">{{ $cb['qty'] }} {{ $cb['unit'] }}</td>
                                <td class="p-2.5 text-right font-bold text-emerald-700">Rs {{ \App\Support\Decimal::format($cb['gross'], 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="p-4 text-center text-slate-400">දැනට පියවීමට ඇති විවෘත නොමැන්න විකුණුම් නොමැත.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        @endcan

        <!-- Recent Sales -->
        <section class="rounded-xl bg-white p-5 shadow-sm border border-slate-200 {{ auth()->user()?->can('manage stock') ? '' : 'lg:col-span-2' }}">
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
</div>
