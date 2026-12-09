<?php

use App\Filament\Resources\ServiceOrders\Pages\CreateServiceOrder;
use App\Filament\Resources\ServiceOrders\Pages\ListServiceOrders;
use App\Filament\Resources\ServiceOrders\Pages\ViewServiceOrder;
use App\Filament\Resources\ServiceOrders\ServiceOrderResource;
use App\Models\Owner;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = osUsuario('admin');
});

describe('máscara para o viewer (lista e detalhe)', function () {
    it('não mostra nenhum valor cru da lista única, nem dos snapshots', function () {
        $dono = Owner::factory()->cnpj()->create(['document' => '11222333000181', 'responsible_cpf' => '12345678909']);
        $os = osSaida(osEntrada($dono, $this->admin), $this->admin);
        $viewer = osUsuario('viewer');

        $crus = ['11222333000181', '12345678909', 'ABC12345', 'REG55667788', 'CRAF778899', 'GUIA44332211',
            'RG 99.888.777-6', 'RET66554433'];

        $lista = $this->actingAs($viewer)->get(ServiceOrderResource::getUrl('index'))->assertOk();
        $detalhe = $this->actingAs($viewer)->get(ServiceOrderResource::getUrl('view', ['record' => $os]))->assertOk();
        foreach ($crus as $cru) {
            $lista->assertDontSee($cru, false);
            $detalhe->assertDontSee($cru, false);
        }

        $lista->assertSee('****2345')->assertSee($os->code);
        $detalhe->assertSee(['****0181', '***.456.789-**', '****2345', '****7788', '****8899', '****2211', '****77-6', '****4433']);
    });

    it('admin e operator veem os valores completos', function (string $papel) {
        $os = osSaida(osEntrada(Owner::factory()->create(['document' => '12345678909']), $this->admin), $this->admin);

        $this->actingAs(osUsuario($papel))->get(ServiceOrderResource::getUrl('view', ['record' => $os]))
            ->assertOk()
            ->assertSee(['12345678909', 'ABC12345', 'CRAF778899', 'GUIA44332211', 'RET66554433']);
    })->with(['admin', 'operator']);
});

describe('busca e filtros (arquitetura 5.3, F3-064)', function () {
    beforeEach(function () {
        $this->joao = Owner::factory()->create(['name' => 'João da Silva']);
        $this->maria = Owner::factory()->create(['name' => 'Maria Souza']);
        $this->osJoao = osEntrada($this->joao, $this->admin, ['serialNumber' => 'ABC12345']);
        $this->osMaria = osSaida(osEntrada($this->maria, $this->admin, ['serialNumber' => 'ZZ9999']), $this->admin);
        $this->actingAs(osUsuario('viewer'));
    });

    it('busca por código, série com espaço e minúsculas, e dono', function () {
        Livewire::test(ListServiceOrders::class)
            ->searchTable($this->osMaria->code)->assertCanSeeTableRecords([$this->osMaria])->assertCanNotSeeTableRecords([$this->osJoao])
            ->searchTable('abc 123 45')->assertCanSeeTableRecords([$this->osJoao])->assertCanNotSeeTableRecords([$this->osMaria])
            ->searchTable('maria')->assertCanSeeTableRecords([$this->osMaria])->assertCanNotSeeTableRecords([$this->osJoao]);
    });

    it('filtra por situação, operador, período e pendente no DPA-BASE', function () {
        $outro = osUsuario('operator');
        $this->travelTo(now()->addDays(10));
        $osOutro = osEntrada(Owner::factory()->create(), $outro, ['serialNumber' => 'NEW1']);
        $osOutro->update(['dpa_base_entry_at' => now(), 'dpa_base_entry_by' => $outro->id]);

        Livewire::test(ListServiceOrders::class)
            ->filterTable('status', 'delivered')->assertCanSeeTableRecords([$this->osMaria])->assertCanNotSeeTableRecords([$this->osJoao, $osOutro])
            ->resetTableFilters()
            ->filterTable('created_by', $outro->id)->assertCanSeeTableRecords([$osOutro])->assertCanNotSeeTableRecords([$this->osJoao, $this->osMaria])
            ->resetTableFilters()
            ->filterTable('received_at', ['from' => now()->subDay()->toDateString()])->assertCanSeeTableRecords([$osOutro])->assertCanNotSeeTableRecords([$this->osJoao, $this->osMaria])
            ->resetTableFilters()
            ->filterTable('dpa_base_pending')->assertCanSeeTableRecords([$this->osJoao, $this->osMaria])->assertCanNotSeeTableRecords([$osOutro]);
    });
});

it('maxLength igual à coluna em todos os campos de texto', function () {
    $this->actingAs($this->admin);
    $tamanhos = ['brand' => 60, 'model' => 60, 'caliber' => 30, 'serial_number' => 40, 'registry_number' => 40,
        'craf_number' => 40, 'transit_doc_number' => 40, 'transit_doc_issuer' => 60, 'service_requested' => 5000];

    $page = Livewire::test(CreateServiceOrder::class);
    foreach ($tamanhos as $campo => $max) {
        $page->assertFormFieldExists($campo, fn ($field) => $field->getMaxLength() === $max);
    }

    $os = osEntrada(Owner::factory()->create(), $this->admin);
    $view = Livewire::test(ViewServiceOrder::class, ['record' => $os->id]);
    foreach (['service_performed' => 5000, 'delivered_to_name' => 160, 'delivered_to_id_doc' => 60, 'return_transit_doc_number' => 40] as $campo => $max) {
        $view->mountAction('registerExit')->assertFormFieldExists($campo, 'mountedActionSchema0', fn ($field) => $field->getMaxLength() === $max);
    }
});
