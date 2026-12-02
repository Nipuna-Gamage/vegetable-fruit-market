<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">ගොවීන් කළමනාකරණය</h1>
            <p class="text-sm text-slate-500">ලියාපදිංචි ගොවීන්, සැපයුම් සහ ගිණුම් ශේෂයන් කළමනාකරණය</p>
        </div>
        <button wire:click="openCreateModal" class="rounded-lg bg-emerald-600 px-4 py-2.5 font-semibold text-white shadow-sm hover:bg-emerald-500 transition">
            + නව ගොවියෙකු එක් කරන්න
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
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="නම, දුරකථන අංකය හෝ NIC මගින් සොයන්න..."
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
        </div>
        <div>
            <select wire:model.live="status" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                <option value="all">සියලුම ගොවීන්</option>
                <option value="active">සක්‍රීය (Active)</option>
                <option value="inactive">අක්‍රීය (Inactive)</option>
            </select>
        </div>
    </div>

    <!-- Farmer Cards Grid -->
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @forelse($farmers as $farmer)
            <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200 hover:border-emerald-400 transition flex flex-col justify-between">
                <div>
                    <div class="flex justify-between items-start mb-2">
                        <h3 class="font-bold text-slate-900 text-lg">{{ $farmer->name }}</h3>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $farmer->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                            {{ $farmer->is_active ? 'සක්‍රීය' : 'අක්‍රීය' }}
                        </span>
                    </div>
                    <div class="space-y-1 text-xs text-slate-500 mb-4">
                        @if($farmer->phone) <p>📞 {{ $farmer->phone }}</p> @endif
                        @if($farmer->nic) <p>🪪 NIC: {{ $farmer->nic }}</p> @endif
                        @if($farmer->address) <p>📍 {{ $farmer->address }}</p> @endif
                    </div>
                </div>

                <div class="border-t border-slate-100 pt-3">
                    <div class="flex justify-between items-center text-xs mb-3">
                        <span class="text-slate-500">ගෙවිය යුතු ශේෂය:</span>
                        <span class="font-bold text-sm {{ \App\Support\Decimal::gt($farmer->balance, '0.00', 2) ? 'text-rose-600' : 'text-emerald-700' }}">
                            Rs {{ \App\Support\Decimal::format($farmer->balance, 2) }}
                        </span>
                    </div>
                    <div class="flex gap-2">
                        <a href="{{ route('farmers.show', $farmer->id) }}" class="flex-1 text-center rounded-lg bg-emerald-50 hover:bg-emerald-100 py-2 text-xs font-semibold text-emerald-700 transition">
                            ගිණුම සහ Batch බලන්න
                        </a>
                        <button wire:click="openEditModal({{ $farmer->id }})" class="rounded-lg border border-slate-300 hover:bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-700">
                            සංස්කරණය
                        </button>
                    </div>
                </div>
            </div>
        @empty
            <div class="sm:col-span-3 rounded-xl bg-white p-8 text-center text-slate-500 border border-slate-200">
                සෙවුමට ගැලපෙන ගොවීන් හමු නොවීය.
            </div>
        @endforelse
    </div>

    <div>
        {{ $farmers->links() }}
    </div>

    <!-- Create/Edit Modal -->
    @if($showModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl space-y-4">
                <div class="flex justify-between items-start border-b pb-3">
                    <h2 class="text-lg font-bold text-slate-900">{{ $editingFarmerId ? 'ගොවියා සංස්කරණය' : 'නව ගොවියෙකු ලියාපදිංචි කරන්න' }}</h2>
                    <button wire:click="closeModal" class="text-slate-400 hover:text-slate-600">✕</button>
                </div>
                <form wire:submit.prevent="save" class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">සම්පූර්ණ නම *</label>
                        <input type="text" wire:model="name" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none" required>
                        @error('name') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">දුරකථන අංකය</label>
                            <input type="text" wire:model="phone" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                            @error('phone') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">NIC / හැඳුනුම්පත</label>
                            <input type="text" wire:model="nic" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                            @error('nic') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">ලිපිනය / ප්‍රදේශය</label>
                        <textarea wire:model="address" rows="2" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none"></textarea>
                        @error('address') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">සටහන් (Notes)</label>
                        <input type="text" wire:model="notes" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                    </div>
                    <div class="flex items-center gap-2 pt-1">
                        <label class="flex items-center text-xs text-slate-700 cursor-pointer">
                            <input type="checkbox" wire:model="is_active" class="rounded border-slate-300 text-emerald-600 mr-2">
                            සක්‍රීය ගිණුමක් (Active)
                        </label>
                    </div>
                    <div class="flex justify-end gap-2 pt-3 border-t">
                        <button type="button" wire:click="closeModal" class="rounded-lg border px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">අවලංගු කරන්න</button>
                        <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-4 py-2 text-xs font-semibold text-white disabled:opacity-50">
                            {{ $editingFarmerId ? 'යාවත්කාලීන කරන්න' : 'සුරකින්න' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
