<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

/** Papéis da matriz 4.1 (decisoes-arquitetura.md). As Policies checam papel, sem permissões finas (DECISOES.md D15). */
final class Roles
{
    public static function admin(User $user): bool
    {
        return self::enabled($user) && $user->hasRole(UserRole::Admin->value);
    }

    /** admin ou operator: quem opera o balcão. */
    public static function staff(User $user): bool
    {
        return self::enabled($user) && $user->hasAnyRole([UserRole::Admin->value, UserRole::Operator->value]);
    }

    /** Qualquer um dos 3 papéis. */
    public static function any(User $user): bool
    {
        return self::enabled($user) && $user->hasAnyRole(array_column(UserRole::cases(), 'value'));
    }

    /** Desativado ou arquivado não tem papel, mesmo fora do painel (Fase 4). */
    private static function enabled(User $user): bool
    {
        return $user->is_active && ! $user->trashed();
    }
}
