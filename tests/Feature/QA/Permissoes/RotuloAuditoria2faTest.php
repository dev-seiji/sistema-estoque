<?php

use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

require_once __DIR__.'/../../Fase3/OrdensDeServico/helpers.php';

uses(RefreshDatabase::class);

it('a auditoria mostra em português o evento de 2FA desligado (D39)', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    app()->setLocale('pt_BR');
    $this->actingAs(osUsuario('admin'));
    activity()->event('user.2fa_reset')->log('registro de teste');

    Livewire::test(ListActivityLogs::class)
        ->assertSee('Verificação em dois passos desligada')
        ->assertDontSee('user.2fa_reset');
});
