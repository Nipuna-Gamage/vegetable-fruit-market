@props([
    'batch',
])

@php
    $receipt = \App\Models\ReceiptSetting::current();
    $tz = config('app.timezone', 'Asia/Colombo');
    $settledTime = ($batch->settled_at ?? now())->copy()->timezone($tz);
    $unitSymbol = $batch->product?->unit?->symbol ?? '';

    $completedItems = $batch->saleItems
        ->filter(fn ($si) => $si->sale && $si->sale->status === 'completed')
        ->sortBy('id')
        ->values();

    $soldQty = \App\Support\Decimal::sum($completedItems->pluck('quantity'), 3);
    $grossSales = \App\Support\Decimal::sum($completedItems->pluck('line_total'), 2);
    $payableAmount = \App\Support\Decimal::money($batch->settled_payable_amount ?? '0');
    $deduction = \App\Support\Decimal::max('0.00', \App\Support\Decimal::sub($grossSales, $payableAmount, 2), 2);
    $qtyTrimmed = rtrim(rtrim(number_format((float) $soldQty, 3, '.', ''), '0'), '.');
    if ($qtyTrimmed === '') {
        $qtyTrimmed = '0';
    }
    $settlerName = strtoupper($batch->settledBy?->name ?? auth()->user()?->name ?? 'ADMIN');
@endphp

<div class="thermal-bill text-slate-950 font-sans text-[12px] leading-snug select-text">
    <!-- Store Header -->
    <div class="text-center pb-2">
        <div class="text-[17px] font-bold tracking-wide uppercase text-slate-950">
            {{ $receipt['store_name'] }}
        </div>
        @if($receipt['phone'] !== '')
            <div class="text-[13px] font-semibold mt-0.5 text-slate-950">{{ $receipt['phone'] }}</div>
        @endif
        @if($receipt['email'] !== '')
            <div class="text-[11px] text-slate-900">{{ $receipt['email'] }}</div>
        @endif
        @if($receipt['address_line_1'] !== '')
            <div class="text-[11px] text-slate-900 mt-1">{{ $receipt['address_line_1'] }}</div>
        @endif
        @if($receipt['address_line_2'] !== '')
            <div class="text-[11px] text-slate-900">{{ $receipt['address_line_2'] }}</div>
        @endif
    </div>

    <div class="border-t border-slate-900 my-1.5"></div>

    <div class="text-center font-bold text-[12px] tracking-wide py-0.5">
        වෙළෙන්දාගේ විකුණුම් හා පියවීම් ප්‍රකාශය
    </div>

    <div class="border-t border-slate-900 my-1.5"></div>

    <!-- Meta -->
    <div class="text-[11px] space-y-0.5 py-0.5 tabular-nums">
        <div class="flex justify-between gap-2">
            <span>{{ $settledTime->format('Y-M-d') }}</span>
            <span>{{ $settledTime->format('h:i:s A') }}</span>
        </div>
        <div class="flex justify-between gap-2">
            <span class="font-medium">{{ $batch->receiving?->reference_no ?? ('BATCH #' . $batch->id) }} (Batch #{{ $batch->id }})</span>
            <span class="uppercase font-medium">{{ $settlerName }}</span>
        </div>
        <div class="flex justify-between gap-2 pt-0.5">
            <span>වෙළෙන්දා: <strong>{{ $batch->farmer?->name ?? '-' }}</strong></span>
            @if($batch->farmer?->phone)
                <span>{{ $batch->farmer->phone }}</span>
            @endif
        </div>
        <div class="flex justify-between gap-2">
            <span>භාණ්ඩය: <strong>{{ $batch->product?->name ?? '-' }}</strong></span>
        </div>
    </div>

    <div class="border-t border-slate-900 mt-1.5"></div>

    <!-- Sales Breakdown -->
    <table class="w-full border-collapse text-[11px]">
        <thead>
            <tr class="border-b border-slate-900">
                <th class="py-1 text-left font-medium">ප්‍රමාණය</th>
                <th class="py-1 text-right font-medium">- විකුණුම් මිල -</th>
                <th class="py-1 text-right font-medium">එකතුව</th>
            </tr>
        </thead>
        <tbody>
            @forelse($completedItems as $si)
                @php
                    $qFmt = rtrim(rtrim(number_format((float) $si->quantity, 3, '.', ''), '0'), '.');
                @endphp
                <tr>
                    <td colspan="3" class="pt-1 pb-0 text-[10px] text-slate-700 font-mono">
                        {{ $si->sale->invoice_no }} · {{ $si->sale->sold_at->copy()->timezone($tz)->format('M d h:i A') }}
                    </td>
                </tr>
                <tr>
                    <td class="pb-1 text-left font-semibold tabular-nums">{{ $qFmt }}{{ $unitSymbol ? ' ' . $unitSymbol : '' }}</td>
                    <td class="pb-1 text-right tabular-nums">{{ \App\Support\Decimal::format($si->unit_price, 2) }}</td>
                    <td class="pb-1 text-right font-semibold tabular-nums">{{ \App\Support\Decimal::format($si->line_total, 2) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="3" class="py-2 text-center text-slate-500">විකුණුම් වාර්තා නොමැත</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="border-t border-slate-900 my-1.5"></div>

    <!-- Totals & Payable Calculation -->
    <div class="text-[12px] space-y-1 py-1 tabular-nums">
        <div class="flex justify-between">
            <span>විකුණූ මුළු ප්‍රමාණය</span>
            <span class="font-bold">{{ $qtyTrimmed }}{{ $unitSymbol ? ' ' . $unitSymbol : '' }}</span>
        </div>
        <div class="flex justify-between">
            <span>මුළු විකුණුම් ආදායම</span>
            <span class="font-bold">{{ \App\Support\Decimal::format($grossSales, 2) }}</span>
        </div>
        @if($batch->settlement_mode === 'rate')
            <div class="flex justify-between text-[11px]">
                <span>ගැනුම් මිල (ඒකකයට)</span>
                <span>Rs {{ \App\Support\Decimal::format($batch->buying_price, 2) }}</span>
            </div>
        @else
            <div class="flex justify-between text-[11px]">
                <span>වෙළඳපොළ ගාස්තුව ({{ \App\Support\Decimal::format($batch->commission_rate, 2) }}%)</span>
                <span>- {{ \App\Support\Decimal::format($deduction, 2) }}</span>
            </div>
        @endif
        <div class="border-t border-dashed border-slate-900 pt-1.5 mt-1 flex justify-between text-[13px] font-bold">
            <span>වෙළෙන්දාට හිමි මුදල</span>
            <span>Rs {{ \App\Support\Decimal::format($payableAmount, 2) }}</span>
        </div>
        @if($batch->settlement_notes)
            <div class="text-[10px] text-slate-700 pt-1">සටහන: {{ $batch->settlement_notes }}</div>
        @endif
    </div>

    <div class="border-t-2 border-double border-slate-900 my-1.5"></div>

    <div class="text-center text-[11px] font-semibold tracking-wide py-0.5">
        ............ ස්තුතියි නැවත එන්න ............
    </div>

    <div class="border-t border-slate-900 my-1.5"></div>

    <div class="text-center text-[10px] font-medium tracking-wider text-slate-800 uppercase">
        {{ $receipt['software_by'] }}
    </div>
</div>
