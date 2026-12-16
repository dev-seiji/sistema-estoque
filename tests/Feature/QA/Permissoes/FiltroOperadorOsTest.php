<?php

use App\Actions\Custody\RegisterFirearmEntryAction;
use App\DTOs\RegisterFirearmEntryData;
use App\Enums\FirearmType;
use App\Enums\RegistrySystem;
use App\Enums\TransitDocType;
use App\Enums\UserRole;
use App\Filament\Resources\ServiceOrders\Pages\ListServiceOrders;
use App\Models\Owner;
use App\Models\ServiceOrder;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function registrarOsParaTesteFiltroOperador(User $operador, Owner $dono, string $serie): ServiceOrder
{
    return app(RegisterFirearmEntryAction::class)->execute(
        new RegisterFirearmEntryData(
            ownerId: $dono->id,
            type: FirearmType::Pistola,
            brand: 'TAURUS',
            model: 'G2C',
            caliber: '9mm',
            serialNumber: $serie,
            registrySystem: RegistrySystem::Sinarm,
            registryNumber: 'REG-'.$serie,
            crafNumber: 'CRAF-'.$serie,
            crafValidUntil: null,
            transitDocType: TransitDocType::GuiaPf,
            transitDocNumber: 'GT-'.$serie,
            transitDocIssuer: 'PF',
            transitDocValidUntil: null,
            transitDocArchived: true,
            serviceRequested: 'Limpeza e inspeção',
        ),
        $operador,
    );
}

it('oferece no filtro Operador apenas usuários que criaram OS, mantendo ex-operadores arquivados', function () {
    $dono = Owner::factory()->create();

    $viewer = User::factory()->create(['name' => 'Consulta Sem OS']);
    $viewer->assignRole(UserRole::Viewer->value);

    $operadorComOs = User::factory()->create(['name' => 'Operador Com OS']);
    $operadorComOs->assignRole(UserRole::Operator->value);

    $operadorArquivadoComOs = User::factory()->create(['name' => 'Ex Operador Arquivado']);
    $operadorArquivadoComOs->assignRole(UserRole::Operator->value);

    $usuarioSemOs = User::factory()->create(['name' => 'Operador Sem OS']);
    $usuarioSemOs->assignRole(UserRole::Operator->value);

    $adminSemOs = User::factory()->create(['name' => 'Admin Sem OS']);
    $adminSemOs->assignRole(UserRole::Admin->value);

    // Conta criada pela tela pública "Pedir acesso": nasce desativada e sem papel.
    $pedidoPendente = User::factory()->create([
        'name' => 'Pedido Acesso Pendente',
        'is_active' => false,
    ]);

    $osAtivo = registrarOsParaTesteFiltroOperador($operadorComOs, $dono, 'FILTRO001');
    $osArquivado = registrarOsParaTesteFiltroOperador($operadorArquivadoComOs, $dono, 'FILTRO002');
    $operadorArquivadoComOs->delete();

    $this->actingAs($viewer);

    $tela = Livewire::test(ListServiceOrders::class)
        ->assertSuccessful()
        ->assertDontSee($usuarioSemOs->name)
        ->assertDontSee($adminSemOs->name)
        ->assertDontSee($pedidoPendente->name);

    $select = $tela->instance()
        ->getTable()
        ->getFiltersForm()
        ->getComponentByStatePath('created_by.value', withHidden: true);

    expect($select)->toBeInstanceOf(Select::class);

    $opcoes = $select->getOptions();

    expect($opcoes)->toBe([
        $operadorArquivadoComOs->id => $operadorArquivadoComOs->name,
        $operadorComOs->id => $operadorComOs->name,
    ]);

    $tela
        ->filterTable('created_by', $operadorComOs->id)
        ->assertCanSeeTableRecords([$osAtivo])
        ->assertCanNotSeeTableRecords([$osArquivado])
        ->filterTable('created_by', $operadorArquivadoComOs->id)
        ->assertCanSeeTableRecords([$osArquivado])
        ->assertCanNotSeeTableRecords([$osAtivo]);
});
