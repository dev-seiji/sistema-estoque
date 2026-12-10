<?php

namespace App\Providers;

use App\Models\User;
use App\Policies\ActivityPolicy;
use App\Policies\Roles;
use Filament\Facades\Filament;
use Filament\Models\Contracts\FilamentUser;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Database\ConcurrencyErrorDetector as ConcurrencyErrorDetectorContract;
use Illuminate\Database\ConcurrencyErrorDetector;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Spatie\Activitylog\Models\Activity;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // O Laravel só reconhece o deadlock pela frase em inglês; com o PostgreSQL em português o attempts: 3
        // das Actions não repetiria nada. O SQLSTATE 40P01 vale em qualquer idioma (revisão do QA).
        $this->app->bind(ConcurrencyErrorDetectorContract::class, fn () => new class extends ConcurrencyErrorDetector
        {
            public function causedByConcurrencyError(Throwable $e): bool
            {
                return parent::causedByConcurrencyError($e) || ($e instanceof QueryException && $e->getCode() === '40P01');
            }
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // O model do activity_log fica no vendor: a descoberta automática não acha a policy (F3-057).
        Gate::policy(Activity::class, ActivityPolicy::class);

        // Matriz 4.1: termos, livro e qualquer PDF só para admin e operator (documentos legais, dados completos).
        Gate::define('print-documents', fn (User $user) => Roles::staff($user));
        // viewer: só os relatórios 1, 3 e 4, só em CSV/XLSX e mascarados (docs/lgpd.md); o livro nunca.
        Gate::define('export-report', fn (User $user, string $report, string $format) => Roles::staff($user)
            || (Roles::any($user) && in_array($report, ['armas-presentes', 'historico-proprietario', 'historico-serie'], true) && in_array($format, ['csv', 'xlsx'], true)));

        // auth.login e auth.failed: só o id do usuário e o IP, nunca $event->credentials (F3-065).
        Event::listen(function (Login $event) {
            // Cookie "lembrar" de usuário desativado também dispara Login: não é login de verdade.
            if ($event->user instanceof FilamentUser && ! $event->user->canAccessPanel(Filament::getDefaultPanel())) {
                return;
            }
            activity()->causedBy($event->user)->event('auth.login')
                ->withProperties(['user_id' => $event->user->getAuthIdentifier(), 'ip' => request()->ip()])
                ->log('Login');
        });
        Event::listen(function (Failed $event) {
            activity()->causedByAnonymous()->event('auth.failed')
                ->withProperties(['user_id' => $event->user?->getAuthIdentifier(), 'ip' => request()->ip()])
                ->log('Falha de login');
        });
        Event::listen(function (PasswordReset $event) {
            activity()->causedByAnonymous()->performedOn($event->user)->event('auth.password_reset')
                ->withProperties(['user_id' => $event->user->getAuthIdentifier(), 'ip' => request()->ip()])
                ->log('Senha redefinida pelo link do e-mail');
        });
    }
}
