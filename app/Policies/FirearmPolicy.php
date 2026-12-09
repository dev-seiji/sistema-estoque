<?php

namespace App\Policies;

use App\Models\Firearm;
use App\Models\User;

/** Matriz 4.1: todos veem; admin e operator criam e editam; só o admin arquiva e restaura. Nada é apagado de vez (D15). */
class FirearmPolicy
{
    public function viewAny(User $user): bool
    {
        return Roles::any($user);
    }

    public function view(User $user, Firearm $record): bool
    {
        return Roles::any($user);
    }

    public function create(User $user): bool
    {
        return Roles::staff($user);
    }

    public function update(User $user, Firearm $record): bool
    {
        return Roles::staff($user) && ! $record->trashed();
    }

    public function delete(User $user, Firearm $record): bool
    {
        return Roles::admin($user) && ! $record->trashed();
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, Firearm $record): bool
    {
        return Roles::admin($user) && $record->trashed();
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, Firearm $record): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }
}
