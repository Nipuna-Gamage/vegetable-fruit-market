@props([
    'sale',
    'tenderedAmount' => null,
    'changeAmount' => null,
])

@php
    $tenderedVal = ($tenderedAmount !== null && \App\Support\Decimal::gt($tenderedAmount, '0.00', 2))
        ? \App\Support\Decimal::money($tenderedAmount)
        : \App\Support\Decimal::money($sale->paid_amount);

    $changeVal = $changeAmount !== null
        ? \App\Support\Decimal::money($changeAmount)
        : \App\Support\Decimal::max('0.00', \App\Support\Decimal::sub($tenderedVal, $sale->total, 2), 2);

    $lineSavings = \App\Support\Decimal::zero(2);
    $preparedItems = [];

    foreach ($sale->items as $item) {
        $ourPrice = \App\Support\Decimal::money($item->unit_price);
        $batchListPrice = $item->batch?->selling_price !== null
            ? \App\Support\Decimal::money($item->batch->selling_price)
            : $ourPrice;

        $markedPrice = \App\Support\Decimal::gt($batchListPrice, $ourPrice, 2)
            ? $batchListPrice
            : $ourPrice;

        $perUnitDiff = \App\Support\Decimal::sub($markedPrice, $ourPrice, 2);
        if (\App\Support\Decimal::gt($perUnitDiff, '0.00', 2)) {
            $lineSavings = \App\Support\Decimal::add(
                $lineSavings,
                \App\Support\Decimal::mul($perUnitDiff, $item->quantity, 2),
                2
            );
        }

        $qtyFormatted = rtrim(rtrim(number_format((float) $item->quantity, 3, '.', ''), '0'), '.');
        $unitSymbol = $item->product?->unit?->symbol ?? '';

        $preparedItems[] = [
            'name' => $item->product?->name ?? 'Item',
            'qty' => $qtyFormatted . ($unitSymbol !== '' ? ' ' . $unitSymbol : ''),
            'marked_price' => $markedPrice,
            'our_price' => $ourPrice,
            'line_total' => \App\Support\Decimal::money($item->line_total),
        ];
    }

    $totalSavings = \App\Support\Decimal::add(
        $lineSavings,
        \App\Support\Decimal::money($sale->discount ?? '0.00'),
        2
    );

    $cashierName = strtoupper($sale->creator?->name ?? auth()->user()?->name ?? 'CASHIER');
    $receipt = \App\Models\ReceiptSetting::current();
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

    <!-- Date / Time / Invoice / Cashier -->
    <div class="text-[11px] space-y-0.5 py-0.5 font-serif">
        <div class="flex justify-between gap-2">
            <span>{{ $sale->sold_at->format('Y-M-d') }}</span>
            <span>{{ $sale->sold_at->format('h:i:s A') }}</span>
        </div>
        <div class="flex justify-between gap-2">
            <span class="font-medium">{{ $sale->invoice_no }}</span>
            <span class="uppercase font-medium">{{ $cashierName }}</span>
        </div>
        @if($sale->customer)
            <div class="flex justify-between gap-2 pt-0.5 text-[11px] font-sans">
                <span>ගැනුම්කරු: {{ $sale->customer->name }}</span>
            </div>
        @endif
    </div>

    <div class="border-t border-slate-900 mt-1.5"></div>

    <!-- Items Table -->
    <table class="w-full border-collapse text-[11px]">
        <thead>
            <tr class="border-b border-slate-900">
                <th class="py-1 text-left font-medium">ප්‍රමාණය</th>
                <th class="py-1 text-right font-medium">- &nbsp; මිල &nbsp; -</th>
                <th class="py-1 text-right font-medium">අපේ මිල &nbsp; -</th>
                <th class="py-1 text-right font-medium">එකතුව</th>
            </tr>
        </thead>
        <tbody>
            @foreach($preparedItems as $line)
                <tr>
                    <td colspan="4" class="pt-1.5 pb-0.5 text-left font-bold text-slate-950 text-[12px]">
                        {{ $line['name'] }}
                    </td>
                </tr>
                <tr>
                    <td class="pb-1 text-left font-serif font-semibold">{{ $line['qty'] }}</td>
                    <td class="pb-1 text-right font-serif tabular-nums">{{ \App\Support\Decimal::format($line['marked_price'], 2) }}</td>
                    <td class="pb-1 text-right font-serif tabular-nums">{{ \App\Support\Decimal::format($line['our_price'], 2) }}</td>
                    <td class="pb-1 text-right font-serif font-semibold tabular-nums">{{ \App\Support\Decimal::format($line['line_total'], 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="border-t border-slate-900 my-1.5"></div>

    <!-- Totals -->
    <div class="pl-10 space-y-1 text-[12px] py-0.5">
        <div class="flex justify-between">
            <span>එකතුව</span>
            <span class="font-serif font-semibold tabular-nums">{{ \App\Support\Decimal::format($sale->total, 2) }}</span>
        </div>
        <div class="flex justify-between">
            <span>ලැබුණ ගණන</span>
            <span class="font-serif font-semibold tabular-nums">{{ \App\Support\Decimal::format($tenderedVal, 2) }}</span>
        </div>
        <div class="flex justify-between">
            <span>ඉතිරි මුදල</span>
            <span class="font-serif font-semibold tabular-nums">{{ \App\Support\Decimal::format($changeVal, 2) }}</span>
        </div>
        @if(\App\Support\Decimal::gt($sale->balance_amount, '0.00', 2))
            <div class="flex justify-between font-bold text-rose-700 print:text-black">
                <span>හිඟ මුදල (ණය)</span>
                <span class="font-serif tabular-nums">{{ \App\Support\Decimal::format($sale->balance_amount, 2) }}</span>
            </div>
        @endif
    </div>

    <div class="border-t border-slate-900 my-1.5"></div>

    <!-- Customer Savings / Profit -->
    <div class="flex justify-between items-baseline py-1 px-1">
        <span class="text-[12px] font-semibold">ඔබට ලැබුණ ලාභය &nbsp;-</span>
        <span class="text-[17px] font-extrabold font-serif tabular-nums">{{ \App\Support\Decimal::format($totalSavings, 2) }}</span>
    </div>

    <!-- Double Rule -->
    <div class="border-t border-b border-slate-900 h-[3px] my-1.5"></div>

    <!-- Thank You Greeting -->
    @if($receipt['thank_you'] !== '')
        <div class="text-center text-[11px] font-semibold tracking-wide py-0.5">
            ........... {{ $receipt['thank_you'] }} ...........
        </div>

        <div class="border-t border-slate-900 my-1.5"></div>
    @endif

    <!-- Software Credit -->
    @if($receipt['software_by'] !== '')
        <div class="text-center text-[10px] font-serif tracking-wide text-slate-900 pt-0.5">
            {{ $receipt['software_by'] }}
        </div>
    @endif
</div>
