<?php

namespace App\Policies;

use App\Models\User;
use App\Models\FirearmMovement;

/** O livro: só leitura (imutável, decisoes-arquitetura.md 3.4). */
class FirearmMovementPolicy
{
    public function viewAny(User $user): bool
    {
        return Roles::any($user);
    }

    public function view(User $user, FirearmMovement $record): bool
    {
        return Roles::any($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function update(User $user, FirearmMovement $record): bool
    {
        return false;
    }

    public function delete(User $user, FirearmMovement $record): bool
    {
        return false;
    }

    public function restore(User $user, FirearmMovement $record): bool
    {
        return false;
    }

    public function forceDelete(User $user, FirearmMovement $record): bool
    {
        return false;
    }
}
