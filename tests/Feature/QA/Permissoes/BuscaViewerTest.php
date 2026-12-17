<?php

// QA B1: a busca parcial deixava o viewer reconstruir, um caractere por vez, a série e o CPF que a tela mascara.

use App\Filament\Resources\Firearms\Pages\ListFirearms;
use App\Filament\Resources\Owners\Pages\ListOwners;
use App\Filament\Resources\ServiceOrders\Pages\ListServiceOrders;
use App\Models\Owner;
use Database\Factories\OwnerFactory;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

require_once __DIR__.'/../../Fase3/OrdensDeServico/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->dono = Owner::factory()->create(['document' => $this->cpf = OwnerFactory::gerarCpf()]);
    $this->os = osEntrada($this->dono, osUsuario('operator'), ['serialNumber' => 'ABC12345']);
});

it('viewer só acha a série digitada inteira e não acha o CPF', function () {
    $this->actingAs(osUsuario('viewer'));
    $arma = $this->os->firearm;
    $outra = osEntrada(Owner::factory()->create(), osUsuario('operator'), ['serialNumber' => 'XYZ98765'])->firearm;
    $cpfMascarado = substr($this->cpf, 0, 3).'.'.substr($this->cpf, 3, 3).'.'.substr($this->cpf, 6, 3).'-'.substr($this->cpf, 9);

    Livewire::test(ListFirearms::class)->searchTable('C12345')->assertCanNotSeeTableRecords([$arma, $outra])
        ->searchTable('abc 12345')->assertCanSeeTableRecords([$arma])->assertCanNotSeeTableRecords([$outra]);
    Livewire::test(ListServiceOrders::class)->searchTable('C12345')->assertCanNotSeeTableRecords([$this->os])
        ->searchTable('ABC12345')->assertCanSeeTableRecords([$this->os]);
    // D30: o CPF/CNPJ do proprietário não é pesquisável pelo viewer, nem inteiro (mascarado = 1000 candidatos).
    Livewire::test(ListOwners::class)->searchTable(substr($this->cpf, 0, 6))->assertCanNotSeeTableRecords([$this->dono])
        ->searchTable($this->cpf)->assertCanNotSeeTableRecords([$this->dono])
        ->searchTable($cpfMascarado)->assertCanNotSeeTableRecords([$this->dono]);
});

it('admin e operator continuam com a busca parcial', function (string $papel) {
    $this->actingAs(osUsuario($papel));

    Livewire::test(ListFirearms::class)->searchTable('C12345')->assertCanSeeTableRecords([$this->os->firearm]);
    Livewire::test(ListServiceOrders::class)->searchTable('C12345')->assertCanSeeTableRecords([$this->os]);
    Livewire::test(ListOwners::class)->searchTable(substr($this->cpf, 0, 6))->assertCanSeeTableRecords([$this->dono])
        ->searchTable($this->cpf)->assertCanSeeTableRecords([$this->dono]);
})->with(['admin', 'operator']);

it('a busca avisa o viewer que a série vai inteira', function () {
    $this->actingAs(osUsuario('viewer'));
    Livewire::test(ListFirearms::class)->assertSee('série: digite inteira')->assertDontSee('CPF/CNPJ: digite');
    Livewire::test(ListServiceOrders::class)->assertSee('série: digite inteira')->assertDontSee('CPF/CNPJ: digite');
    Livewire::test(ListOwners::class)->assertDontSee('digite inteiro');

    $this->actingAs(osUsuario('operator'));
    Livewire::test(ListFirearms::class)->assertDontSee('digite inteira');
});
