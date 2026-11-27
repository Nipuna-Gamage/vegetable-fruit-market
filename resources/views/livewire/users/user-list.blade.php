<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">Staff & User Management</h1>
            <p class="text-sm text-slate-500">Manage cashier, manager, and administrator logins and access roles</p>
        </div>
        <button wire:click="openCreateModal" class="rounded-lg bg-emerald-600 px-4 py-2.5 font-semibold text-white shadow-sm hover:bg-emerald-500 transition">
            + New User Account
        </button>
    </div>

    @if (session()->has('success'))
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 p-4 text-sm font-medium text-emerald-800">
            {{ session('success') }}
        </div>
    @endif

    <div class="rounded-xl bg-white p-4 shadow-sm border border-slate-200">
        <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search by name or email..."
               class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
    </div>

    <div class="rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
        <table class="w-full text-left text-sm">
            <thead class="bg-slate-50 border-b text-xs font-semibold uppercase text-slate-500">
                <tr>
                    <th class="p-3">User Name</th>
                    <th class="p-3">Email Address</th>
                    <th class="p-3">Assigned Role</th>
                    <th class="p-3">Registered</th>
                    <th class="p-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($users as $user)
                    <tr class="hover:bg-slate-50">
                        <td class="p-3 font-semibold text-slate-900">{{ $user->name }}</td>
                        <td class="p-3 text-slate-600">{{ $user->email }}</td>
                        <td class="p-3">
                            @foreach($user->roles as $r)
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium
                                    {{ $r->name === 'admin' ? 'bg-purple-100 text-purple-800' : ($r->name === 'manager' ? 'bg-blue-100 text-blue-800' : 'bg-emerald-100 text-emerald-800') }}">
                                    {{ ucfirst($r->name) }}
                                </span>
                            @endforeach
                        </td>
                        <td class="p-3 text-xs text-slate-500">{{ $user->created_at->format('M d, Y') }}</td>
                        <td class="p-3 text-right">
                            <button wire:click="openEditModal({{ $user->id }})" class="text-xs font-semibold text-emerald-600 hover:text-emerald-800 underline">
                                Edit & Permissions
                            </button>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div class="p-4 border-t border-slate-200">
            {{ $users->links() }}
        </div>
    </div>

    <!-- User Modal -->
    @if($showModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl space-y-4">
                <div class="flex justify-between items-start border-b pb-3">
                    <h2 class="text-lg font-bold text-slate-900">{{ $editingUserId ? 'Edit User' : 'Create User Account' }}</h2>
                    <button wire:click="closeModal" class="text-slate-400 hover:text-slate-600">✕</button>
                </div>
                <form wire:submit.prevent="saveUser" class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Full Name *</label>
                        <input type="text" wire:model="name" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none" required>
                        @error('name') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Email Address *</label>
                        <input type="email" wire:model="email" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none" required>
                        @error('email') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Password {{ $editingUserId ? '(leave blank to keep current)' : '*' }}</label>
                        <input type="password" wire:model="password" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                        @error('password') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Role & Permissions *</label>
                        <select wire:model="role" class="w-full rounded-lg border border-slate-300 p-2 text-sm focus:border-emerald-500 focus:outline-none">
                            <option value="cashier">Cashier (POS & Sales)</option>
                            <option value="manager">Manager (Inventory, Receiving, Payments, Reports)</option>
                            <option value="admin">Admin (Full System Access)</option>
                        </select>
                    </div>
                    <div class="flex justify-end gap-2 pt-3 border-t">
                        <button type="button" wire:click="closeModal" class="rounded-lg border px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Cancel</button>
                        <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-4 py-2 text-xs font-semibold text-white disabled:opacity-50">
                            Save User
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
