<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">ගොවි ගෙවීම් (Farmer Payments)</h1>
            <p class="text-sm text-slate-500">ගොවීන්ට සිදු කළ ගෙවීම් සටහන් කිරීම සහ පරීක්ෂා කිරීම</p>
        </div>
        <button wire:click="openModal()" class="rounded-lg bg-emerald-600 px-4 py-2.5 font-semibold text-white shadow-sm hover:bg-emerald-500 transition">
            + ගොවි ගෙවීමක් සටහන් කරන්න
        </button>
    </div>

    @if (session()->has('success'))
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 p-4 text-sm font-medium text-emerald-800">
            {{ session('success') }}
        </div>
    @endif

    <!-- Filters -->
    <div class="rounded-xl bg-white p-4 shadow-sm border border-slate-200 flex flex-wrap gap-4 items-center">
        <div class="flex-1 min-w-[200px]">
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="ගොවියාගේ නමින් සොයන්න..."
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
        </div>
        <div>
            <select wire:model.live="selectedFarmerId" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                <option value="">සියලුම ගොවීන්</option>
                @foreach($allFarmers as $f)
                    <option value="{{ $f->id }}">{{ $f->name }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <!-- Payments Table -->
    <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 border-b text-xs font-semibold text-slate-500">
                    <tr>
                        <th class="p-3">ගෙවීම් ID</th>
                        <th class="p-3">දිනය</th>
                        <th class="p-3">ගොවියා</th>
                        <th class="p-3">ක්‍රමය</th>
                        <th class="p-3">Reference #</th>
                        <th class="p-3">සටහන්</th>
                        <th class="p-3 text-right">ගෙවූ මුදල</th>
                        <th class="p-3 text-right">ක්‍රියා</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($payments as $p)
                        <tr class="hover:bg-slate-50">
                            <td class="p-3 font-semibold text-slate-900">#{{ $p->id }}</td>
                            <td class="p-3 text-slate-600">{{ $p->paid_at->format('M d, Y h:i A') }}</td>
                            <td class="p-3 font-medium text-slate-900">{{ $p->farmer->name }}</td>
                            <td class="p-3">
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-emerald-100 text-emerald-800">
                                    {{ strtoupper($p->method) }}
                                </span>
                            </td>
                            <td class="p-3 text-slate-600">{{ $p->reference ?? '-' }}</td>
                            <td class="p-3 text-slate-500 text-xs">{{ $p->notes ?? '-' }}</td>
                            <td class="p-3 text-right font-bold text-slate-900">Rs {{ number_format((float)$p->amount, 2) }}</td>
                            <td class="p-3 text-right">
                                <a href="{{ route('farmers.show', $p->farmer_id) }}" class="text-xs font-semibold text-emerald-600 hover:text-emerald-800 underline">
                                    ගිණුම බලන්න
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="p-6 text-center text-slate-500">ගෙවීම් වාර්තා හමු නොවීය.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-200">
            {{ $payments->links() }}
        </div>
    </div>

    <!-- Payment Modal -->
    @if($showPaymentModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl space-y-4">
                <div class="flex justify-between items-start border-b pb-3">
                    <h2 class="text-lg font-bold text-slate-900">ගොවි ගෙවීම සටහන් කරන්න</h2>
                    <button wire:click="closeModal" class="text-slate-400 hover:text-slate-600">✕</button>
                </div>
                <form wire:submit.prevent="savePayment" class="space-y-3">
                    @if($todayCashClosed && $method === 'cash')
                        <div class="rounded-lg bg-amber-50 border border-amber-200 p-2.5 text-xs text-amber-800 leading-relaxed">
                            අද දින ({{ now()->toDateString() }}) දෛනික මුදල් පියවීම (Daily Cash Closing) දැනටමත් අවසන් කර ඇති බැවින් <strong>Cash</strong> මගින් ගෙවිය නොහැක. අදම ගෙවීමට <strong>බැංකු (Bank)</strong> හෝ <strong>චෙක්පත් (Cheque)</strong> තෝරන්න.
                        </div>
                    @endif
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">ගොවියා තෝරන්න *</label>
                        <select wire:model.live="farmer_id" wire:change="onFarmerChange" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none" required>
                            <option value="">-- ගොවියා තෝරන්න --</option>
                            @foreach($allFarmers as $f)
                                <option value="{{ $f->id }}">{{ $f->name }} (ශේෂය: Rs {{ \App\Support\Decimal::format($f->balance, 2) }})</option>
                            @endforeach
                        </select>
                        @error('farmer_id') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">ගෙවන මුදල (Rs) *</label>
                        <input type="number" step="0.01" min="0.01" wire:model="amount" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none" required>
                        @error('amount') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    @can('allow farmer advance')
                    <div class="flex items-center gap-2 pt-1">
                        <label class="flex items-center text-xs text-amber-800 font-medium cursor-pointer">
                            <input type="checkbox" wire:model="is_advance" class="rounded border-slate-300 text-amber-600 mr-2">
                            අත්තිකාරම් ගෙවීමක් ලෙස අනුමත කරන්න (Advance Payment)
                        </label>
                    </div>
                    @endcan
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">ගෙවීමේ ක්‍රමය *</label>
                            <select wire:model.live="method" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                                <option value="cash">මුදල් (Cash)</option>
                                <option value="bank">බැංකු (Bank)</option>
                                <option value="cheque">චෙක්පත් (Cheque)</option>
                            </select>
                            @error('method') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Reference / චෙක්පත් #</label>
                            <input type="text" wire:model="reference" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">සටහන් (Notes)</label>
                        <input type="text" wire:model="notes" placeholder="උදා: කැරට් විකුණුම් පියවීම සඳහා ගෙවීම" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                    </div>
                    <div class="flex justify-end gap-2 pt-3 border-t">
                        <button type="button" wire:click="closeModal" class="rounded-lg border px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">අවලංගු කරන්න</button>
                        <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-4 py-2 text-xs font-semibold text-white disabled:opacity-50">
                            ගෙවීම සුරකින්න
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
