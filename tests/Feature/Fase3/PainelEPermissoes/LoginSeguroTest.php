<?php

use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

uses(RefreshDatabase::class);

const LS_SENHA = 'Senha-Certa-123';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->segredo = (new Google2FA)->generateSecretKey();
    $this->admin = User::factory()->create([
        'email' => 'dono@example.test', 'password' => LS_SENHA, 'app_authentication_secret' => $this->segredo,
    ])->assignRole('admin');
});

function lsLogin(?string $codigo = null)
{
    $t = Livewire::test(Login::class)->fillForm(['email' => 'dono@example.test', 'password' => LS_SENHA])->call('authenticate');

    return $codigo === null ? $t : $t->fillForm(['multiFactor' => ['app' => ['code' => $codigo]]])->call('authenticate');
}

describe('login endurecido', function () {
    it('"Lembre de mim" dura 8 h, não os 400 dias do padrão', function () {
        Auth::guard('web')->login($this->admin, true);

        $cookie = collect(Cookie::getQueuedCookies())->first(fn ($c) => $c->getName() === Auth::guard('web')->getRecallerName());
        expect(config('auth.guards.web.remember'))->toBe(480)
            ->and($cookie->getExpiresTime())->toBeBetween(time() + 480 * 60 - 60, time() + 480 * 60 + 60);
    });

    it('quem não cadastrou o 2FA é levado a cadastrar', function () {
        $semDoisFatores = User::factory()->create(['app_authentication_secret' => null])->assignRole('operator');

        $this->actingAs($semDoisFatores)->get('/admin')
            ->assertRedirect(Filament::getSetUpRequiredMultiFactorAuthenticationUrl());
    });

    it('com a senha certa, pede o código e não entra sem ele', function () {
        lsLogin()->assertHasNoFormErrors();

        $this->assertGuest();
    });

    it('código errado não entra', function () {
        lsLogin('000000')->assertHasFormErrors();

        $this->assertGuest();
    });

    it('código certo entra', function () {
        lsLogin((new Google2FA)->getCurrentOtp($this->segredo))->assertHasNoFormErrors();

        $this->assertAuthenticatedAs($this->admin);
    });

    it('segredo e códigos de recuperação ficam criptografados, fora do HTML da edição e do log', function () {
        $this->admin->saveAppAuthenticationRecoveryCodes(['codigo-recuperacao-xyz']);
        $this->actingAs($this->admin);

        $html = Livewire::test(EditUser::class, ['record' => $this->admin->id])->html();
        $bruto = DB::table('users')->where('id', $this->admin->id)->first();

        expect($html)->not->toContain($this->segredo)->not->toContain('recovery')
            ->and($bruto->app_authentication_secret)->not->toContain($this->segredo)
            ->and(DB::table('activity_log')->get()->toJson())->not->toContain($this->segredo);
    });
});
