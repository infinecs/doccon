<?php

namespace App\Livewire\Admin;

use App\Models\User;
use App\Policies\UserPolicy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The page for adding a user, or editing one when the address names them.
 */
#[Layout('layouts.app')]
class UserForm extends Component
{
    #[Locked]
    public ?int $editingId = null;

    /**
     * The search and filters of the user list, so going back shows the same list.
     *
     * @var array<string, string>
     */
    #[Locked]
    public array $listFilters = [];

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $role = User::ROLE_USER;

    public string $jobTitle = '';

    public string $department = '';

    public string $phone = '';

    public function mount(?User $user = null): void
    {
        $this->listFilters = array_filter(request()->only('q', 'role', 'status'), 'is_string');

        if (! $user?->exists) {
            Gate::authorize('create', User::class);

            return;
        }

        Gate::authorize('update', $user);

        $this->editingId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->role = $user->role;
        $this->jobTitle = (string) $user->job_title;
        $this->department = (string) $user->department;
        $this->phone = (string) $user->phone;
    }

    /** @return Collection<int, string> */
    #[Computed]
    public function assignableRoles(): Collection
    {
        return app(UserPolicy::class)->assignableRoles(Auth::user());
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
            'jobTitle' => ['nullable', 'string', 'max:255'],
            'department' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
        ]);

        if (! app(UserPolicy::class)->assignRole(Auth::user(), $data['role'])) {
            $this->addError('role', 'You are not allowed to assign this role.');

            return;
        }

        $details = [
            'name' => $data['name'],
            'email' => $data['email'],
            'role' => $data['role'],
            'job_title' => $data['jobTitle'] ?: null,
            'department' => $data['department'] ?: null,
            'phone' => $data['phone'] ?: null,
        ];

        if ($target) {
            $target->fill($details);

            if (filled($data['password'])) {
                $target->password = Hash::make($data['password']);
            }

            $target->save();
        } else {
            $user = User::create($details + ['password' => Hash::make($data['password'])]);
            $user->forceFill([
                'email_verified_at' => now(),
                // They chose nothing yet: an administrator set this password.
                'must_change_password' => true,
            ])->save();
        }

        session()->flash('status', $data['name'].($target ? ' was updated.' : ' was added.'));

        $this->redirectRoute('admin.users', $this->listFilters, navigate: true);
    }

    public function render()
    {
        return view('livewire.admin.user-form');
    }
}
