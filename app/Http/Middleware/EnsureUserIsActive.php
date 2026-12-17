<?php

namespace App\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rotas fora do painel (termos e relatórios): usuário desativado ou arquivado recebe 403 (F4-007, F4-025);
 * sem 2FA cadastrado (D31) vai para a tela de cadastro do 2FA, como no painel.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_if($user === null || ! $user->is_active || $user->trashed(), 403);

        if (blank($user->app_authentication_secret)) {
            return redirect()->guest(Filament::getSetUpRequiredMultiFactorAuthenticationUrl());
        }

        return $next($request);
    }
}
