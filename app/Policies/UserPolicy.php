<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Support\Collection;

class UserPolicy
{
    /**
     * Determine whether the user can view the user management page.
     */
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    /**
     * Determine whether the user can create new users.
     */
    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    /**
     * Determine whether the user can edit the target user's details/role.
     */
    public function update(User $user, User $target): bool
    {
        if ($user->id === $target->id) {
            return false;
        }

        if (! $user->isAdmin()) {
            return false;
        }

        if ($target->isSuperAdmin() && ! $user->isSuperAdmin()) {
            return false;
        }

        return true;
    }

    /**
     * Determine whether the user can delete the target user.
     * Admins can delete other admins, but never a superadmin.
     */
    public function delete(User $user, User $target): bool
    {
        return $this->update($user, $target);
    }

    /**
     * Determine whether the user can suspend or reactivate the target user.
     * Same rules as editing: not yourself, and never a superadmin unless you are one.
     */
    public function suspend(User $user, User $target): bool
    {
        return $this->update($user, $target);
    }

    /**
     * Determine whether the user can grant the given role to someone.
     * Only a superadmin can grant the superadmin role.
     */
    public function assignRole(User $user, string $role): bool
    {
        if ($role === User::ROLE_SUPERADMIN) {
            return $user->isSuperAdmin();
        }

        return $user->isAdmin();
    }

    /**
     * The roles the user can give to others.
     *
     * @return Collection<int, string>
     */
    public function assignableRoles(User $user): Collection
    {
        return collect(User::ROLES)->filter(fn (string $role) => $this->assignRole($user, $role))->values();
    }
}
