<?php

use App\Models\Owner;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/../../Fase3/OrdensDeServico/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = osUsuario('admin');
    $this->os = osEntrada(Owner::factory()->create(), $this->admin);
    $this->setupUrl = Filament::getPanel('admin')->getSetUpRequiredMultiFactorAuthenticationUrl();
});

function semDoisFatores($user): void
{
    $user->forceFill(['app_authentication_secret' => null, 'app_authentication_recovery_codes' => null])->saveQuietly();
}

it('termo sem 2FA cadastrado vai para o cadastro do 2FA; com 2FA abre (D31)', function () {
    $segredo = $this->admin->app_authentication_secret;
    semDoisFatores($this->admin);

    $this->actingAs($this->admin->fresh())->get(route('terms.receipt', $this->os))->assertRedirect($this->setupUrl);

    $this->admin->forceFill(['app_authentication_secret' => $segredo])->saveQuietly();
    $this->actingAs($this->admin->fresh())->get(route('terms.receipt', $this->os))->assertOk();
});

it('relatório sem 2FA cadastrado vai para o cadastro do 2FA', function () {
    semDoisFatores($this->admin);

    $this->actingAs($this->admin->fresh())
        ->get(route('reports.export', ['report' => 'armas-presentes', 'format' => 'csv']))
        ->assertRedirect($this->setupUrl);
});

it('usuário inativo, mesmo sem 2FA, continua com 403 (vem antes do redirecionamento)', function () {
    semDoisFatores($this->admin);
    $this->admin->forceFill(['is_active' => false])->saveQuietly();

    $this->actingAs($this->admin->fresh())->get(route('terms.receipt', $this->os))->assertForbidden();
});
