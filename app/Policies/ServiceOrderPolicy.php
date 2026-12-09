<?php

namespace App\Policies;

use App\Enums\ServiceOrderStatus;
use App\Models\ServiceOrder;
use App\Models\User;

/** OS: nunca apagada; muda só pelas ações (decisoes-arquitetura.md 3.4 e 4.3). */
class ServiceOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return Roles::any($user);
    }

    public function view(User $user, ServiceOrder $order): bool
    {
        return Roles::any($user);
    }

    /** Registrar entrada. */
    public function create(User $user): bool
    {
        return Roles::staff($user);
    }

    /** Só a edição de reference_notes (o resto muda pelas ações). */
    public function update(User $user, ServiceOrder $order): bool
    {
        return Roles::admin($user);
    }

    public function registerExit(User $user, ServiceOrder $order): bool
    {
        return Roles::staff($user) && $order->status === ServiceOrderStatus::Open;
    }

    public function markDpaBaseEntry(User $user, ServiceOrder $order): bool
    {
        return Roles::staff($user) && $order->status !== ServiceOrderStatus::Reversed && $order->dpa_base_entry_at === null;
    }

    public function markDpaBaseExit(User $user, ServiceOrder $order): bool
    {
        return Roles::staff($user) && $order->status === ServiceOrderStatus::Delivered && $order->dpa_base_exit_at === null;
    }

    public function markDpaBaseFixed(User $user, ServiceOrder $order): bool
    {
        return Roles::staff($user) && $order->dpa_base_fix_pending;
    }

    /** Estornar e "Estornar e Duplicar": a Action confere se é o último movimento da arma. */
    public function reverse(User $user, ServiceOrder $order): bool
    {
        return Roles::admin($user) && $order->status !== ServiceOrderStatus::Reversed;
    }

    public function delete(User $user, ServiceOrder $order): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, ServiceOrder $order): bool
    {
        return false;
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, ServiceOrder $order): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }
}
