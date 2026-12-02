<?php

namespace App\Livewire\Users;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Permission\Models\Role;

class UserList extends Component
{
    use WithPagination;

    public string $search = '';

    public bool $showModal = false;
    public ?int $editingUserId = null;
    public string $name = '';
    public string $email = '';
    public string $password = '';
    public string $role = 'cashier';

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('manage users'), 403);
    }

    public function openCreateModal(): void
    {
        abort_unless(Auth::user()?->can('manage users'), 403);
        $this->reset(['editingUserId', 'name', 'email', 'password']);
        $this->role = 'cashier';
        $this->showModal = true;
    }

    public function openEditModal(int $id): void
    {
        abort_unless(Auth::user()?->can('manage users'), 403);
        $user = User::findOrFail($id);
        $this->editingUserId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->password = '';
        $this->role = $user->roles->first()?->name ?? 'cashier';
        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->reset(['editingUserId', 'name', 'email', 'password']);
    }

    public function saveUser(): void
    {
        abort_unless(Auth::user()?->can('manage users'), 403);

        $this->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|unique:users,email,' . ($this->editingUserId ?? 'NULL'),
            'password' => $this->editingUserId ? 'nullable|min:6' : 'required|min:6',
            'role' => 'required|in:admin,manager,cashier',
        ]);

        $msg = DB::transaction(function () {
            if ($this->editingUserId) {
                $user = User::query()->lockForUpdate()->findOrFail($this->editingUserId);
                $user->name = $this->name;
                $user->email = $this->email;
                if ($this->password) {
                    $user->password = Hash::make($this->password);
                }
                $user->save();
                $user->syncRoles([$this->role]);

                $action = 'user.updated';
                $msg = 'User updated successfully.';
            } else {
                $user = User::create([
                    'name' => $this->name,
                    'email' => $this->email,
                    'password' => Hash::make($this->password),
                ]);
                $user->syncRoles([$this->role]);

                $action = 'user.created';
                $msg = 'User account created successfully.';
            }

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => $action,
                'subject_type' => User::class,
                'subject_id' => $user->id,
                'description' => "User {$user->name} ({$user->email}) assigned role {$this->role}",
                'created_at' => now(),
            ]);

            return $msg;
        });

        session()->flash('success', $msg);
        $this->closeModal();
    }

    public function render()
    {
        $users = User::with('roles')
            ->when($this->search, function ($q) {
                $term = '%' . trim($this->search) . '%';
                $q->where(fn ($sub) => $sub->where('name', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->latest()
            ->paginate(10);

        $roles = Role::all();

        return view('livewire.users.user-list', compact('users', 'roles'))->layout('layouts.app');
    }
}
