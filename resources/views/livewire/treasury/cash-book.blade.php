<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">මුදල් පොත (Cash Book / Registry)</h1>
            <p class="text-sm text-slate-500">අතේ ඇති මුදල් ලැබීම්, ගෙවීම්, වියදම් සහ බැංකු තැන්පතු</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @can('export reports')
            <a href="{{ route('reports.export.pdf', ['tab' => 'cashbook', 'from' => $fromDate, 'to' => $toDate]) }}"
               class="rounded-lg border border-rose-300 bg-rose-50 hover:bg-rose-100 px-3 py-2.5 text-xs font-semibold text-rose-700 shadow-sm">
                📄 PDF
            </a>
            <a href="{{ route('reports.export.excel', ['tab' => 'cashbook', 'from' => $fromDate, 'to' => $toDate]) }}"
               class="rounded-lg border border-emerald-300 bg-emerald-50 hover:bg-emerald-100 px-3 py-2.5 text-xs font-semibold text-emerald-700 shadow-sm">
                📊 Excel
            </a>
            @endcan
            @can('close daily cash')
            <a href="{{ route('cash-closing') }}" class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 px-4 py-2.5 text-xs font-semibold text-slate-700 shadow-sm">
                දෛනික මුදල් පියවීම
            </a>
            @endcan
            <button wire:click="openModal" class="rounded-lg bg-emerald-600 px-4 py-2.5 text-xs font-semibold text-white shadow-sm hover:bg-emerald-500 transition">
                + අතින් මුදල් සටහනක් (Manual Entry)
            </button>
        </div>
    </div>

    @if (session()->has('success'))
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 p-4 text-sm font-medium text-emerald-800">
            {{ session('success') }}
        </div>
    @endif

    <div class="grid gap-4 sm:grid-cols-3">
        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <p class="text-xs font-medium text-slate-500">වත්මන් අතේ ඇති මුදල් ශේෂය (Drawer)</p>
            <p class="mt-2 text-2xl font-bold text-emerald-700">Rs {{ \App\Support\Decimal::format($currentDrawerBalance, 2) }}</p>
        </div>
        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <p class="text-xs font-medium text-slate-500">තෝරාගත් කාලයේ ලැබීම් (Cash In)</p>
            <p class="mt-2 text-2xl font-bold text-slate-900">Rs {{ \App\Support\Decimal::format($periodIn, 2) }}</p>
        </div>
        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <p class="text-xs font-medium text-slate-500">තෝරාගත් කාලයේ ගෙවීම් (Cash Out)</p>
            <p class="mt-2 text-2xl font-bold text-rose-600">Rs {{ \App\Support\Decimal::format($periodOut, 2) }}</p>
        </div>
    </div>

    <div class="rounded-xl bg-white p-4 shadow-sm border border-slate-200 flex flex-wrap gap-4 items-center text-sm">
        <select wire:model.live="typeFilter" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
            <option value="all">සියලුම ගනුදෙනු</option>
            <option value="in">ලැබීම් (Cash In)</option>
            <option value="out">ගෙවීම් (Cash Out)</option>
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
                        <th class="p-3">දිනය සහ වේලාව</th>
                        <th class="p-3">වර්ගය</th>
                        <th class="p-3">ප්‍රභේදය</th>
                        <th class="p-3">විස්තරය</th>
                        <th class="p-3">පරිශීලක</th>
                        <th class="p-3 text-right">මුදල</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($entries as $tx)
                        <tr class="hover:bg-slate-50">
                            <td class="p-3 text-slate-600">{{ $tx->transaction_date->format('Y-m-d h:i A') }}</td>
                            <td class="p-3">
                                <span class="px-2 py-0.5 rounded text-xs font-semibold {{ $tx->type === 'in' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                                    {{ $tx->type === 'in' ? 'IN (+)' : 'OUT (-)' }}
                                </span>
                            </td>
                            <td class="p-3 text-xs font-mono text-slate-600">{{ $tx->category }}</td>
                            <td class="p-3 text-slate-800">{{ $tx->description }}</td>
                            <td class="p-3 text-xs text-slate-500">{{ $tx->creator->name ?? 'System' }}</td>
                            <td class="p-3 text-right font-bold font-mono {{ $tx->type === 'in' ? 'text-emerald-700' : 'text-rose-600' }}">
                                {{ $tx->type === 'in' ? '+' : '-' }} Rs {{ \App\Support\Decimal::format($tx->amount, 2) }}
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-6 text-center text-slate-500">මුදල් ගනුදෙනු කිසිවක් නොමැත.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-200">{{ $entries->links() }}</div>
    </div>

    @if($showModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl space-y-4">
                <div class="flex justify-between items-start border-b pb-3">
                    <h2 class="text-lg font-bold text-slate-900">අතින් මුදල් සටහනක් (Cash Entry)</h2>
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
                            <select wire:model.live="type" class="w-full rounded-lg border border-slate-300 p-2 text-sm">
                                <option value="in">ලැබීමක් (Cash In)</option>
                                <option value="out">ගෙවීමක් / තැන්පතුවක් (Cash Out)</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">ප්‍රභේදය *</label>
                        <select wire:model.live="category" class="w-full rounded-lg border border-slate-300 p-2 text-sm">
                            @if($type === 'in')
                                <option value="opening_float">ආරම්භක අතමාරු මුදල (Opening Float)</option>
                                <option value="manual_in">වෙනත් මුදල් ලැබීමක්</option>
                            @else
                                <option value="deposit_to_bank">බැංකුවට තැන්පත් කිරීම (Deposit to Bank)</option>
                                <option value="manual_out">වෙනත් මුදල් ඉවත් කිරීමක්</option>
                            @endif
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">මුදල (Rs) *</label>
                        <input type="number" step="0.01" min="0.01" wire:model="amount" class="w-full rounded-lg border border-slate-300 p-2 text-sm" required>
                        @error('amount') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                        @error('transaction_date') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    @if($category === 'deposit_to_bank')
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block text-xs font-medium text-slate-700 mb-1">බැංකුව</label>
                                <input type="text" wire:model="bank_name" placeholder="BOC / Commercial..." class="w-full rounded-lg border border-slate-300 p-2 text-sm">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-700 mb-1">Slip / Ref #</label>
                                <input type="text" wire:model="reference" class="w-full rounded-lg border border-slate-300 p-2 text-sm">
                            </div>
                        </div>
                    @endif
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
