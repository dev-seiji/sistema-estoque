<?php

use App\Models\User;
use App\Providers\Filament\AdminPanelProvider;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Filament\Panel;
use Filament\Support\Colors\Color;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

const PP_SENHA = 'Senha-Certa-123';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->usuario = User::factory()->create(['email' => 'operador@example.test', 'password' => PP_SENHA])->assignRole('operator');
});

function ppLogin(string $email, string $senha)
{
    return Livewire::test(Login::class)->fillForm(['email' => $email, 'password' => $senha])->call('authenticate');
}

describe('login (arquitetura 4.4)', function () {
    it('o usuário ativo entra e grava auth.login só com id e IP', function () {
        ppLogin('operador@example.test', PP_SENHA)->assertHasNoFormErrors();

        $this->assertAuthenticatedAs($this->usuario);
        $log = Activity::where('event', 'auth.login')->sole();
        expect($log->causer_id)->toBe($this->usuario->id)
            ->and($log->properties->all())->toEqual(['user_id' => $this->usuario->id, 'ip' => '127.0.0.1'])
            ->and($log->toJson())->not->toContain(PP_SENHA)->not->toContain('operador@example.test');
    });

    it('senha errada grava auth.failed sem a senha nem o e-mail digitados (F3-065)', function () {
        ppLogin('operador@example.test', 'senha-errada-xyz')->assertHasFormErrors(['email']);
        ppLogin('ninguem@example.test', 'outra-senha-abc')->assertHasFormErrors(['email']);

        $this->assertGuest();
        $logs = Activity::where('event', 'auth.failed')->orderBy('id')->get();
        expect($logs)->toHaveCount(2)
            ->and($logs[0]->properties->all())->toEqual(['user_id' => $this->usuario->id, 'ip' => '127.0.0.1'])
            ->and($logs[1]->properties->all())->toEqual(['user_id' => null, 'ip' => '127.0.0.1'])
            ->and($logs->toJson())->not->toContain('senha-errada-xyz')->not->toContain('outra-senha-abc')
            ->not->toContain('operador@example.test')->not->toContain('ninguem@example.test');
    });

    it('usuário desativado ou arquivado não entra, mesmo com a senha certa', function (string $estado) {
        $estado === 'desativado' ? $this->usuario->update(['is_active' => false]) : $this->usuario->delete();

        ppLogin('operador@example.test', PP_SENHA)->assertHasFormErrors(['email']);

        $this->assertGuest();
        expect(Activity::where('event', 'auth.failed')->count())->toBe(1)
            ->and(Activity::where('event', 'auth.login')->count())->toBe(0);
    })->with(['desativado', 'arquivado']);

    it('quem já está logado perde o acesso na próxima requisição', function (string $estado) {
        $this->actingAs($this->usuario)->get('/admin')->assertOk();

        $estado === 'desativado' ? $this->usuario->update(['is_active' => false]) : $this->usuario->delete();

        $this->get('/admin')->assertForbidden();
    })->with(['desativado', 'arquivado']);

    it('arquivado com sessão aberta no navegador vira visitante e volta para o login', function () {
        $this->usuario->delete();

        // Sessão como a do navegador: só o id; o provider não carrega usuário arquivado.
        $this->withSession([Auth::guard('web')->getName() => $this->usuario->id])
            ->get('/admin')->assertRedirect(Filament::getLoginUrl());
        $this->assertGuest();
    });

    it('limita a 5 tentativas por minuto: a 6ª não entra nem com a senha certa (F3-066)', function () {
        foreach (range(1, 5) as $i) {
            ppLogin('operador@example.test', "errada-{$i}")->assertHasFormErrors(['email']);
        }

        ppLogin('operador@example.test', PP_SENHA)->assertNotified();
        $this->assertGuest();
        expect(Activity::where('event', 'auth.failed')->count())->toBe(5);

        $this->travel(61)->seconds();
        ppLogin('operador@example.test', PP_SENHA)->assertHasNoFormErrors();
        $this->assertAuthenticatedAs($this->usuario);
    });
});

describe('tema neutro (D14, F3-067)', function () {
    $painel = fn () => (new AdminPanelProvider(app()))->panel(Panel::make());

    it('cor vazia cai em Slate', function (?string $cor) use ($painel) {
        config(['company.primary_color' => $cor]);

        expect($painel()->getColors()['primary'])->toBe(Color::Slate);
    })->with(['vazia' => '', 'nula' => null]);

    it('cor, nome e logo vêm de config(company.*)', function () use ($painel) {
        config(['company.primary_color' => '#1e293b', 'company.name' => 'Oficina Teste', 'company.logo_path' => 'images/logo.png']);

        $p = $painel();
        expect($p->getColors()['primary'])->toBe('#1e293b')
            ->and($p->getBrandName())->toBe('Oficina Teste')
            ->and($p->getBrandLogo())->toBe(asset('images/logo.png'));
    });

    it('sem nome da oficina usa o APP_NAME e sem logo fica sem logo', function () use ($painel) {
        config(['company.name' => null, 'company.logo_path' => null, 'app.name' => 'Sistema Estoque']);

        expect($painel()->getBrandName())->toBe('Sistema Estoque')
            ->and($painel()->getBrandLogo())->toBeNull();
    });

    it('o provider não lê env() direto (config:cache na Fase 5)', function () {
        // Pelo tokenizer, para não pegar o comentário que cita env().
        $tokens = PhpToken::tokenize(file_get_contents(app_path('Providers/Filament/AdminPanelProvider.php')));

        expect(array_filter($tokens, fn (PhpToken $t) => $t->is(T_STRING) && $t->text === 'env'))->toBe([]);
    });
});
