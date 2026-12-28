<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 {{ $showSlipModal ? 'no-print' : '' }}">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">නොමැන්න භාණ්ඩ විකුණුම්, කොමිස් සහ සැපයුම්කරු වාර්තා</h1>
            <p class="text-sm text-slate-500">සැපයුම්කරුවන් අනුව විකුණූ ප්‍රමාණය, විකුණුම් මුදල, කොමිස් ගණනය හා පියවීම් තත්ත්වය</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @can('manage pos')
                <a href="{{ route('pos.unweighed') }}"
                   class="rounded-lg bg-amber-600 hover:bg-amber-500 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition">
                    🧺 නොමැන්න POS වෙත
                </a>
            @endcan
            @can('manage farmers')
                <a href="{{ route('farmers.index') }}"
                   class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm transition">
                    🧑‍🌾 සැපයුම්කරුවන්
                </a>
            @endcan
        </div>
    </div>

    @if (session()->has('success'))
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 p-4 text-sm font-medium text-emerald-800 {{ $showSlipModal ? 'no-print' : '' }}">
            {{ session('success') }}
        </div>
    @endif

    <!-- Tabs + Search -->
    <div class="rounded-xl bg-white p-4 shadow-sm border border-slate-200 flex flex-col sm:flex-row gap-3 items-stretch sm:items-center justify-between {{ $showSlipModal ? 'no-print' : '' }}">
        <div class="flex gap-2">
            <button type="button" wire:click="setTab('open')"
                    class="rounded-lg px-4 py-2 text-xs font-bold transition {{ $tab === 'open' ? 'bg-amber-600 text-white shadow-sm' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}">
                විවෘත / පියවිය යුතු ({{ $openCount }})
            </button>
            <button type="button" wire:click="setTab('settled')"
                    class="rounded-lg px-4 py-2 text-xs font-bold transition {{ $tab === 'settled' ? 'bg-emerald-600 text-white shadow-sm' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}">
                පියවූ / අවසන් කළ ({{ $settledCount }})
            </button>
        </div>
        <input type="text" wire:model.live.debounce.300ms="search"
               placeholder="සැපයුම්කරුගේ නම හෝ භාණ්ඩය සොයන්න..."
               class="flex-1 sm:max-w-sm rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
    </div>

    <!-- Supplier-wise Sales & Commission Report Table -->
    <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden {{ $showSlipModal ? 'no-print' : '' }}">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 border-b text-xs font-semibold text-slate-500">
                    <tr>
                        <th class="p-3">සැපයුම්කරු (Supplier)</th>
                        <th class="p-3">භාණ්ඩය (Product)</th>
                        <th class="p-3 text-right">විකුණූ ප්‍රමාණය</th>
                        <th class="p-3 text-right">විකුණුම් මිල</th>
                        <th class="p-3 text-right">මුළු විකුණුම් වටිනාකම</th>
                        <th class="p-3 text-right">කොමිස් %</th>
                        <th class="p-3 text-right">කොමිස් මුදල</th>
                        <th class="p-3">තත්ත්වය / හිමි මුදල</th>
                        <th class="p-3 text-right">ක්‍රියා</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($rows as $row)
                        @php
                            $unitSym = $row['product']?->unit?->symbol ?? '';
                        @endphp
                        <tr class="hover:bg-slate-50">
                            <td class="p-3">
                                <a href="{{ route('farmers.show', $row['farmer_id']) }}" class="font-semibold text-slate-900 hover:text-emerald-700 hover:underline">
                                    {{ $row['farmer']?->name }}
                                </a>
                                <span class="block text-[11px] text-slate-400">{{ $row['ref'] }}</span>
                            </td>
                            <td class="p-3 font-medium text-slate-800">{{ $row['product']?->name }}</td>
                            <td class="p-3 text-right font-semibold text-slate-900">
                                {{ $row['sold_qty'] }} {{ $unitSym }}
                            </td>
                            <td class="p-3 text-right text-slate-700">{{ $row['selling_price_display'] }}</td>
                            <td class="p-3 text-right font-bold text-emerald-700">
                                Rs {{ \App\Support\Decimal::format($row['gross_sales'], 2) }}
                            </td>
                            <td class="p-3 text-right text-slate-700">
                                @if($row['settlement_status'] === 'settled')
                                    {{ \App\Support\Decimal::format($row['commission_rate'], 2) }}%
                                @else
                                    <span class="text-slate-400 text-xs">පියවීමේදී</span>
                                @endif
                            </td>
                            <td class="p-3 text-right text-slate-700">
                                @if($row['settlement_status'] === 'settled')
                                    Rs {{ \App\Support\Decimal::format($row['commission_amount'], 2) }}
                                @else
                                    <span class="text-slate-400 text-xs">-</span>
                                @endif
                            </td>
                            <td class="p-3">
                                @if($row['settlement_status'] === 'settled')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-100 text-emerald-800">
                                        පියවූ (Settled)
                                    </span>
                                    <span class="block text-xs font-bold text-slate-900 mt-0.5">
                                        හිමි: Rs {{ \App\Support\Decimal::format($row['payable_amount'], 2) }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-100 text-amber-800">
                                        විවෘත (Open)
                                    </span>
                                @endif
                            </td>
                            <td class="p-3 text-right">
                                @if($row['settlement_status'] === 'open')
                                    @if($row['source'] === 'batch')
                                        <button type="button" wire:click="openSettleModal({{ $row['batch_id'] }})"
                                                class="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition">
                                            ගණනය කර පියවන්න
                                        </button>
                                    @else
                                        <button type="button" wire:click="openDirectSettleModal({{ $row['farmer_id'] }}, {{ $row['product_id'] }})"
                                                class="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition">
                                            ගණනය කර පියවන්න
                                        </button>
                                    @endif
                                @else
                                    @if($row['source'] === 'batch')
                                        <button type="button" wire:click="openSlipModal({{ $row['batch_id'] }})"
                                                class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-700 transition">
                                            🖨️ ප්‍රකාශය / Print
                                        </button>
                                    @else
                                        <button type="button" wire:click="openDirectSlipModal({{ $row['farmer_id'] }}, {{ $row['product_id'] }}, '{{ $row['settled_at_iso'] }}')"
                                                class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-700 transition">
                                            🖨️ ප්‍රකාශය / Print
                                        </button>
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="p-8 text-center text-slate-500">
                                {{ $tab === 'open' ? 'විවෘත නොමැන්න විකුණුම් කිසිවක් නොමැත.' : 'පියවූ නොමැන්න විකුණුම් වාර්තා නොමැත.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Settle & Calculate Modal -->
    @if($showSettleModal && $this->settlingHeader)
        @php
            $sHeader = $this->settlingHeader;
            $stats = $this->settlingSalesStats;
            $hasSales = \App\Support\Decimal::gt($stats['sold_qty'], '0.000', 3);
            $unitSym = $sHeader['unit'];
        @endphp
        <div class="no-print fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="w-full max-w-2xl rounded-2xl bg-white p-6 shadow-2xl space-y-4 max-h-[90vh] overflow-y-auto">
                <div class="flex justify-between items-start border-b pb-3">
                    <div>
                        <h2 class="text-xl font-bold text-slate-900">විකුණුම් අවසන් කර කොමිස් / ගෙවීම ගණනය කරන්න</h2>
                        <p class="text-xs text-slate-500">
                            {{ $sHeader['farmer'] }} · {{ $sHeader['product'] }} · {{ $sHeader['ref'] }}
                        </p>
                    </div>
                    <button type="button" wire:click="closeSettleModal" class="text-slate-400 hover:text-slate-600">✕</button>
                </div>

                @error('settlement')
                    <div class="rounded-lg bg-rose-50 border border-rose-200 p-3 text-xs font-medium text-rose-700">{{ $message }}</div>
                @enderror

                <!-- Sales Summary KPIs -->
                <div class="grid gap-3 sm:grid-cols-3 bg-slate-50 rounded-xl p-4 border border-slate-200">
                    <div>
                        <span class="block text-xs text-slate-500">විකුණූ මුළු ප්‍රමාණය</span>
                        <span class="text-lg font-bold text-slate-900">{{ $stats['sold_qty'] }} {{ $unitSym }}</span>
                    </div>
                    <div>
                        <span class="block text-xs text-slate-500">මුළු විකුණුම් ආදායම</span>
                        <span class="text-lg font-bold text-slate-900">Rs {{ \App\Support\Decimal::format($stats['gross_sales'], 2) }}</span>
                    </div>
                    <div>
                        <span class="block text-xs text-slate-500">සැපයුම්කරුට හිමි මුදල</span>
                        <span class="text-lg font-bold text-emerald-700">Rs {{ \App\Support\Decimal::format($this->previewPayable, 2) }}</span>
                    </div>
                </div>

                @if($hasSales)
                    <!-- Itemized POS Sales -->
                    <div class="border rounded-lg overflow-hidden max-h-40 overflow-y-auto">
                        <table class="w-full text-xs text-left">
                            <thead class="bg-slate-50 border-b text-slate-500">
                                <tr>
                                    <th class="p-2">බිල්පත</th>
                                    <th class="p-2">දිනය</th>
                                    <th class="p-2 text-right">ප්‍රමාණය</th>
                                    <th class="p-2 text-right">විකුණුම් මිල</th>
                                    <th class="p-2 text-right">එකතුව</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                @foreach($stats['items'] as $si)
                                    <tr>
                                        <td class="p-2 font-mono">{{ $si->sale->invoice_no }}</td>
                                        <td class="p-2 text-slate-500">{{ $si->sale->sold_at->format('M d h:i A') }}</td>
                                        <td class="p-2 text-right font-medium">{{ $si->quantity }} {{ $unitSym }}</td>
                                        <td class="p-2 text-right">Rs {{ \App\Support\Decimal::format($si->unit_price, 2) }}</td>
                                        <td class="p-2 text-right font-semibold">Rs {{ \App\Support\Decimal::format($si->line_total, 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <!-- Calculation Method Selection -->
                    <div class="space-y-3 border-t pt-3">
                        <label class="block text-xs font-bold text-slate-700">ගණනය කිරීමේ ක්‍රමය (Commission / Rate)</label>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="cursor-pointer rounded-lg border p-3 text-xs {{ $settlementMode === 'commission' ? 'border-emerald-500 bg-emerald-50/50' : 'border-slate-200' }}">
                                <input type="radio" wire:model.live="settlementMode" value="commission" class="mr-1.5 text-emerald-600">
                                <span class="font-bold text-slate-800">විකුණුම් මුදලෙන් කොමිස් % අඩු කර</span>
                            </label>
                            <label class="cursor-pointer rounded-lg border p-3 text-xs {{ $settlementMode === 'rate' ? 'border-emerald-500 bg-emerald-50/50' : 'border-slate-200' }}">
                                <input type="radio" wire:model.live="settlementMode" value="rate" class="mr-1.5 text-emerald-600">
                                <span class="font-bold text-slate-800">ඒකක ගැනුම් මිල (kg මිල) අනුව</span>
                            </label>
                        </div>

                        @if($settlementMode === 'commission')
                            <div>
                                <label class="block text-xs font-medium text-slate-700 mb-1">වෙළඳපොළ කොමිස් ප්‍රතිශතය (%) *</label>
                                <input type="number" step="0.01" min="0" max="99.99" wire:model.live="commissionRate"
                                       class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                                <p class="text-[11px] text-slate-500 mt-1">කොමිස් මුදල: Rs {{ \App\Support\Decimal::format($this->previewCommissionAmount, 2) }}</p>
                                @error('commissionRate') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                            </div>
                        @else
                            <div>
                                <label class="block text-xs font-medium text-slate-700 mb-1">සැපයුම්කරුට ගෙවන ඒකක මිල (Rs per {{ $unitSym ?: 'unit' }}) *</label>
                                <input type="number" step="0.01" min="0.01" wire:model.live="buyingRate"
                                       class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                                @error('buyingRate') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                            </div>
                        @endif
                    </div>

                    @can('manage farmer payments')
                        <div class="rounded-xl bg-emerald-50/60 border border-emerald-200 p-3.5 space-y-3">
                            <label class="flex items-center gap-2 text-xs font-bold text-emerald-900 cursor-pointer">
                                <input type="checkbox" wire:model.live="payNow" class="rounded border-slate-300 text-emerald-600">
                                දැන්ම සැපයුම්කරුට මුදල් ගෙවීමද සටහන් කරන්න (Pay Supplier Now)
                            </label>

                            @if($payNow)
                                <div class="grid gap-3 sm:grid-cols-3">
                                    <div>
                                        <label class="block text-xs font-medium text-slate-700 mb-1">ගෙවීම් ක්‍රමය</label>
                                        <select wire:model="paymentMethod" class="w-full rounded-lg border border-slate-300 bg-white p-2 text-xs">
                                            <option value="cash">මුදල් (Cash)</option>
                                            <option value="bank">බැංකු (Bank)</option>
                                            <option value="cheque">චෙක්පත් (Cheque)</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-slate-700 mb-1">දැන් ගෙවන මුදල (Rs)</label>
                                        <input type="number" step="0.01" min="0.01" wire:model="payAmount"
                                               class="w-full rounded-lg border border-slate-300 bg-white p-2 text-xs">
                                        @error('payAmount') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-slate-700 mb-1">යොමු අංකය</label>
                                        <input type="text" wire:model="paymentReference" placeholder="Reference..."
                                               class="w-full rounded-lg border border-slate-300 bg-white p-2 text-xs">
                                    </div>
                                </div>
                            @endif
                        </div>
                    @endcan
                @else
                    <div class="rounded-lg bg-amber-50 border border-amber-200 p-3 text-xs text-amber-900">
                        මෙම තොගයෙන් තවමත් කිසිදු විකුණුමක් සිදුවී නොමැත. මෙය අවසන් කළහොත් Rs 0.00 ක් ලෙස පියවී වැසෙනු ඇත.
                    </div>
                @endif

                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">සටහන් (Optional)</label>
                    <input type="text" wire:model="settlementNotes" placeholder="උදා: විකුණුම් පියවන ලදි"
                           class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                </div>

                <div class="flex justify-end gap-2 pt-3 border-t">
                    <button type="button" wire:click="closeSettleModal" class="rounded-lg border px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                        අවලංගු කරන්න
                    </button>
                    <button type="button" wire:click="settleAndNotify" wire:loading.attr="disabled"
                            class="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-5 py-2 text-xs font-semibold text-white shadow disabled:opacity-50">
                        අවසන් කර ප්‍රකාශය (Slip) සාදන්න
                    </button>
                </div>
            </div>
        </div>
    @endif

    <!-- Printable Supplier Settlement Slip Modal -->
    @if($showSlipModal && ($slipBatch || $this->slipSummary))
        <div class="print-modal-wrapper fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
            <div class="print-receipt-card w-full max-w-[380px] rounded-xl bg-white p-5 shadow-2xl space-y-4 max-h-[90vh] overflow-y-auto text-slate-950">
                <x-vendor-settlement-slip :batch="$slipBatch" :summary="$this->slipSummary" />

                <div class="no-print flex gap-2 pt-3 border-t border-slate-200">
                    <button type="button" onclick="window.print()" class="flex-1 rounded-lg bg-slate-800 hover:bg-slate-700 py-2.5 text-xs font-semibold text-white transition">
                        🖨️ මුද්‍රණය (Print)
                    </button>
                    <button type="button" wire:click="closeSlipModal" class="flex-1 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 py-2.5 text-xs font-semibold text-slate-700 transition">
                        වසන්න
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
