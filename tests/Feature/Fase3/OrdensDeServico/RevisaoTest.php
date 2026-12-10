<?php

/** Achados da revisão da Fase 3 (docs/revisao-fase-3/agy.md) na tela de OS. */

use App\Enums\ServiceOrderStatus;
use App\Filament\Resources\ServiceOrders\Pages\CreateServiceOrder;
use App\Filament\Resources\ServiceOrders\Pages\ListServiceOrders;
use App\Filament\Resources\ServiceOrders\Pages\ViewServiceOrder;
use App\Filament\Resources\ServiceOrders\ServiceOrderResource;
use App\Models\Firearm;
use App\Models\Owner;
use App\Models\ServiceOrder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = osUsuario('admin');
});

/** Abre a OS, registra a saída, lança no DPA-BASE e estorna a saída pela tela: acende a correção pendente. */
function osSaidaLancadaEEstornada(ServiceOrder $os, $admin): ServiceOrder
{
    $os = osSaida($os, $admin);
    $os->update(['dpa_base_exit_at' => now(), 'dpa_base_exit_by' => $admin->id, 'dpa_base_exit_protocol' => 'PROT-7788']);
    Livewire::actingAs($admin)->test(ViewServiceOrder::class, ['record' => $os->id])
        ->callAction('reverse', data: ['reason' => 'Saída registrada por engano'])
        ->assertNotified('Movimento estornado');

    return $os->fresh();
}

// operator: o viewer só busca pelo valor inteiro (D20), então o LIKE e o escapeLike se testam com quem busca por trecho.
describe('busca (achados 8 e 16)', function () {
    it('não divide o termo: série com espaço não casa fragmentos fora de ordem', function () {
        $alvo = osEntrada(Owner::factory()->create(), $this->admin, ['serialNumber' => 'ABC12345']);
        $distrator = osEntrada(Owner::factory()->create(), $this->admin, ['serialNumber' => '45-123-ABC', 'brand' => 'GLOCK']);

        Livewire::actingAs(osUsuario('operator'))->test(ListServiceOrders::class)
            ->searchTable('abc 123 45')
            ->assertCanSeeTableRecords([$alvo])
            ->assertCanNotSeeTableRecords([$distrator]);
    });

    it('% e _ valem como texto, não como curinga', function (string $termo) {
        $os = osEntrada(Owner::factory()->create(['name' => 'João']), $this->admin);

        Livewire::actingAs(osUsuario('operator'))->test(ListServiceOrders::class)
            ->searchTable($termo)
            ->assertCanNotSeeTableRecords([$os]);
    })->with(['%', '_', 'ABC_2345', '\\']);
});

describe('filtro "pendente no DPA-BASE", cada regra sozinha (arquitetura 5.2)', function () {
    it('entrada, saída e correção pendentes aparecem; OS sem pendência não', function () {
        $donoDe = fn () => Owner::factory()->create();
        $lancar = fn (ServiceOrder $os, string $prefixo) => $os->update(["{$prefixo}_at" => now(), "{$prefixo}_by" => $this->admin->id]);

        $soEntrada = osEntrada($donoDe(), $this->admin, ['serialNumber' => 'R1']);
        $soSaida = osEntrada($donoDe(), $this->admin, ['serialNumber' => 'R2']);
        $lancar($soSaida, 'dpa_base_entry');
        $soSaida = osSaida($soSaida, $this->admin);
        $soCorrecao = osEntrada($donoDe(), $this->admin, ['serialNumber' => 'R3']);
        $lancar($soCorrecao, 'dpa_base_entry');
        Livewire::actingAs($this->admin)->test(ViewServiceOrder::class, ['record' => $soCorrecao->id])
            ->callAction('reverse', data: ['reason' => 'Entrada registrada por engano']);
        $semPendencia = osEntrada($donoDe(), $this->admin, ['serialNumber' => 'R4']);
        $lancar($semPendencia, 'dpa_base_entry');
        $semPendencia = osSaida($semPendencia, $this->admin);
        $lancar($semPendencia, 'dpa_base_exit');
        $estornadaSemLancar = osEntrada($donoDe(), $this->admin, ['serialNumber' => 'R5']);
        Livewire::actingAs($this->admin)->test(ViewServiceOrder::class, ['record' => $estornadaSemLancar->id])
            ->callAction('reverse', data: ['reason' => 'Entrada registrada por engano']);

        expect($soCorrecao->fresh()->status)->toBe(ServiceOrderStatus::Reversed)
            ->and($soCorrecao->fresh()->dpa_base_fix_pending)->toBeTrue();

        Livewire::actingAs(osUsuario('viewer'))->test(ListServiceOrders::class)
            ->filterTable('dpa_base_pending')
            ->assertCanSeeTableRecords([$soEntrada, $soSaida, $soCorrecao])
            ->assertCanNotSeeTableRecords([$semPendencia, $estornadaSemLancar]);
    });

    it('"Pendente" no detalhe só quando a regra vale (achado 22)', function () {
        $estornada = osEntrada(Owner::factory()->create(), $this->admin);
        Livewire::actingAs($this->admin)->test(ViewServiceOrder::class, ['record' => $estornada->id])
            ->callAction('reverse', data: ['reason' => 'Entrada registrada por engano']);
        $entregue = osEntrada(Owner::factory()->create(), $this->admin, ['serialNumber' => 'P2']);
        $entregue->update(['dpa_base_entry_at' => now(), 'dpa_base_entry_by' => $this->admin->id]);
        $entregue = osSaida($entregue, $this->admin);

        $this->actingAs($this->admin);
        $this->get(ServiceOrderResource::getUrl('view', ['record' => $estornada]))->assertOk()->assertDontSee('Pendente');
        $this->get(ServiceOrderResource::getUrl('view', ['record' => $entregue]))->assertOk()->assertSee('Pendente');
    });
});

describe('estorno de saída pela tela (achados 4 e 19)', function () {
    it('admin estorna a saída: a OS reabre e a arma volta', function () {
        $os = osSaida(osEntrada(Owner::factory()->create(), $this->admin), $this->admin);

        Livewire::actingAs($this->admin)->test(ViewServiceOrder::class, ['record' => $os->id])
            ->mountAction('reverse')
            ->assertMountedActionModalSee('Estorno da saída')
            ->fillForm(['reason' => 'Saída registrada por engano'])
            ->callMountedAction()
            ->assertNotified('Movimento estornado');

        expect($os->fresh()->status)->toBe(ServiceOrderStatus::Open)
            ->and(Firearm::sole()->open_service_order_id)->toBe($os->id);
    });

    it('modal aberto para a entrada não estorna a saída registrada depois', function () {
        $os = osEntrada(Owner::factory()->create(), $this->admin);

        $page = Livewire::actingAs($this->admin)->test(ViewServiceOrder::class, ['record' => $os->id])
            ->mountAction('reverse')
            ->assertMountedActionModalSee('Estorno da entrada');
        osSaida($os, osUsuario('operator')); // outro balcão entrega a arma antes da confirmação

        $page->fillForm(['reason' => 'Entrada registrada por engano'])
            ->callMountedAction()
            ->assertNotified('Não foi possível concluir');

        expect($os->fresh()->status)->toBe(ServiceOrderStatus::Delivered)
            ->and($os->movements()->where('is_reversal', true)->exists())->toBeFalse();
    });

    it('notas da correção ficam ocultas para o viewer', function () {
        $os = osSaidaLancadaEEstornada(osEntrada(Owner::factory()->create(), $this->admin), $this->admin);
        expect($os->dpa_base_fix_notes)->toContain('PROT-7788');

        $url = ServiceOrderResource::getUrl('view', ['record' => $os]);
        $this->actingAs(osUsuario('viewer'))->get($url)->assertOk()
            ->assertDontSee('Notas para a correção')->assertDontSee('PROT-7788');
        $this->actingAs($this->admin)->get($url)->assertOk()->assertSee('PROT-7788');
    });
});

describe('DPA-BASE em corrida (achado 3)', function () {
    it('se outro balcão lançou antes, recusa com aviso e não duplica o evento', function () {
        $operador = osUsuario('operator');
        $outro = osUsuario('operator');
        $os = osEntrada(Owner::factory()->create(), $operador);

        $page = Livewire::actingAs($operador)->test(ViewServiceOrder::class, ['record' => $os->id])
            ->mountAction('markDpaBaseEntry')
            ->fillForm(['protocol' => 'MEU']);

        // O outro lança logo depois de a tela conferir a Policy (antes da transação desta ação).
        $feito = false;
        Gate::after(function ($user, string $ability) use (&$feito, $os, $outro) {
            if ($ability === 'markDpaBaseEntry' && ! $feito) {
                $feito = true;
                DB::table('service_orders')->where('id', $os->id)
                    ->update(['dpa_base_entry_at' => now(), 'dpa_base_entry_by' => $outro->id, 'dpa_base_entry_protocol' => 'DELE']);
            }
        });

        $page->callMountedAction()->assertNotified('Não foi possível concluir');

        $os->refresh();
        expect($feito)->toBeTrue()
            ->and($os->dpa_base_entry_by)->toBe($outro->id)
            ->and($os->dpa_base_entry_protocol)->toBe('DELE')
            ->and(DB::table('activity_log')->where('event', 'custody.dpa_base_marked')->exists())->toBeFalse();
    });
});

describe('saída de dono CNPJ (achado 19)', function () {
    it('retira com o CPF do responsável', function () {
        $dono = Owner::factory()->cnpj()->create(['responsible_cpf' => '12345678909']);
        $os = osEntrada($dono, $this->admin);

        Livewire::actingAs(osUsuario('operator'))->test(ViewServiceOrder::class, ['record' => $os->id])
            ->callAction('registerExit', data: [
                'service_performed' => 'Troca de mola', 'delivered_to_name' => 'Responsável',
                'delivered_to_document' => '123.456.789-09', 'delivered_to_id_doc' => 'RG 1',
            ])
            ->assertNotified('Saída registrada');

        expect($os->fresh()->status)->toBe(ServiceOrderStatus::Delivered)
            ->and($os->fresh()->delivered_to_document)->toBe('12345678909');
    });
});

describe('dono novo na entrada (achados 7 e 13)', function () {
    $criarDono = fn (array $dados) => Livewire::test(CreateServiceOrder::class)
        ->callAction(TestAction::make('createOption')->schemaComponent('owner_id', 'form'), data: $dados);

    it('grava o telefone só com dígitos', function () use ($criarDono) {
        $this->actingAs(osUsuario('operator'));

        $criarDono(['document_type' => 'cpf', 'document' => '123.456.789-09', 'name' => 'Fulano', 'phone' => '(11) 99999-8888'])
            ->assertHasNoActionErrors();

        expect(Owner::sole()->phone)->toBe('11999998888');
    });

    it('telefone vazio vira null', function () use ($criarDono) {
        $this->actingAs(osUsuario('operator'));

        $criarDono(['document_type' => 'cpf', 'document' => '123.456.789-09', 'name' => 'Fulano', 'phone' => ''])
            ->assertHasNoActionErrors();

        expect(Owner::sole()->phone)->toBeNull();
    });

    it('recusa CPF do responsável com letras', function () use ($criarDono) {
        $this->actingAs(osUsuario('operator'));

        $criarDono([
            'document_type' => 'cnpj', 'document' => '11.222.333/0001-81', 'name' => 'Clube',
            'responsible_name' => 'Fulano', 'responsible_cpf' => '123456789a09',
        ])->assertHasActionErrors(['responsible_cpf']);

        expect(Owner::count())->toBe(0);
    });

    it('documento cadastrado por outro balcão no meio do caminho vira erro no campo (23505)', function () use ($criarDono) {
        $this->actingAs(osUsuario('operator'));
        $feito = false;
        Owner::creating(function (Owner $novo) use (&$feito) {
            if (! $feito) {
                $feito = true;
                Owner::withoutEvents(fn () => Owner::factory()->create(['document' => $novo->document]));
            }
        });

        $criarDono(['document_type' => 'cpf', 'document' => '123.456.789-09', 'name' => 'Fulano'])
            ->assertHasActionErrors(['document']);

        // O INSERT simulado roda dentro do mesmo savepoint e é desfeito junto; numa corrida real o outro já foi gravado.
        expect($feito)->toBeTrue()->and(Owner::count())->toBe(0);
    });

    it('owner_id adulterado vira erro de campo, não 500', function () {
        $this->actingAs(osUsuario('operator'));

        Livewire::test(CreateServiceOrder::class)
            ->fillForm(osFormEntrada(Owner::factory()->create(), ['owner_id' => 'abc']))
            ->call('create')
            ->assertHasFormErrors(['owner_id']);

        expect(ServiceOrder::count())->toBe(0);
    });
});

describe('auditoria e cadastros arquivados (achados 11 e 19)', function () {
    it('o conteúdo das observações não vai para o activity_log', function () {
        $os = osEntrada(Owner::factory()->create(), $this->admin);

        Livewire::actingAs($this->admin)->test(ViewServiceOrder::class, ['record' => $os->id])
            ->callAction('editReferenceNotes', data: ['reference_notes' => 'Texto sigiloso das observações'])
            ->assertHasNoActionErrors();

        expect($os->fresh()->reference_notes)->toBe('Texto sigiloso das observações')
            ->and(DB::table('activity_log')->where('properties', 'like', '%sigiloso%')->exists())->toBeFalse()
            ->and(DB::table('activity_log')->where('subject_id', $os->id)->where('event', 'updated')->exists())->toBeTrue();
    });

    it('operador arquivado continua com nome na lista, no detalhe e no filtro', function () {
        $operador = osUsuario('operator');
        $operador->update(['name' => 'Operador Antigo']);
        $os = osEntrada(Owner::factory()->create(), $operador);
        $operador->delete();

        $this->actingAs($this->admin);
        $this->get(ServiceOrderResource::getUrl('index'))->assertOk()->assertSee('Operador Antigo');
        $this->get(ServiceOrderResource::getUrl('view', ['record' => $os]))->assertOk()->assertSee('Operador Antigo');
        Livewire::test(ListServiceOrders::class)
            ->filterTable('created_by', $operador->id)
            ->assertCanSeeTableRecords([$os]);
    });
});
