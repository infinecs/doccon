<?php

namespace App\Livewire\Admin;

use App\Models\User;
use App\Policies\UserPolicy;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Users extends Component
{
    public bool $showFormModal = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $role = User::ROLE_USER;

    public function mount(): void
    {
        Gate::authorize('viewAny', User::class);
    }

    #[Computed]
    public function users()
    {
        return User::query()->orderBy('name')->get()
            ->sortByDesc(fn (User $user) => $user->roleLevel())
            ->values();
    }

    #[Computed]
    public function assignableRoles()
    {
        $policy = app(UserPolicy::class);
        $actor = Auth::user();

        return collect(User::ROLES)->filter(fn ($role) => $policy->assignRole($actor, $role))->values();
    }

    public function openCreate(): void
    {
        Gate::authorize('create', User::class);

        $this->reset('editingId', 'name', 'email', 'password');
        $this->role = User::ROLE_USER;
        $this->showFormModal = true;
    }

    public function openEdit(int $id): void
    {
        $target = User::findOrFail($id);

        Gate::authorize('update', $target);

        $this->editingId = $target->id;
        $this->name = $target->name;
        $this->email = $target->email;
        $this->password = '';
        $this->role = $target->role;
        $this->showFormModal = true;
    }

    public function save(): void
    {
        $target = $this->editingId ? User::findOrFail($this->editingId) : null;

        Gate::authorize($target ? 'update' : 'create', $target ?? User::class);

        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($target?->id)],
            'password' => [$target ? 'nullable' : 'required', 'string', 'min:8'],
            'role' => ['required', Rule::in(User::ROLES)],
        ]);

        if (! app(UserPolicy::class)->assignRole(Auth::user(), $data['role'])) {
            $this->addError('role', 'You are not allowed to assign this role.');

            return;
        }

        if ($target) {
            $target->fill([
                'name' => $data['name'],
                'email' => $data['email'],
                'role' => $data['role'],
            ]);

            if (filled($data['password'])) {
                $target->password = Hash::make($data['password']);
            }

            $target->save();
        } else {
            User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'role' => $data['role'],
                'email_verified_at' => now(),
            ]);
        }

        $this->showFormModal = false;
        unset($this->users);
    }

    public function delete(int $id): void
    {
        $target = User::findOrFail($id);

        Gate::authorize('delete', $target);

        $target->delete();
        unset($this->users);
    }

    public function render()
    {
        return view('livewire.admin.users');
    }
}
