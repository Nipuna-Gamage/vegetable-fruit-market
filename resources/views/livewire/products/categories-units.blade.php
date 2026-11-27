<div class="mx-auto max-w-7xl space-y-6">
    <div>
        <div class="flex items-center gap-2">
            <a href="{{ route('products.index') }}" class="text-slate-400 hover:text-slate-600 text-sm">← Back to Products</a>
        </div>
        <h1 class="text-2xl font-bold text-slate-800 mt-1">Categories & Measurement Units</h1>
        <p class="text-sm text-slate-500">Configure product categories and units of measurement</p>
    </div>

    @if (session()->has('success'))
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 p-4 text-sm font-medium text-emerald-800">
            {{ session('success') }}
        </div>
    @endif

    <div class="grid gap-6 md:grid-cols-2">
        <!-- Categories Section -->
        <div class="space-y-4">
            <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
                <h2 class="text-lg font-bold text-slate-900 mb-3">{{ $editingCategoryId ? 'Edit Category' : 'Create Category' }}</h2>
                <form wire:submit.prevent="saveCategory" class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Category Name *</label>
                        <input type="text" wire:model="categoryName" placeholder="e.g. Root Vegetables" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none" required>
                        @error('categoryName') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Description</label>
                        <input type="text" wire:model="categoryDescription" placeholder="Optional details..." class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                    </div>
                    <div class="flex gap-2">
                        @if($editingCategoryId)
                            <button type="button" wire:click="cancelCategory" class="rounded-lg border px-3 py-1.5 text-xs font-semibold text-slate-700">Cancel</button>
                        @endif
                        <button type="submit" class="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-4 py-1.5 text-xs font-semibold text-white">
                            {{ $editingCategoryId ? 'Update Category' : 'Save Category' }}
                        </button>
                    </div>
                </form>
            </div>

            <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 border-b text-xs font-semibold uppercase text-slate-500">
                        <tr>
                            <th class="p-3">Category</th>
                            <th class="p-3">Products</th>
                            <th class="p-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($categories as $cat)
                            <tr class="hover:bg-slate-50">
                                <td class="p-3">
                                    <p class="font-semibold text-slate-900">{{ $cat->name }}</p>
                                    @if($cat->description)<p class="text-xs text-slate-500">{{ $cat->description }}</p>@endif
                                </td>
                                <td class="p-3 text-slate-600 text-xs">{{ $cat->products_count }} products</td>
                                <td class="p-3 text-right">
                                    <button wire:click="editCategory({{ $cat->id }})" class="text-xs font-semibold text-emerald-600 hover:text-emerald-800 underline">
                                        Edit
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Units Section -->
        <div class="space-y-4">
            <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
                <h2 class="text-lg font-bold text-slate-900 mb-3">{{ $editingUnitId ? 'Edit Unit' : 'Create Unit of Measure' }}</h2>
                <form wire:submit.prevent="saveUnit" class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Unit Name *</label>
                        <input type="text" wire:model="unitName" placeholder="e.g. Kilogram" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none" required>
                        @error('unitName') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Symbol *</label>
                            <input type="text" wire:model="unitSymbol" placeholder="e.g. kg" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none" required>
                            @error('unitSymbol') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Decimal Precision (0-4) *</label>
                            <input type="number" min="0" max="4" wire:model="unitPrecision" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none" required>
                            @error('unitPrecision') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div class="flex gap-2">
                        @if($editingUnitId)
                            <button type="button" wire:click="cancelUnit" class="rounded-lg border px-3 py-1.5 text-xs font-semibold text-slate-700">Cancel</button>
                        @endif
                        <button type="submit" class="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-4 py-1.5 text-xs font-semibold text-white">
                            {{ $editingUnitId ? 'Update Unit' : 'Save Unit' }}
                        </button>
                    </div>
                </form>
            </div>

            <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 border-b text-xs font-semibold uppercase text-slate-500">
                        <tr>
                            <th class="p-3">Name</th>
                            <th class="p-3">Symbol</th>
                            <th class="p-3">Precision</th>
                            <th class="p-3">Products</th>
                            <th class="p-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($units as $u)
                            <tr class="hover:bg-slate-50">
                                <td class="p-3 font-semibold text-slate-900">{{ $u->name }}</td>
                                <td class="p-3 font-mono font-bold text-emerald-700">{{ $u->symbol }}</td>
                                <td class="p-3 text-slate-600 text-xs">{{ $u->precision }} decimals</td>
                                <td class="p-3 text-slate-600 text-xs">{{ $u->products_count }} products</td>
                                <td class="p-3 text-right">
                                    <button wire:click="editUnit({{ $u->id }})" class="text-xs font-semibold text-emerald-600 hover:text-emerald-800 underline">
                                        Edit
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
