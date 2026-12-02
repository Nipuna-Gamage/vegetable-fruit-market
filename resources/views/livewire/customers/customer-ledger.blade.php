<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <a href="{{ route('customers.index') }}" class="text-slate-400 hover:text-slate-600 text-sm">← ගැනුම්කරුවන් වෙත ආපසු</a>
            <h1 class="text-2xl font-bold text-slate-800 mt-1">{{ $customer->name }} - ගැනුම්කරු ගිණුම</h1>
            <p class="text-sm text-slate-500">දුරකථන: {{ $customer->phone ?? 'N/A' }} · NIC/BR: {{ $customer->nic_or_br ?? 'N/A' }} · ණය සීමාව: Rs {{ \App\Support\Decimal::format($customer->credit_limit, 2) }}</p>
        </div>
        @can('manage customers')
        <button wire:click="openPaymentModal" class="rounded-lg bg-emerald-600 px-4 py-2.5 font-semibold text-white shadow-sm hover:bg-emerald-500 transition">
            + ණය ගෙවීමක් ලබාගන්න
        </button>
        @endcan
    </div>

    @if (session()->has('success'))
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 p-4 text-sm font-medium text-emerald-800">
            {{ session('success') }}
        </div>
    @endif

    <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200 max-w-md">
        <p class="text-xs font-medium text-slate-500">ලැබිය යුතු මුළු ණය ශේෂය</p>
        <p class="mt-2 text-2xl font-bold {{ \App\Support\Decimal::gt($customer->balance, '0.00', 2) ? 'text-rose-600' : 'text-emerald-700' }}">
            Rs {{ \App\Support\Decimal::format($customer->balance, 2) }}
        </p>
    </div>

    <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
        <div class="p-4 border-b bg-slate-50">
            <h2 class="text-base font-bold text-slate-800">ගිණුම් ප්‍රකාශය (Customer Ledger)</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 border-b text-xs font-semibold text-slate-500">
                    <tr>
                        <th class="p-3">දිනය</th>
                        <th class="p-3">වර්ගය</th>
                        <th class="p-3">විස්තරය</th>
                        <th class="p-3 text-right">Debit (මිලදී ගැනීම්)</th>
                        <th class="p-3 text-right">Credit (ගෙවීම් / Void)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($ledger as $entry)
                        <tr class="hover:bg-slate-50">
                            <td class="p-3 text-slate-600">{{ $entry->entry_date->format('M d, Y') }}</td>
                            <td class="p-3"><span class="px-2 py-0.5 rounded text-xs font-medium bg-slate-100 text-slate-800">{{ ucfirst($entry->entry_type) }}</span></td>
                            <td class="p-3 text-slate-700">{{ $entry->description }}</td>
                            <td class="p-3 text-right font-medium">{{ \App\Support\Decimal::gt($entry->debit, '0.00', 2) ? 'Rs ' . \App\Support\Decimal::format($entry->debit, 2) : '-' }}</td>
                            <td class="p-3 text-right font-medium text-emerald-700">{{ \App\Support\Decimal::gt($entry->credit, '0.00', 2) ? 'Rs ' . \App\Support\Decimal::format($entry->credit, 2) : '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="p-6 text-center text-slate-500">ගනුදෙනු වාර්තා නොමැත.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if($showPaymentModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl space-y-4">
                <div class="flex justify-between items-start border-b pb-3">
                    <h2 class="text-lg font-bold text-slate-900">ගැනුම්කරු ගෙවීම සටහන් කරන්න</h2>
                    <button wire:click="closePaymentModal" class="text-slate-400 hover:text-slate-600">✕</button>
                </div>
                <form wire:submit.prevent="submitPayment" class="space-y-3">
                    <div class="rounded-lg bg-slate-50 p-3 text-xs flex justify-between">
                        <span class="text-slate-600">වත්මන් ණය ශේෂය:</span>
                        <span class="font-bold text-rose-700">Rs {{ \App\Support\Decimal::format($customer->balance, 2) }}</span>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">ලැබුණු මුදල (Rs) *</label>
                        <input type="number" step="0.01" min="0.01" wire:model="paymentAmount" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none" required>
                        @error('paymentAmount') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">ක්‍රමය *</label>
                            <select wire:model="paymentMethod" class="w-full rounded-lg border border-slate-300 p-2 text-sm">
                                <option value="cash">මුදල් (Cash)</option>
                                <option value="bank">බැංකු (Bank)</option>
                                <option value="card">කාඩ් (Card)</option>
                                <option value="cheque">චෙක්පත්</option>
                                <option value="other">වෙනත්</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Reference #</label>
                            <input type="text" wire:model="paymentReference" class="w-full rounded-lg border border-slate-300 p-2 text-sm">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">සටහන්</label>
                        <input type="text" wire:model="paymentNotes" class="w-full rounded-lg border border-slate-300 p-2 text-sm">
                    </div>
                    <div class="flex justify-end gap-2 pt-3 border-t">
                        <button type="button" wire:click="closePaymentModal" class="rounded-lg border px-4 py-2 text-xs font-semibold text-slate-700">අවලංගු කරන්න</button>
                        <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-4 py-2 text-xs font-semibold text-white">ගෙවීම සුරකින්න</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
