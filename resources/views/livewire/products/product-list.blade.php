<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">Products Catalog</h1>
            <p class="text-sm text-slate-500">Manage agricultural products, measurement units, and active catalog items</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('categories-units') }}" class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 px-4 py-2.5 font-semibold text-slate-700 shadow-sm transition">
                Manage Categories & Units
            </a>
            <button wire:click="openCreateModal" class="rounded-lg bg-emerald-600 px-4 py-2.5 font-semibold text-white shadow-sm hover:bg-emerald-500 transition">
                + Add Product
            </button>
        </div>
    </div>

    @if (session()->has('success'))
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 p-4 text-sm font-medium text-emerald-800">
            {{ session('success') }}
        </div>
    @endif

    <!-- Filters -->
    <div class="rounded-xl bg-white p-4 shadow-sm border border-slate-200 flex flex-wrap gap-4 items-center">
        <div class="flex-1 min-w-[200px]">
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search by product name or SKU..."
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
        </div>
        <div>
            <select wire:model.live="category_id" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                <option value="">All Categories</option>
                @foreach($categories as $cat)
                    <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <select wire:model.live="status" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                <option value="all">All Status</option>
                <option value="active">Active Only</option>
                <option value="inactive">Inactive Only</option>
            </select>
        </div>
    </div>

    <!-- Product Cards Grid -->
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @forelse($products as $prod)
            @php
                $totalStock = $prod->batches->sum(fn($b) => (float)$b->remaining_quantity);
            @endphp
            <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200 hover:border-emerald-400 transition flex flex-col justify-between">
                <div>
                    <div class="flex justify-between items-start mb-2">
                        <div>
                            <span class="text-xs uppercase font-semibold tracking-wider text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded">
                                {{ $prod->category->name ?? 'General' }}
                            </span>
                            <h3 class="font-bold text-slate-900 text-lg mt-1">{{ $prod->name }}</h3>
                        </div>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $prod->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                            {{ $prod->is_active ? 'Active' : 'Inactive' }}
                        </span>
                    </div>
                    <p class="text-xs text-slate-500 mb-4">
                        SKU: <span class="font-mono">{{ $prod->sku ?? 'N/A' }}</span> · Unit: <strong>{{ $prod->unit->name }} ({{ $prod->unit->symbol }})</strong>
                    </p>
                </div>

                <div class="border-t border-slate-100 pt-3">
                    <div class="flex justify-between items-center text-xs mb-3">
                        <span class="text-slate-500">Available Stock:</span>
                        <span class="font-bold text-sm {{ $totalStock <= 10 ? 'text-rose-600' : 'text-emerald-700' }}">
                            {{ number_format($totalStock, $prod->unit->precision ?? 2) }} {{ $prod->unit->symbol }}
                        </span>
                    </div>
                    <div class="flex justify-between items-center text-xs text-slate-500 mb-3">
                        <span>Active Batches: {{ $prod->batches->where('remaining_quantity', '>', 0)->count() }}</span>
                    </div>
                    <button wire:click="openEditModal({{ $prod->id }})" class="w-full text-center rounded-lg border border-slate-300 hover:bg-slate-50 py-2 text-xs font-semibold text-slate-700">
                        Edit Product Details
                    </button>
                </div>
            </div>
        @empty
            <div class="sm:col-span-3 rounded-xl bg-white p-8 text-center text-slate-500 border border-slate-200">
                No products found matching criteria.
            </div>
        @endforelse
    </div>

    <div>
        {{ $products->links() }}
    </div>

    <!-- Product Modal -->
    @if($showModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl space-y-4">
                <div class="flex justify-between items-start border-b pb-3">
                    <h2 class="text-lg font-bold text-slate-900">{{ $editingProductId ? 'Edit Product' : 'Add New Product' }}</h2>
                    <button wire:click="closeModal" class="text-slate-400 hover:text-slate-600">✕</button>
                </div>
                <form wire:submit.prevent="save" class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Product Name *</label>
                        <input type="text" wire:model="name" placeholder="e.g. Tomatoes (Country)" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none" required>
                        @error('name') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">SKU / Code</label>
                            <input type="text" wire:model="sku" placeholder="e.g. VEG-TOMATO" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                            @error('sku') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Category</label>
                            <select wire:model="prod_category_id" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                                <option value="">None</option>
                                @foreach($categories as $cat)
                                    <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Measurement Unit *</label>
                        <select wire:model="prod_unit_id" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none" required>
                            @foreach($units as $u)
                                <option value="{{ $u->id }}">{{ $u->name }} ({{ $u->symbol }})</option>
                            @endforeach
                        </select>
                        @error('prod_unit_id') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Description</label>
                        <textarea wire:model="description" rows="2" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none"></textarea>
                    </div>
                    <div class="flex items-center gap-2 pt-1">
                        <label class="flex items-center text-xs text-slate-700 cursor-pointer">
                            <input type="checkbox" wire:model="is_active" class="rounded border-slate-300 text-emerald-600 mr-2">
                            Active in POS and Receiving
                        </label>
                    </div>
                    <div class="flex justify-end gap-2 pt-3 border-t">
                        <button type="button" wire:click="closeModal" class="rounded-lg border px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Cancel</button>
                        <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-4 py-2 text-xs font-semibold text-white disabled:opacity-50">
                            {{ $editingProductId ? 'Update Product' : 'Save Product' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
