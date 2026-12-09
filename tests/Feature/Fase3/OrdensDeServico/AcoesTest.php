<?php

use App\Filament\Resources\ServiceOrders\Pages\ViewServiceOrder;
use App\Models\Owner;
use App\Models\ServiceOrder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = osUsuario('admin');
});

const OS_ACOES = ['registerExit', 'markDpaBaseEntry', 'markDpaBaseExit', 'markDpaBaseFixed', 'reverse',
    'reverseAndDuplicate', 'editReferenceNotes', 'newForSameOwner'];

/** Confere que só as ações listadas aparecem para o papel. */
function osAssertAcoes(ServiceOrder $os, string $papel, array $visiveis): void
{
    $page = Livewire::actingAs(osUsuario($papel))->test(ViewServiceOrder::class, ['record' => $os->id]);
    foreach (OS_ACOES as $acao) {
        in_array($acao, $visiveis, true) ? $page->assertActionVisible($acao) : $page->assertActionHidden($acao);
    }
}

function osEvento(string $evento): array
{
    return json_decode(DB::table('activity_log')->where('event', $evento)->sole()->properties, true);
}

describe('visibilidade das ações por papel e estado (F3-060)', function () {
    it('OS aberta, entrada não lançada', function () {
        $os = osEntrada(Owner::factory()->create(), $this->admin);

        osAssertAcoes($os, 'admin', ['registerExit', 'markDpaBaseEntry', 'reverse', 'reverseAndDuplicate', 'editReferenceNotes', 'newForSameOwner']);
        osAssertAcoes($os, 'operator', ['registerExit', 'markDpaBaseEntry', 'newForSameOwner']);
        osAssertAcoes($os, 'viewer', []);
    });

    it('OS entregue, entrada lançada e saída não lançada', function () {
        $os = osEntrada(Owner::factory()->create(), $this->admin);
        $os->update(['dpa_base_entry_at' => now(), 'dpa_base_entry_by' => $this->admin->id]);
        $os = osSaida($os, $this->admin);

        osAssertAcoes($os, 'admin', ['markDpaBaseExit', 'reverse', 'editReferenceNotes', 'newForSameOwner']);
        osAssertAcoes($os, 'operator', ['markDpaBaseExit', 'newForSameOwner']);
        osAssertAcoes($os, 'viewer', []);
    });

    it('OS estornada depois de lançada: só "Corrigido no DPA-BASE"', function () {
        $os = osEntrada(Owner::factory()->create(), $this->admin);
        $os->update(['dpa_base_entry_at' => now(), 'dpa_base_entry_by' => $this->admin->id]);
        Livewire::actingAs($this->admin)->test(ViewServiceOrder::class, ['record' => $os->id])
            ->callAction('reverse', data: ['reason' => 'Entrada registrada por engano']);
        $os->refresh();

        expect($os->dpa_base_fix_pending)->toBeTrue();
        osAssertAcoes($os, 'admin', ['markDpaBaseFixed', 'editReferenceNotes', 'newForSameOwner']);
        osAssertAcoes($os, 'operator', ['markDpaBaseFixed', 'newForSameOwner']);
        osAssertAcoes($os, 'viewer', []);
    });
});

describe('DPA-BASE e observações', function () {
    it('lança a entrada e a saída no DPA-BASE e grava o evento só com ids, código e direção', function () {
        $operador = osUsuario('operator');
        $os = osEntrada(Owner::factory()->create(), $operador);

        Livewire::actingAs($operador)->test(ViewServiceOrder::class, ['record' => $os->id])
            ->callAction('markDpaBaseEntry', data: ['protocol' => ' P-123 '])
            ->assertNotified('Lançamento no DPA-BASE registrado');

        $os->refresh();
        expect($os->dpa_base_entry_at)->not->toBeNull()
            ->and($os->dpa_base_entry_by)->toBe($operador->id)
            ->and($os->dpa_base_entry_protocol)->toBe('P-123')
            ->and(osEvento('custody.dpa_base_marked'))->toEqual(['service_order_id' => $os->id, 'code' => $os->code, 'direction' => 'in']);

        $os = osSaida($os, $operador);
        DB::table('activity_log')->where('event', 'custody.dpa_base_marked')->delete();
        Livewire::actingAs($operador)->test(ViewServiceOrder::class, ['record' => $os->id])
            ->callAction('markDpaBaseExit', data: ['protocol' => ''])
            ->assertNotified();

        $os->refresh();
        expect($os->dpa_base_exit_at)->not->toBeNull()
            ->and($os->dpa_base_exit_by)->toBe($operador->id)
            ->and($os->dpa_base_exit_protocol)->toBeNull()
            ->and(osEvento('custody.dpa_base_marked'))->toEqual(['service_order_id' => $os->id, 'code' => $os->code, 'direction' => 'out']);
    });

    it('marca "Corrigido no DPA-BASE" e grava o evento', function () {
        $os = osEntrada(Owner::factory()->create(), $this->admin);
        $os->update(['dpa_base_entry_at' => now(), 'dpa_base_entry_by' => $this->admin->id]);
        Livewire::actingAs($this->admin)->test(ViewServiceOrder::class, ['record' => $os->id])
            ->callAction('reverse', data: ['reason' => 'Entrada registrada por engano']);

        Livewire::actingAs(osUsuario('operator'))->test(ViewServiceOrder::class, ['record' => $os->id])
            ->callAction('markDpaBaseFixed')
            ->assertNotified('Correção no DPA-BASE registrada');

        expect($os->fresh()->dpa_base_fix_pending)->toBeFalse()
            ->and(osEvento('custody.dpa_base_fixed'))->toEqual(['service_order_id' => $os->id, 'code' => $os->code]);
    });

    it('só o admin edita as observações', function () {
        $os = osEntrada(Owner::factory()->create(), $this->admin);

        Livewire::actingAs($this->admin)->test(ViewServiceOrder::class, ['record' => $os->id])
            ->callAction('editReferenceNotes', data: ['reference_notes' => 'Cliente avisado por telefone'])
            ->assertHasNoActionErrors();

        expect($os->fresh()->reference_notes)->toBe('Cliente avisado por telefone');
    });

    it('sem página de edição nem ação de apagar', function () {
        $os = osEntrada(Owner::factory()->create(), $this->admin);

        Livewire::actingAs($this->admin)->test(ViewServiceOrder::class, ['record' => $os->id])
            ->assertActionDoesNotExist('delete')
            ->assertActionDoesNotExist('edit');
        expect(\App\Filament\Resources\ServiceOrders\ServiceOrderResource::hasPage('edit'))->toBeFalse();
    });
});
