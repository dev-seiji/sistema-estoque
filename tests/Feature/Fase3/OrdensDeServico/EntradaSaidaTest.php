<?php

use App\Enums\ServiceOrderStatus;
use App\Enums\TransitDocType;
use App\Filament\Resources\ServiceOrders\Pages\CreateServiceOrder;
use App\Filament\Resources\ServiceOrders\Pages\ListServiceOrders;
use App\Filament\Resources\ServiceOrders\Pages\ViewServiceOrder;
use App\Filament\Resources\ServiceOrders\ServiceOrderResource;
use App\Models\Firearm;
use App\Models\FirearmMovement;
use App\Models\Owner;
use App\Models\ServiceOrder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

describe('entrada pela tela', function () {
    it('registra a entrada pela Action, com dados normalizados e autoria', function (string $papel) {
        $usuario = osUsuario($papel);
        $dono = Owner::factory()->create();
        $this->actingAs($usuario);

        Livewire::test(CreateServiceOrder::class)
            ->fillForm(osFormEntrada($dono))
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified('Entrada registrada');

        $os = ServiceOrder::sole();
        expect($os->status)->toBe(ServiceOrderStatus::Open)
            ->and($os->created_by)->toBe($usuario->id)
            ->and($os->firearm_snapshot['serial_number'])->toBe('XYZ987')
            ->and($os->firearm_snapshot['brand'])->toBe('GLOCK')
            ->and(FirearmMovement::sole()->service_order_id)->toBe($os->id)
            ->and(Firearm::sole()->open_service_order_id)->toBe($os->id);
    })->with(['admin', 'operator']);

    it('cadastra o dono novo dentro da entrada, com o documento só em dígitos', function () {
        $this->actingAs($operador = osUsuario('operator'));

        $page = Livewire::test(CreateServiceOrder::class)
            ->callAction(TestAction::make('createOption')->schemaComponent('owner_id', 'form'), data: [
                'document_type' => 'cnpj', 'document' => '11.222.333/0001-81', 'name' => 'Clube de Tiro',
                'responsible_name' => 'Fulano', 'responsible_cpf' => '123.456.789-09', 'phone' => '', 'email' => '',
            ])
            ->assertHasNoActionErrors();

        $dono = Owner::sole();
        expect($dono->document)->toBe('11222333000181')
            ->and($dono->responsible_cpf)->toBe('12345678909')
            ->and($dono->created_by)->toBe($operador->id);

        $page->assertSchemaStateSet(['owner_id' => $dono->id], 'form')
            ->fillForm(osFormEntrada($dono))
            ->call('create')
            ->assertHasNoFormErrors();
        expect(ServiceOrder::sole()->owner_id)->toBe($dono->id);
    });

    it('recusa dono novo com documento repetido ou que não combina com o tipo', function () {
        $this->actingAs(osUsuario('operator'));
        Owner::factory()->create(['document' => '12345678909']);

        Livewire::test(CreateServiceOrder::class)
            ->callAction(TestAction::make('createOption')->schemaComponent('owner_id', 'form'), data: [
                'document_type' => 'cpf', 'document' => '123.456.789-09', 'name' => 'Outro',
            ])
            ->assertHasActionErrors(['document']);
        Livewire::test(CreateServiceOrder::class)
            ->callAction(TestAction::make('createOption')->schemaComponent('owner_id', 'form'), data: [
                'document_type' => 'cnpj', 'document' => '529.982.247-25', 'name' => 'Outro',
                'responsible_name' => 'X', 'responsible_cpf' => '52998224725',
            ])
            ->assertHasActionErrors(['document']);

        expect(Owner::count())->toBe(1);
    });

    it('viewer recebe 403 na entrada e não vê o botão', function () {
        $viewer = osUsuario('viewer');

        $this->actingAs($viewer)->get(ServiceOrderResource::getUrl('create'))->assertForbidden();
        Livewire::actingAs($viewer)->test(ListServiceOrders::class)->assertActionHidden('create');
    });
});

describe('saída pela tela', function () {
    it('registra a saída pela Action', function (string $papel) {
        $usuario = osUsuario($papel);
        $os = osEntrada(Owner::factory()->create(['document' => '12345678909']), $usuario);
        $this->actingAs($usuario);

        Livewire::test(ViewServiceOrder::class, ['record' => $os->id])
            ->callAction('registerExit', data: [
                'service_performed' => 'Troca de mola', 'delivered_to_name' => 'Dono',
                'delivered_to_document' => '123.456.789-09', 'delivered_to_id_doc' => 'RG 1',
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('Saída registrada');

        $os->refresh();
        expect($os->status)->toBe(ServiceOrderStatus::Delivered)
            ->and($os->delivered_by)->toBe($usuario->id)
            ->and($os->delivered_to_document)->toBe('12345678909')
            ->and(Firearm::sole()->open_service_order_id)->toBeNull();
    })->with(['admin', 'operator']);
});

describe('erros de negócio viram aviso, nunca 500', function () {
    it('arma já presente', function () {
        $this->actingAs($operador = osUsuario('operator'));
        $dono = Owner::factory()->create();
        osEntrada($dono, $operador, ['brand' => 'GLOCK', 'serialNumber' => 'XYZ987']);

        Livewire::test(CreateServiceOrder::class)
            ->fillForm(osFormEntrada($dono))
            ->call('create')
            ->assertNotified('Não foi possível concluir');

        expect(ServiceOrder::count())->toBe(1);
    });

    it('arma com cadastro arquivado (D13)', function () {
        $this->actingAs(osUsuario('operator'));
        $dono = Owner::factory()->create();
        Firearm::factory()->create(['brand' => 'GLOCK', 'serial_number' => 'XYZ987', 'owner_id' => $dono->id])->delete();

        Livewire::test(CreateServiceOrder::class)
            ->fillForm(osFormEntrada($dono))
            ->call('create')
            ->assertNotified('Não foi possível concluir');

        expect(ServiceOrder::count())->toBe(0);
    });

    it('quem retira não é o dono', function () {
        $this->actingAs($operador = osUsuario('operator'));
        $os = osEntrada(Owner::factory()->create(['document' => '12345678909']), $operador);

        Livewire::test(ViewServiceOrder::class, ['record' => $os->id])
            ->callAction('registerExit', data: [
                'service_performed' => 'Troca', 'delivered_to_name' => 'Outro',
                'delivered_to_document' => '529.982.247-25', 'delivered_to_id_doc' => 'RG 2',
            ])
            ->assertNotified('Não foi possível concluir');

        expect($os->fresh()->status)->toBe(ServiceOrderStatus::Open);
    });

    it('estorno que não é o último movimento da arma', function () {
        $this->actingAs($admin = osUsuario('admin'));
        $dono = Owner::factory()->create();
        $antiga = osSaida(osEntrada($dono, $admin), $admin);
        osEntrada($dono, $admin); // a mesma arma voltou: o último movimento é de outra OS

        Livewire::test(ViewServiceOrder::class, ['record' => $antiga->id])
            ->assertActionHidden('reverse')
            ->assertActionHidden('reverseAndDuplicate');

        expect(FirearmMovement::where('is_reversal', true)->exists())->toBeFalse();
    });

    it('motivo do estorno curto', function () {
        $this->actingAs($admin = osUsuario('admin'));
        $os = osEntrada(Owner::factory()->create(), $admin);

        Livewire::test(ViewServiceOrder::class, ['record' => $os->id])
            ->callAction('reverse', data: ['reason' => 'curto'])
            ->assertNotified('Não foi possível concluir');

        expect($os->fresh()->status)->toBe(ServiceOrderStatus::Open);
    });
});

describe('estorno, duplicar e nova OS para o mesmo dono', function () {
    it('admin estorna a entrada', function () {
        $this->actingAs($admin = osUsuario('admin'));
        $os = osEntrada(Owner::factory()->create(), $admin);

        Livewire::test(ViewServiceOrder::class, ['record' => $os->id])
            ->callAction('reverse', data: ['reason' => 'Entrada registrada por engano'])
            ->assertNotified('Movimento estornado');

        expect($os->fresh()->status)->toBe(ServiceOrderStatus::Reversed)
            ->and(Firearm::sole()->open_service_order_id)->toBeNull();
    });

    it('Estornar e Duplicar abre a entrada preenchida com a OS estornada', function () {
        $this->actingAs($admin = osUsuario('admin'));
        $dono = Owner::factory()->create();
        $os = osEntrada($dono, $admin);

        Livewire::test(ViewServiceOrder::class, ['record' => $os->id])
            ->callAction('reverseAndDuplicate', data: ['reason' => 'Calibre digitado errado'])
            ->assertRedirect(ServiceOrderResource::getUrl('create', ['duplicar' => $os->id]));

        expect($os->fresh()->status)->toBe(ServiceOrderStatus::Reversed);

        Livewire::withQueryParams(['duplicar' => $os->id])->test(CreateServiceOrder::class)
            ->assertSchemaStateSet([
                'owner_id' => $dono->id, 'brand' => 'TAURUS', 'serial_number' => 'ABC12345',
                'craf_number' => 'CRAF778899', 'transit_doc_type' => TransitDocType::GuiaPf, 'service_requested' => 'Limpeza geral',
            ], 'form')
            ->fillForm(['caliber' => '.380'])
            ->call('create')
            ->assertHasNoFormErrors();

        expect(ServiceOrder::latest('id')->first()->firearm_snapshot['caliber'])->toBe('9MM'); // D13: a ficha não muda na entrada
    });

    it('oferece "Nova OS para o mesmo dono" com o dono preenchido', function () {
        $this->actingAs($operador = osUsuario('operator'));
        $dono = Owner::factory()->create();
        $os = osEntrada($dono, $operador);

        Livewire::test(ViewServiceOrder::class, ['record' => $os->id])
            ->assertActionVisible('newForSameOwner')
            ->assertActionHasUrl('newForSameOwner', ServiceOrderResource::getUrl('create', ['dono' => $dono->id]));
        Livewire::withQueryParams(['dono' => $dono->id])->test(CreateServiceOrder::class)
            ->assertSchemaStateSet(['owner_id' => $dono->id], 'form');
    });
});
