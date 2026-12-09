<?php

namespace App\Policies;

use App\Models\User;

/** Só o admin gerencia usuários; ninguém arquiva a si mesmo. Nada é apagado de vez (D15). */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return Roles::admin($user);
    }

    public function view(User $user, User $record): bool
    {
        return Roles::admin($user);
    }

    public function create(User $user): bool
    {
        return Roles::admin($user);
    }

    public function update(User $user, User $record): bool
    {
        return Roles::admin($user) && ! $record->trashed();
    }

    public function delete(User $user, User $record): bool
    {
        return Roles::admin($user) && ! $record->trashed() && ! $user->is($record);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, User $record): bool
    {
        return Roles::admin($user) && $record->trashed();
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, User $record): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }
}
