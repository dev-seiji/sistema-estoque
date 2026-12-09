<?php

namespace App\Policies;

use App\Enums\ServiceOrderStatus;
use App\Models\Owner;
use App\Models\User;

/** Matriz 4.1: todos veem; admin e operator criam e editam; só o admin arquiva e restaura. Nada é apagado de vez (D15). */
class OwnerPolicy
{
    public function viewAny(User $user): bool
    {
        return Roles::any($user);
    }

    public function view(User $user, Owner $record): bool
    {
        return Roles::any($user);
    }

    public function create(User $user): bool
    {
        return Roles::staff($user);
    }

    public function update(User $user, Owner $record): bool
    {
        return Roles::staff($user) && ! $record->trashed();
    }

    public function delete(User $user, Owner $record): bool
    {
        return Roles::admin($user) && ! $record->trashed();
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, Owner $record): bool
    {
        return Roles::admin($user) && $record->trashed();
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, Owner $record): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    /** Apagar telefone, e-mail e endereço a pedido do titular (docs/lgpd.md): só admin, só sem OS aberta. */
    public function eraseContact(User $user, Owner $record): bool
    {
        return Roles::admin($user) && ! $record->trashed()
            && ! $record->serviceOrders()->where('status', ServiceOrderStatus::Open)->exists();
    }
}
