<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Rotas fora do painel (termos e relatórios): usuário desativado ou arquivado recebe 403 (F4-007, F4-025). */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_if($user === null || ! $user->is_active || $user->trashed(), 403);

        return $next($request);
    }
}
