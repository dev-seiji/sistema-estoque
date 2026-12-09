<?php

namespace App\Http\Middleware;

use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate as FilamentAuthenticate;
use Filament\Models\Contracts\FilamentUser;

/**
 * Usuário desativado com sessão aberta (ou cookie "lembrar") sai e volta ao login.
 * O do Filament só devolve 403, e o login o manda de volta ao painel: o balcão ficaria preso.
 */
class Authenticate extends FilamentAuthenticate
{
    protected function authenticate($request, array $guards): void
    {
        $guard = Filament::auth();
        $user = $guard->user();

        if ($user instanceof FilamentUser && ! $user->canAccessPanel(Filament::getCurrentOrDefaultPanel())) {
            $guard->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $this->unauthenticated($request, $guards);
        }

        parent::authenticate($request, $guards);
    }
}
