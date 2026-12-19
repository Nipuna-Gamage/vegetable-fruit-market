<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">ගැනුම්කරුවන් කළමනාකරණය (Buyers / Customers)</h1>
            <p class="text-sm text-slate-500">තොග හා සිල්ලර ගැනුම්කරුවන්, ණය සීමාවන් සහ ගිණුම් ශේෂයන්</p>
        </div>
        @can('manage customers')
        <button wire:click="openCreateModal" class="rounded-lg bg-emerald-600 px-4 py-2.5 font-semibold text-white shadow-sm hover:bg-emerald-500 transition">
            + නව ගැනුම්කරුවෙකු
        </button>
        @endcan
    </div>

    @if (session()->has('success'))
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 p-4 text-sm font-medium text-emerald-800">
            {{ session('success') }}
        </div>
    @endif

    <div class="rounded-xl bg-white p-4 shadow-sm border border-slate-200 flex flex-wrap gap-4 items-center">
        <div class="flex-1 min-w-[200px]">
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="නම, දුරකථන හෝ NIC/BR මගින් සොයන්න..."
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
        </div>
        <div>
            <select wire:model.live="typeFilter" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                <option value="all">සියලුම වර්ග (All Types)</option>
                <option value="wholesale">තොග ගන්න අය (Wholesale)</option>
                <option value="retail">සිල්ලර ගැනුම්කරුවන් (Retail)</option>
            </select>
        </div>
        <div>
            <select wire:model.live="status" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                <option value="all">සියලුම ගැනුම්කරුවන්</option>
                <option value="active">සක්‍රීය (Active)</option>
                <option value="inactive">අක්‍රීය (Inactive)</option>
            </select>
        </div>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @forelse($customers as $customer)
            <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200 hover:border-emerald-400 transition flex flex-col justify-between">
                <div>
                    <div class="flex justify-between items-start gap-2 mb-2">
                        <div>
                            <h3 class="font-bold text-slate-900 text-lg">{{ $customer->name }}</h3>
                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold {{ ($customer->customer_type ?? 'retail') === 'wholesale' ? 'bg-indigo-100 text-indigo-800' : 'bg-slate-100 text-slate-600' }}">
                                {{ ($customer->customer_type ?? 'retail') === 'wholesale' ? 'තොග ගැනුම්කරු (Wholesale)' : 'සිල්ලර (Retail)' }}
                            </span>
                        </div>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $customer->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                            {{ $customer->is_active ? 'සක්‍රීය' : 'අක්‍රීය' }}
                        </span>
                    </div>
                    <div class="space-y-1 text-xs text-slate-500 mb-4">
                        @if($customer->phone) <p>📞 {{ $customer->phone }}</p> @endif
                        @if($customer->nic_or_br) <p>🪪 NIC/BR: {{ $customer->nic_or_br }}</p> @endif
                        @if($customer->address) <p>📍 {{ $customer->address }}</p> @endif
                        <p>💳 ණය සීමාව: Rs {{ \App\Support\Decimal::format($customer->credit_limit, 2) }}</p>
                    </div>
                </div>

                <div class="border-t border-slate-100 pt-3">
                    <div class="flex justify-between items-center text-xs mb-3">
                        <span class="text-slate-500">ලැබිය යුතු ශේෂය (Receivable):</span>
                        <span class="font-bold text-sm {{ \App\Support\Decimal::gt($customer->balance, '0.00', 2) ? 'text-rose-600' : 'text-emerald-700' }}">
                            Rs {{ \App\Support\Decimal::format($customer->balance, 2) }}
                        </span>
                    </div>
                    <div class="flex gap-2">
                        <a href="{{ route('customers.show', $customer->id) }}" class="flex-1 text-center rounded-lg bg-emerald-50 hover:bg-emerald-100 py-2 text-xs font-semibold text-emerald-700 transition">
                            ගිණුම සහ බිල්පත්
                        </a>
                        @can('manage customers')
                        <button wire:click="openEditModal({{ $customer->id }})" class="rounded-lg border border-slate-300 hover:bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-700">
                            සංස්කරණය
                        </button>
                        @endcan
                    </div>
                </div>
            </div>
        @empty
            <div class="sm:col-span-3 rounded-xl bg-white p-8 text-center text-slate-500 border border-slate-200">
                ගැනුම්කරුවන් කිසිවෙකු හමු නොවීය.
            </div>
        @endforelse
    </div>

    <div>
        {{ $customers->links() }}
    </div>

    @if($showModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl space-y-4">
                <div class="flex justify-between items-start border-b pb-3">
                    <h2 class="text-lg font-bold text-slate-900">{{ $editingCustomerId ? 'ගැනුම්කරු සංස්කරණය' : 'නව ගැනුම්කරුවෙකු' }}</h2>
                    <button wire:click="closeModal" class="text-slate-400 hover:text-slate-600">✕</button>
                </div>
                <form wire:submit.prevent="save" class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">නම / ව්‍යාපාර නාමය *</label>
                        <input type="text" wire:model="name" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none" required>
                        @error('name') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">ගැනුම්කරු වර්ගය *</label>
                        <select wire:model="customer_type" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                            <option value="wholesale">තොග ගන්න අය (Wholesale Buyer)</option>
                            <option value="retail">සිල්ලර ගැනුම්කරු (Retail Buyer)</option>
                        </select>
                        @error('customer_type') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">දුරකථන</label>
                            <input type="text" wire:model="phone" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">NIC / BR අංකය</label>
                            <input type="text" wire:model="nic_or_br" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">ණය සීමාව (Credit Limit Rs, 0 = අසීමිත)</label>
                        <input type="number" step="0.01" min="0" wire:model="credit_limit" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none" required>
                        @error('credit_limit') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">ලිපිනය</label>
                        <textarea wire:model="address" rows="2" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none"></textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">සටහන්</label>
                        <input type="text" wire:model="notes" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                    </div>
                    <div class="flex items-center gap-2 pt-1">
                        <label class="flex items-center text-xs text-slate-700 cursor-pointer">
                            <input type="checkbox" wire:model="is_active" class="rounded border-slate-300 text-emerald-600 mr-2">
                            සක්‍රීය ගිණුමක්
                        </label>
                    </div>
                    <div class="flex justify-end gap-2 pt-3 border-t">
                        <button type="button" wire:click="closeModal" class="rounded-lg border px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">අවලංගු කරන්න</button>
                        <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-4 py-2 text-xs font-semibold text-white disabled:opacity-50">
                            සුරකින්න
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
