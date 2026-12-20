<?php

namespace App\Livewire\Users;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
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
            'password' => $this->editingUserId
                ? ['nullable', 'string', Password::min(8)]
                : ['required', 'string', Password::min(8)],
            'role' => 'required|in:admin,manager,cashier',
        ]);

        $normalizedEmail = Str::lower(trim($this->email));

        if ($this->editingUserId) {
            if ($this->editingUserId === Auth::id() && $this->role !== 'admin') {
                $this->addError('role', 'ඔබගේම Admin තනතුර ඉවත් කළ නොහැක.');
                return;
            }

            $targetUser = User::findOrFail($this->editingUserId);
            if ($targetUser->hasRole('admin') && $this->role !== 'admin') {
                $otherAdminCount = User::role('admin')->where('id', '!=', $targetUser->id)->count();
                if ($otherAdminCount === 0) {
                    $this->addError('role', 'පද්ධතියේ අවසාන Admin ගිණුමේ තනතුර වෙනස් කළ නොහැක.');
                    return;
                }
            }
        }

        $msg = DB::transaction(function () use ($normalizedEmail) {
            if ($this->editingUserId) {
                $user = User::query()->lockForUpdate()->findOrFail($this->editingUserId);
                $user->name = trim($this->name);
                $user->email = $normalizedEmail;
                if ($this->password) {
                    $user->password = Hash::make($this->password);
                }
                $user->save();
                $user->syncRoles([$this->role]);

                $action = 'user.updated';
                $msg = 'User updated successfully.';
            } else {
                $user = User::create([
                    'name' => trim($this->name),
                    'email' => $normalizedEmail,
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
