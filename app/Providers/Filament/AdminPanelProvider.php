<?php

namespace App\Providers\Filament;

use App\Filament\Auth\EditProfile;
use App\Filament\Auth\Register;
use App\Http\Middleware\Authenticate;
use App\Support\CompanyLogo;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $logo = CompanyLogo::publicRelativePath();
        $brandName = config('company.name') ?: config('app.name');

        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            // Conta nova nasce desativada e sem papel; o admin libera em Usuários (D22).
            ->registration(Register::class)
            // 2FA por app autenticador, obrigatório para todos: o Filament avalia isRequired ao registrar as rotas,
            // sem usuário, então não dá para exigir só do admin. Cada um cadastra em "Perfil".
            ->profile(EditProfile::class)
            ->multiFactorAuthentication([AppAuthentication::make()->recoverable()], isRequired: true)
            ->strictAuthorization()
            ->globalSearch(false)
            // Tema neutro (DECISOES.md D14): identidade só em config/company.php, nunca env() aqui (F3-067).
            ->brandName($brandName)
            // Logo com o nome ao lado (D26); sem logo, o Filament mostra só o nome.
            ->brandLogo($logo !== null ? new HtmlString(
                '<img src="'.e(asset($logo)).'" alt="" class="painel-marca-logo">'
                .'<span class="painel-marca-nome">'.e($brandName).'</span>'
            ) : null)
            ->brandLogoHeight('2.5rem')
            ->favicon($logo !== null ? asset($logo) : null)
            // Visual modelo A, preto fosco (D24): só modo escuro, sem botão de troca.
            ->darkMode(true, isForced: true)
            ->defaultThemeMode(ThemeMode::Dark)
            ->colors([
                'primary' => config('company.primary_color') ?: Color::Neutral,
                'gray' => Color::Neutral,
            ])
            ->sidebarCollapsibleOnDesktop()
            // CSS simples em public/css, sem Vite/npm (D24); ?v= renova o cache quando o arquivo muda.
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => is_file(public_path('css/painel.css'))
                ? '<link rel="stylesheet" href="'.e(asset('css/painel.css')).'?v='.filemtime(public_path('css/painel.css')).'">'
                : '')
            // Tela de abertura logo depois do login; pull para não repetir na navegação nem na recarga.
            ->renderHook(PanelsRenderHook::BODY_START, fn (): string => session()->pull('painel.abertura')
                ? view('painel.abertura')->render()
                : '')
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
