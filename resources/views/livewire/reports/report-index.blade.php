<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">වෙළඳපොළ වාර්තා සහ විශ්ලේෂණ</h1>
            <p class="text-sm text-slate-500">දෛනික/මාසික විකුණුම්, භාණ්ඩ හා සැපයුම්කරු වාර්තා, කොමිස්, ලාභ-අලාභ සහ Audit ලොග්</p>
        </div>
        <div class="no-print flex flex-wrap items-center gap-2">
            @can('export reports')
                <a href="{{ route('reports.export.pdf', ['tab' => $activeTab, 'from' => $fromDate, 'to' => $toDate]) }}"
                   class="rounded-lg border border-rose-300 bg-rose-50 hover:bg-rose-100 px-3.5 py-2 text-xs font-semibold text-rose-700 shadow-sm">
                    📄 PDF බාගත
                </a>
                <a href="{{ route('reports.export.excel', ['tab' => $activeTab, 'from' => $fromDate, 'to' => $toDate]) }}"
                   class="rounded-lg border border-emerald-300 bg-emerald-50 hover:bg-emerald-100 px-3.5 py-2 text-xs font-semibold text-emerald-700 shadow-sm">
                    📊 Excel බාගත
                </a>
            @endcan
            <button onclick="window.print()" class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 px-4 py-2 text-xs font-semibold text-slate-700 shadow-sm">
                🖨️ වාර්තාව මුද්‍රණය (Print)
            </button>
        </div>
    </div>

    <!-- Navigation Tabs -->
    <div class="flex border-b border-slate-200 gap-2 overflow-x-auto text-sm font-medium">
        <button wire:click="setTab('sales')" class="py-3 px-4 border-b-2 transition {{ $activeTab === 'sales' ? 'border-emerald-600 text-emerald-700 font-bold' : 'border-transparent text-slate-500 hover:text-slate-800' }}">
            📊 විකුණුම් සහ ආදායම්
        </button>
        <button wire:click="setTab('products')" class="py-3 px-4 border-b-2 transition {{ $activeTab === 'products' ? 'border-emerald-600 text-emerald-700 font-bold' : 'border-transparent text-slate-500 hover:text-slate-800' }}">
            🥬 භාණ්ඩ හා සැපයුම් විකුණුම් / කොමිස්
        </button>
        <button wire:click="setTab('farmers')" class="py-3 px-4 border-b-2 transition {{ $activeTab === 'farmers' ? 'border-emerald-600 text-emerald-700 font-bold' : 'border-transparent text-slate-500 hover:text-slate-800' }}">
            🧑‍🌾 ගොවි ගිණුම් පියවීම්
        </button>
        <button wire:click="setTab('pnl')" class="py-3 px-4 border-b-2 transition {{ $activeTab === 'pnl' ? 'border-emerald-600 text-emerald-700 font-bold' : 'border-transparent text-slate-500 hover:text-slate-800' }}">
            💰 ලාභ සහ අලාභ (P&L)
        </button>
        <button wire:click="setTab('audit')" class="py-3 px-4 border-b-2 transition {{ $activeTab === 'audit' ? 'border-emerald-600 text-emerald-700 font-bold' : 'border-transparent text-slate-500 hover:text-slate-800' }}">
            🛡️ Audit ලොග්
        </button>
    </div>

    <!-- Date Range Picker for periodic tabs -->
    @if(in_array($activeTab, ['sales', 'products', 'pnl']))
        <div class="rounded-xl bg-white p-4 shadow-sm border border-slate-200 flex flex-wrap gap-4 items-center text-sm">
            <span class="font-semibold text-slate-700">වාර්තා කාලසීමාව:</span>
            <div class="flex items-center gap-2">
                <span>සිට:</span>
                <input type="date" wire:model.live="fromDate" class="rounded-lg border border-slate-300 px-2 py-1.5 text-xs">
                <span>දක්වා:</span>
                <input type="date" wire:model.live="toDate" class="rounded-lg border border-slate-300 px-2 py-1.5 text-xs">
            </div>
        </div>
    @endif

    <!-- TAB 1: SALES & REVENUE -->
    @if($activeTab === 'sales')
        <div class="space-y-6">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
                    <p class="text-xs font-medium text-slate-500">මුළු විකුණුම් ආදායම</p>
                    <p class="mt-2 text-2xl font-bold text-emerald-700">Rs {{ \App\Support\Decimal::format($totalRevenue, 2) }}</p>
                    <p class="text-xs text-slate-400 mt-1">සම්පූර්ණ බිල්පත් {{ $invoiceCount }}</p>
                </div>
                <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
                    <p class="text-xs font-medium text-slate-500">සැපයුම්කරුවන්ට ගෙවිය යුතු පිරිවැය (COGS)</p>
                    <p class="mt-2 text-2xl font-bold text-slate-900">Rs {{ \App\Support\Decimal::format($cogs, 2) }}</p>
                    <p class="text-xs text-slate-400 mt-1">පියවූ විකුණුම් පදනම</p>
                </div>
                <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
                    <p class="text-xs font-medium text-slate-500">දළ වෙළඳ ලාභය</p>
                    <p class="mt-2 text-2xl font-bold text-emerald-700">Rs {{ \App\Support\Decimal::format($grossProfit, 2) }}</p>
                    <p class="text-xs text-emerald-600 mt-1 font-semibold">{{ $profitMargin }}% ලාභ ආන්තිකය</p>
                    @if(\App\Support\Decimal::gt($pendingConsignmentSales ?? '0', '0.00', 2))
                        <p class="text-[11px] text-amber-700 mt-1 font-medium">නොපියවූ නොමැන්න විකුණුම්: Rs {{ \App\Support\Decimal::format($pendingConsignmentSales, 2) }}</p>
                    @endif
                </div>
                <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
                    <p class="text-xs font-medium text-slate-500">දුන් වට්ටම්</p>
                    <p class="mt-2 text-2xl font-bold text-rose-600">Rs {{ \App\Support\Decimal::format($totalDiscounts, 2) }}</p>
                    <p class="text-xs text-slate-400 mt-1">Void කළ බිල්පත්: {{ $voidedSales->count() }}</p>
                </div>
            </div>

            <!-- Invoices breakdown -->
            <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
                <div class="p-4 border-b bg-slate-50">
                    <h2 class="text-sm font-bold text-slate-800">තෝරාගත් කාලසීමාවේ බිල්පත්</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 border-b text-xs font-semibold text-slate-500">
                            <tr>
                                <th class="p-3">Invoice #</th>
                                <th class="p-3">දිනය</th>
                                <th class="p-3">තත්ත්වය</th>
                                <th class="p-3 text-right">උප එකතුව</th>
                                <th class="p-3 text-right">වට්ටම</th>
                                <th class="p-3 text-right">මුළු මුදල</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($completedSales as $sale)
                                <tr class="hover:bg-slate-50">
                                    <td class="p-3 font-semibold text-slate-900">{{ $sale->invoice_no }}</td>
                                    <td class="p-3 text-slate-600">{{ $sale->sold_at->format('M d, Y h:i A') }}</td>
                                    <td class="p-3">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-emerald-100 text-emerald-800">
                                            සම්පූර්ණයි
                                        </span>
                                    </td>
                                    <td class="p-3 text-right">Rs {{ number_format((float)$sale->subtotal, 2) }}</td>
                                    <td class="p-3 text-right text-rose-600">Rs {{ number_format((float)$sale->discount, 2) }}</td>
                                    <td class="p-3 text-right font-bold text-slate-900">Rs {{ number_format((float)$sale->total, 2) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="p-6 text-center text-slate-500">මෙම කාලසීමාව තුළ විකුණුම් කිසිවක් නොමැත.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    <!-- TAB 2: PRODUCT-WISE & SUPPLIER-WISE SALES + COMMISSION -->
    @if($activeTab === 'products')
        <div class="space-y-6">
            <div class="grid gap-4 sm:grid-cols-3">
                <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
                    <p class="text-xs font-medium text-slate-500">විකුණූ මුළු ප්‍රමාණය</p>
                    <p class="mt-2 text-2xl font-bold text-slate-900">{{ \App\Support\Decimal::format($totalSoldQty, 3) }}</p>
                    <p class="text-xs text-slate-400 mt-1">තෝරාගත් කාලසීමාව තුළ</p>
                </div>
                <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
                    <p class="text-xs font-medium text-slate-500">මුළු කොමිස් ආදායම (Settled)</p>
                    <p class="mt-2 text-2xl font-bold text-emerald-700">Rs {{ \App\Support\Decimal::format($totalSettledCommission, 2) }}</p>
                    <p class="text-xs text-emerald-600 mt-1 font-semibold">පියවූ විකුණුම් වලින්</p>
                </div>
                <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
                    <p class="text-xs font-medium text-slate-500">සැපයුම්කරුවන්ට හිමි වූ මුදල (Settled)</p>
                    <p class="mt-2 text-2xl font-bold text-slate-900">Rs {{ \App\Support\Decimal::format($totalSettledPayable, 2) }}</p>
                    <p class="text-xs text-slate-400 mt-1">ලෙජරයට බැර කළ මුදල</p>
                </div>
            </div>

            <!-- Supplier-wise Sales & Commission -->
            <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
                <div class="p-4 border-b bg-slate-50">
                    <h2 class="text-sm font-bold text-slate-800">සැපයුම්කරු අනුව විකුණුම් සහ කොමිස් වාර්තාව (Supplier-wise Sales & Commission)</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 border-b text-xs font-semibold text-slate-500">
                            <tr>
                                <th class="p-3">සැපයුම්කරු</th>
                                <th class="p-3">භාණ්ඩය</th>
                                <th class="p-3 text-right">විකුණූ ප්‍රමාණය</th>
                                <th class="p-3 text-right">විකුණුම් වටිනාකම</th>
                                <th class="p-3 text-right">කොමිස් %</th>
                                <th class="p-3 text-right">කොමිස් මුදල</th>
                                <th class="p-3">තත්ත්වය</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($supplierProductSummary as $spRow)
                                <tr class="hover:bg-slate-50">
                                    <td class="p-3 font-semibold text-slate-900">
                                        <a href="{{ route('farmers.show', $spRow['farmer_id']) }}" class="hover:text-emerald-700 hover:underline">{{ $spRow['farmer_name'] }}</a>
                                    </td>
                                    <td class="p-3 text-slate-700">{{ $spRow['product_name'] }}</td>
                                    <td class="p-3 text-right font-semibold">{{ $spRow['sold_qty'] }} {{ $spRow['unit'] }}</td>
                                    <td class="p-3 text-right font-bold text-emerald-700">Rs {{ \App\Support\Decimal::format($spRow['sales_total'], 2) }}</td>
                                    <td class="p-3 text-right">{{ $spRow['commission_rate'] !== null ? \App\Support\Decimal::format($spRow['commission_rate'], 2) . '%' : '-' }}</td>
                                    <td class="p-3 text-right">{{ $spRow['settlement_status'] === 'settled' ? 'Rs ' . \App\Support\Decimal::format($spRow['commission_amount'], 2) : '-' }}</td>
                                    <td class="p-3">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $spRow['settlement_status'] === 'settled' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                                            {{ $spRow['settlement_status'] === 'settled' ? 'පියවූ (Settled)' : 'විවෘත (Open)' }}
                                        </span>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="p-6 text-center text-slate-500">තෝරාගත් කාලසීමාව තුළ සැපයුම්කරු විකුණුම් නොමැත.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Product-wise Sales Summary -->
            <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
                <div class="p-4 border-b bg-slate-50">
                    <h2 class="text-sm font-bold text-slate-800">භාණ්ඩ අනුව විකුණුම් සාරාංශය (Product-wise Sales)</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 border-b text-xs font-semibold text-slate-500">
                            <tr>
                                <th class="p-3">භාණ්ඩය</th>
                                <th class="p-3 text-right">සැපයුම්කරුවන්</th>
                                <th class="p-3 text-right">මුළු විකුණූ ප්‍රමාණය</th>
                                <th class="p-3 text-right">සාමාන්‍ය මිල</th>
                                <th class="p-3 text-right">මුළු විකුණුම් එකතුව</th>
                                <th class="p-3 text-right">කොමිස් මුදල</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($productSalesSummary as $pRow)
                                <tr class="hover:bg-slate-50">
                                    <td class="p-3 font-semibold text-slate-900">{{ $pRow['product_name'] }}</td>
                                    <td class="p-3 text-right text-slate-600">{{ $pRow['suppliers_count'] }}</td>
                                    <td class="p-3 text-right font-semibold">{{ $pRow['sold_qty'] }} {{ $pRow['unit'] }}</td>
                                    <td class="p-3 text-right">Rs {{ \App\Support\Decimal::format($pRow['avg_price'], 2) }}</td>
                                    <td class="p-3 text-right font-bold text-emerald-700">Rs {{ \App\Support\Decimal::format($pRow['sales_total'], 2) }}</td>
                                    <td class="p-3 text-right">Rs {{ \App\Support\Decimal::format($pRow['commission_total'], 2) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="p-6 text-center text-slate-500">භාණ්ඩ විකුණුම් වාර්තා නොමැත.</td></tr>
                            @endforelse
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
                    <p class="text-xs font-medium text-slate-500">මුළු සැපයුම් වටිනාකම</p>
                    <p class="mt-2 text-2xl font-bold text-slate-900">Rs {{ \App\Support\Decimal::format($totalFarmerDelivered, 2) }}</p>
                </div>
                <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
                    <p class="text-xs font-medium text-slate-500">ගොවීන්ට ගෙවූ මුළු මුදල</p>
                    <p class="mt-2 text-2xl font-bold text-emerald-700">Rs {{ \App\Support\Decimal::format($totalFarmerPaid, 2) }}</p>
                </div>
                <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
                    <p class="text-xs font-medium text-slate-500">ගෙවිය යුතු මුළු ශේෂය</p>
                    <p class="mt-2 text-2xl font-bold {{ \App\Support\Decimal::gt($totalFarmerPayable, '0.00', 2) ? 'text-rose-600' : 'text-slate-900' }}">
                        Rs {{ \App\Support\Decimal::format($totalFarmerPayable, 2) }}
                    </p>
                </div>
            </div>

            <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 border-b text-xs font-semibold text-slate-500">
                            <tr>
                                <th class="p-3">ගොවියාගේ නම</th>
                                <th class="p-3">දුරකථන</th>
                                <th class="p-3 text-right">සැපයුම් වටිනාකම</th>
                                <th class="p-3 text-right">ගෙවූ මුදල</th>
                                <th class="p-3 text-right">ගෙවිය යුතු ශේෂය</th>
                                <th class="p-3 text-right">ක්‍රියා</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($farmers as $f)
                                <tr class="hover:bg-slate-50">
                                    <td class="p-3 font-semibold text-slate-900">{{ $f->name }}</td>
                                    <td class="p-3 text-slate-600">{{ $f->phone ?? '-' }}</td>
                                    <td class="p-3 text-right">Rs {{ \App\Support\Decimal::format($f->total_received, 2) }}</td>
                                    <td class="p-3 text-right text-emerald-700 font-medium">Rs {{ \App\Support\Decimal::format($f->total_paid, 2) }}</td>
                                    <td class="p-3 text-right font-bold {{ \App\Support\Decimal::gt($f->balance, '0.00', 2) ? 'text-rose-600' : 'text-slate-900' }}">
                                        Rs {{ \App\Support\Decimal::format($f->balance, 2) }}
                                    </td>
                                    <td class="p-3 text-right">
                                        <a href="{{ route('farmers.show', $f->id) }}" class="text-xs font-semibold text-emerald-600 hover:text-emerald-800 underline">
                                            ගිණුම බලන්න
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
            <h2 class="text-lg font-bold text-slate-900 border-b pb-3">ආදායම් සහ ලාභ-අලාභ ප්‍රකාශනය (P&L)</h2>
            <div class="space-y-3 text-sm">
                <div class="flex justify-between py-1">
                    <span class="text-slate-700 font-medium">විකුණුම් ආදායම (සම්පූර්ණ බිල්පත්)</span>
                    <span class="font-bold text-slate-900">Rs {{ \App\Support\Decimal::format($totalRevenue, 2) }}</span>
                </div>
                <div class="flex justify-between py-1 text-slate-600 pl-4">
                    <span>අඩු කරන්න: විකුණූ භාණ්ඩවල ගැනුම් පිරිවැය (COGS)</span>
                    <span class="text-rose-600">- Rs {{ \App\Support\Decimal::format($cogs, 2) }}</span>
                </div>
                <div class="flex justify-between py-2 border-t border-b font-bold text-base bg-slate-50 px-3 rounded">
                    <span>දළ ලාභය (Gross Profit)</span>
                    <span class="text-emerald-700">Rs {{ \App\Support\Decimal::format($grossProfit, 2) }}</span>
                </div>
                <div class="flex justify-between py-1 text-slate-600 pl-4">
                    <span>අඩු කරන්න: මෙහෙයුම් වියදම් (විදුලි, ප්‍රවාහන, වැටුප් ආදිය)</span>
                    <span class="text-rose-600">- Rs {{ \App\Support\Decimal::format($periodExpenses, 2) }}</span>
                </div>
                @if(\App\Support\Decimal::gt($pendingConsignmentSales ?? '0', '0.00', 2))
                    <div class="rounded-lg bg-amber-50 border border-amber-200 px-3 py-2 text-xs text-amber-900">
                        ⚠️ තවම පියවා නැති නොමැන්න තොග විකුණුම් <strong>Rs {{ \App\Support\Decimal::format($pendingConsignmentSales, 2) }}</strong> ක් ඉහත ආදායමට ඇතුළත්ය (වෙළෙන්දන් පියවූ පසු COGS යාවත්කාලීන වේ).
                    </div>
                @endif
                <div class="flex justify-between py-3 border-t-2 border-slate-900 font-bold text-lg bg-emerald-50 px-3 rounded">
                    <span class="text-slate-900">ශුද්ධ මෙහෙයුම් ලාභය (Net Profit)</span>
                    <span class="{{ \App\Support\Decimal::gte($netOperatingProfit, '0.00', 2) ? 'text-emerald-700' : 'text-rose-600' }}">
                        Rs {{ \App\Support\Decimal::format($netOperatingProfit, 2) }}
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
                    <input type="text" wire:model.live.debounce.300ms="auditSearch" placeholder="Audit ලොග් සොයන්න..."
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                </div>
                <div>
                    <select wire:model.live="auditAction" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                        <option value="">සියලුම ක්‍රියා</option>
                        <option value="sale.created">Sale Created</option>
                        <option value="sale.voided">Sale Voided</option>
                        <option value="stock.consignment_settled">Supplier Sales Settled</option>
                        <option value="farmer.payment">Supplier Payment</option>
                        <option value="customer.created">Customer Created</option>
                        <option value="customer.payment">Customer Payment</option>
                        <option value="expense.created">Expense Created</option>
                        <option value="cash.closed">Daily Cash Closed</option>
                        <option value="receipt.settings_updated">Receipt Settings Updated</option>
                    </select>
                </div>
            </div>

            <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 border-b text-xs font-semibold text-slate-500">
                        <tr>
                            <th class="p-3">වේලාව</th>
                            <th class="p-3">පරිශීලක</th>
                            <th class="p-3">ක්‍රියාව</th>
                            <th class="p-3">අදාළ අංකය</th>
                            <th class="p-3">විස්තර</th>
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
                            <tr><td colspan="5" class="p-6 text-center text-slate-500">Audit ලොග් හමු නොවීය.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
