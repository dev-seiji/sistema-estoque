<?php

namespace App\Policies;

use App\Models\User;
use Spatie\Activitylog\Models\Activity;

/** Auditoria: só leitura e só o admin (matriz 4.1). Registrada à mão no AppServiceProvider. */
class ActivityPolicy
{
    public function viewAny(User $user): bool
    {
        return Roles::admin($user);
    }

    public function view(User $user, Activity $record): bool
    {
        return Roles::admin($user);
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

    public function update(User $user, Activity $record): bool
    {
        return false;
    }

    public function delete(User $user, Activity $record): bool
    {
        return false;
    }

    public function restore(User $user, Activity $record): bool
    {
        return false;
    }

    public function forceDelete(User $user, Activity $record): bool
    {
        return false;
    }
}
