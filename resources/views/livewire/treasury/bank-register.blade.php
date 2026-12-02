<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">බැංකු ගෙවීම් ලේඛනය (Bank Register)</h1>
            <p class="text-sm text-slate-500">බැංකු හුවමාරු, කාඩ්පත් සහ චෙක්පත් ගනුදෙනු</p>
        </div>
        <button wire:click="openModal" class="rounded-lg bg-emerald-600 px-4 py-2.5 text-xs font-semibold text-white shadow-sm hover:bg-emerald-500 transition">
            + නව බැංකු ගනුදෙනුවක්
        </button>
    </div>

    @if (session()->has('success'))
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 p-4 text-sm font-medium text-emerald-800">
            {{ session('success') }}
        </div>
    @endif
    @if (session()->has('error'))
        <div class="rounded-lg bg-rose-50 border border-rose-200 p-4 text-sm font-medium text-rose-800">
            {{ session('error') }}
        </div>
    @endif

    <div class="grid gap-4 sm:grid-cols-3">
        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <p class="text-xs font-medium text-slate-500">Cleared ලැබීම්</p>
            <p class="mt-2 text-2xl font-bold text-emerald-700">Rs {{ \App\Support\Decimal::format($clearedIn, 2) }}</p>
        </div>
        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <p class="text-xs font-medium text-slate-500">ශුද්ධ බැංකු ශේෂය (Cleared Net)</p>
            <p class="mt-2 text-2xl font-bold text-slate-900">Rs {{ \App\Support\Decimal::format($netCleared, 2) }}</p>
        </div>
        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <p class="text-xs font-medium text-slate-500">අනුමත වීමට ඇති (Pending Cheques)</p>
            <p class="mt-2 text-2xl font-bold text-amber-700">Rs {{ \App\Support\Decimal::format($pendingAmount, 2) }}</p>
        </div>
    </div>

    <div class="rounded-xl bg-white p-4 shadow-sm border border-slate-200 flex flex-wrap gap-4 items-center text-sm">
        <select wire:model.live="channelFilter" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
            <option value="all">සියලු මාධ්‍ය (Bank/Card/Cheque)</option>
            <option value="bank">Bank</option>
            <option value="card">Card</option>
            <option value="cheque">Cheque</option>
        </select>
        <select wire:model.live="statusFilter" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
            <option value="all">සියලු තත්ත්වයන්</option>
            <option value="cleared">Cleared</option>
            <option value="pending">Pending</option>
            <option value="bounced">Bounced</option>
        </select>
        <div class="flex items-center gap-2 text-slate-600">
            <span>සිට:</span>
            <input type="date" wire:model.live="fromDate" class="rounded-lg border border-slate-300 px-2 py-1.5 text-sm">
            <span>දක්වා:</span>
            <input type="date" wire:model.live="toDate" class="rounded-lg border border-slate-300 px-2 py-1.5 text-sm">
        </div>
    </div>

    <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 border-b text-xs font-semibold text-slate-500">
                    <tr>
                        <th class="p-3">දිනය</th>
                        <th class="p-3">මාධ්‍යය / Ref</th>
                        <th class="p-3">වර්ගය</th>
                        <th class="p-3">විස්තරය</th>
                        <th class="p-3">තත්ත්වය</th>
                        <th class="p-3 text-right">මුදල</th>
                        <th class="p-3 text-right">ක්‍රියා</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($entries as $tx)
                        <tr class="hover:bg-slate-50">
                            <td class="p-3 text-slate-600">{{ $tx->transaction_date->format('Y-m-d h:i A') }}</td>
                            <td class="p-3 text-xs">
                                <span class="font-bold uppercase text-slate-800">{{ $tx->channel }}</span>
                                @if($tx->bank_name)<span class="block text-slate-500">{{ $tx->bank_name }}</span>@endif
                                @if($tx->reference)<span class="block font-mono text-slate-500">Ref: {{ $tx->reference }}</span>@endif
                            </td>
                            <td class="p-3">
                                <span class="px-2 py-0.5 rounded text-xs font-semibold {{ $tx->type === 'in' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                                    {{ $tx->type === 'in' ? 'IN' : 'OUT' }}
                                </span>
                            </td>
                            <td class="p-3 text-slate-800">{{ $tx->description }}</td>
                            <td class="p-3">
                                <span class="px-2 py-0.5 rounded text-xs font-semibold {{ $tx->status === 'cleared' ? 'bg-emerald-100 text-emerald-800' : ($tx->status === 'pending' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800') }}">
                                    {{ ucfirst($tx->status) }}
                                </span>
                            </td>
                            <td class="p-3 text-right font-bold font-mono {{ $tx->type === 'in' ? 'text-emerald-700' : 'text-rose-600' }}">
                                {{ $tx->type === 'in' ? '+' : '-' }} Rs {{ \App\Support\Decimal::format($tx->amount, 2) }}
                            </td>
                            <td class="p-3 text-right space-x-2 text-xs">
                                @if($tx->status !== 'cleared')
                                    <button wire:click="markStatus({{ $tx->id }}, 'cleared')" class="text-emerald-600 font-semibold underline">Clear</button>
                                @endif
                                @if($tx->status === 'pending')
                                    <button wire:click="markStatus({{ $tx->id }}, 'bounced')" class="text-rose-600 font-semibold underline">Bounce</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="p-6 text-center text-slate-500">බැංකු ගනුදෙනු වාර්තා නොමැත.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t">{{ $entries->links() }}</div>
    </div>

    @if($showModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl space-y-4">
                <div class="flex justify-between items-start border-b pb-3">
                    <h2 class="text-lg font-bold text-slate-900">බැංකු ගනුදෙනුවක් එක් කරන්න</h2>
                    <button wire:click="closeModal" class="text-slate-400 hover:text-slate-600">✕</button>
                </div>
                <form wire:submit.prevent="saveEntry" class="space-y-3">
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">දිනය *</label>
                            <input type="datetime-local" wire:model="transaction_date" class="w-full rounded-lg border border-slate-300 p-2 text-sm" required>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">දිශාව *</label>
                            <select wire:model="type" class="w-full rounded-lg border border-slate-300 p-2 text-sm">
                                <option value="in">ලැබීමක් (In)</option>
                                <option value="out">ගෙවීමක් (Out)</option>
                            </select>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">මාධ්‍යය *</label>
                            <select wire:model="channel" class="w-full rounded-lg border border-slate-300 p-2 text-sm">
                                <option value="bank">Bank Transfer</option>
                                <option value="card">Card</option>
                                <option value="cheque">Cheque</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">තත්ත්වය *</label>
                            <select wire:model="status" class="w-full rounded-lg border border-slate-300 p-2 text-sm">
                                <option value="cleared">Cleared</option>
                                <option value="pending">Pending</option>
                                <option value="bounced">Bounced</option>
                            </select>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">බැංකුව</label>
                            <input type="text" wire:model="bank_name" class="w-full rounded-lg border border-slate-300 p-2 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Reference / Cheque #</label>
                            <input type="text" wire:model="reference" class="w-full rounded-lg border border-slate-300 p-2 text-sm">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">මුදල (Rs) *</label>
                        <input type="number" step="0.01" min="0.01" wire:model="amount" class="w-full rounded-lg border border-slate-300 p-2 text-sm" required>
                        @error('amount') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">විස්තරය</label>
                        <input type="text" wire:model="description" class="w-full rounded-lg border border-slate-300 p-2 text-sm">
                    </div>
                    <div class="flex justify-end gap-2 pt-3 border-t">
                        <button type="button" wire:click="closeModal" class="rounded-lg border px-4 py-2 text-xs font-semibold text-slate-700">අවලංගු කරන්න</button>
                        <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-4 py-2 text-xs font-semibold text-white">සුරකින්න</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
