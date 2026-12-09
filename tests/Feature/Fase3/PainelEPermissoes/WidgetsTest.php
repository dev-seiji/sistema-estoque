<?php

use App\Actions\Custody\RegisterFirearmEntryAction;
use App\Actions\Custody\RegisterFirearmExitAction;
use App\Actions\Custody\ReverseFirearmMovementAction;
use App\DTOs\RegisterFirearmEntryData;
use App\DTOs\RegisterFirearmExitData;
use App\Enums\FirearmType;
use App\Enums\RegistrySystem;
use App\Enums\TransitDocType;
use App\Filament\Widgets\DpaBasePendingWidget;
use App\Filament\Widgets\FirearmsPresentWidget;
use App\Filament\Widgets\ReconciliationAlertWidget;
use App\Models\FirearmReconciliation;
use App\Models\Owner;
use App\Models\ServiceOrder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->operador = User::factory()->create()->assignRole('operator');
    $this->viewer = User::factory()->create()->assignRole('viewer');
    $this->semPapel = User::factory()->create();
});

function ppEntradaW(string $serie, User $ator, ?Owner $dono = null): ServiceOrder
{
    return app(RegisterFirearmEntryAction::class)->execute(new RegisterFirearmEntryData(
        ownerId: ($dono ?? Owner::factory()->create())->id, type: FirearmType::Pistola, brand: 'TAURUS', model: 'G2C',
        caliber: '9MM', serialNumber: $serie, registrySystem: RegistrySystem::Sinarm, registryNumber: 'REG0001',
        crafNumber: 'CRAF0001', crafValidUntil: null, transitDocType: TransitDocType::GuiaPf,
        transitDocNumber: 'GUIA0001', transitDocIssuer: 'PF', transitDocValidUntil: null,
        transitDocArchived: true, serviceRequested: 'Limpeza geral',
    ), $ator);
}

function ppSaidaW(ServiceOrder $os, User $ator): ServiceOrder
{
    return app(RegisterFirearmExitAction::class)->execute($os, new RegisterFirearmExitData(
        servicePerformed: 'Troca de mola', deliveredToName: 'Quem Retira',
        deliveredToDocument: $os->owner_snapshot['document'], deliveredToIdDoc: 'RG 12.345.678-9',
        returnTransitDocNumber: 'RET0001', returnTransitDocValidUntil: CarbonImmutable::parse('2027-02-01'),
    ), $ator);
}

describe('quem vê cada widget', function () {
    it('armas presentes e DPA-BASE: os 3 papéis; sem papel e visitante não', function (string $widget) {
        foreach (['admin' => true, 'operador' => true, 'viewer' => true, 'semPapel' => false] as $quem => $ve) {
            $this->actingAs($this->{$quem});
            expect($widget::canView())->toBe($ve, $quem);
        }
        auth()->logout();
        expect($widget::canView())->toBeFalse();
    })->with(['armas presentes' => [FirearmsPresentWidget::class], 'DPA-BASE' => [DpaBasePendingWidget::class]]);

    it('conciliação: só o admin (F3-063)', function () {
        foreach (['admin' => true, 'operador' => false, 'viewer' => false, 'semPapel' => false] as $quem => $ve) {
            $this->actingAs($this->{$quem});
            expect(ReconciliationAlertWidget::canView())->toBe($ve, $quem);
        }
    });

    it('o painel mostra o alerta de conciliação só para o admin', function () {
        $this->actingAs($this->admin)->get('/admin')->assertOk()
            ->assertSeeLivewire(ReconciliationAlertWidget::class)->assertSeeLivewire(FirearmsPresentWidget::class);
        $this->actingAs($this->viewer)->get('/admin')->assertOk()
            ->assertDontSeeLivewire(ReconciliationAlertWidget::class)->assertSeeLivewire(DpaBasePendingWidget::class);
        $this->actingAs($this->operador)->get('/admin')->assertOk()
            ->assertDontSeeLivewire(ReconciliationAlertWidget::class)->assertSeeLivewire(FirearmsPresentWidget::class);
    });
});

describe('armas na oficina', function () {
    it('lista só OS abertas, a mais antiga primeiro', function () {
        $this->travelTo(CarbonImmutable::parse('2026-11-01 10:00'));
        $antiga = ppEntradaW('ANTIGA01', $this->operador);
        $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00'));
        $nova = ppEntradaW('NOVA0002', $this->operador);
        $entregue = ppSaidaW(ppEntradaW('SAIU0003', $this->operador), $this->operador);
        $this->travelTo(CarbonImmutable::parse('2026-11-21 10:00'));

        Livewire::actingAs($this->operador)->test(FirearmsPresentWidget::class)
            ->assertCanSeeTableRecords([$antiga, $nova], inOrder: true)
            ->assertCanNotSeeTableRecords([$entregue])
            ->assertTableColumnStateSet('dias', 20, $antiga)->assertTableColumnStateSet('dias', 1, $nova);
    });

    it('mascara a série para o viewer, e o operador vê completa', function () {
        $os = ppEntradaW('SERIE98765', $this->operador);

        Livewire::actingAs($this->viewer)->test(FirearmsPresentWidget::class)
            ->assertCanSeeTableRecords([$os])
            ->assertDontSee('SERIE98765')->assertSee('****8765')
            ->assertDontSee($os->owner_snapshot['document']);
        Livewire::actingAs($this->operador)->test(FirearmsPresentWidget::class)->assertSee('SERIE98765');
    });

    it('não quebra com a arma arquivada (divergência orphan_open_os, achado 11)', function () {
        $os = ppEntradaW('ARQUIV001', $this->operador);
        DB::table('firearms')->where('id', $os->firearm_id)->update(['open_service_order_id' => null, 'deleted_at' => now()]);

        Livewire::actingAs($this->admin)->test(FirearmsPresentWidget::class)
            ->assertCanSeeTableRecords([$os])->assertSee('TAURUS G2C (9MM)');
        $this->actingAs($this->admin)->get('/admin')->assertOk();
    });
});

describe('pendente no DPA-BASE (arquitetura 5.2)', function () {
    it('lista entrada, saída e correção pendentes, a mais antiga primeiro, com o tipo', function () {
        $this->travelTo(CarbonImmutable::parse('2026-11-01 10:00'));
        $entregue = ppSaidaW(ppEntradaW('ENTREGUE1', $this->operador), $this->operador);
        $this->travelTo(CarbonImmutable::parse('2026-11-02 10:00'));
        $correcao = ppEntradaW('CORRIGIR1', $this->operador);
        $correcao->forceFill(['dpa_base_entry_at' => now(), 'dpa_base_fix_pending' => true])->save();
        $this->travelTo(CarbonImmutable::parse('2026-11-03 10:00'));
        $aberta = ppEntradaW('ABERTA001', $this->operador);
        $lancada = ppEntradaW('LANCADA01', $this->operador);
        $lancada->forceFill(['dpa_base_entry_at' => now()])->save();
        // Entrada estornada sem ter sido lançada: nada a lançar nem corrigir.
        $estornada = ppEntradaW('ESTORNO01', $this->operador);
        app(ReverseFirearmMovementAction::class)->execute($estornada->movements()->sole(), 'Lançamento feito por engano', $this->admin);

        Livewire::actingAs($this->operador)->test(DpaBasePendingWidget::class)
            ->assertCanSeeTableRecords([$entregue, $correcao, $aberta], inOrder: true)
            ->assertCanNotSeeTableRecords([$lancada, $estornada->fresh()])
            ->assertTableColumnStateSet('pendencia', ['Entrada', 'Saída'], $entregue)
            ->assertTableColumnStateSet('pendencia', ['Correção'], $correcao)
            ->assertTableColumnStateSet('pendencia', ['Entrada'], $aberta);
    });

    it('não mostra campo protegido ao viewer', function () {
        $os = ppSaidaW(ppEntradaW('SERIE55555', $this->operador), $this->operador);

        Livewire::actingAs($this->viewer)->test(DpaBasePendingWidget::class)
            ->assertCanSeeTableRecords([$os])
            ->assertDontSee(['SERIE55555', $os->owner_snapshot['document'], 'RG 12.345.678-9']);
    });
});

describe('alerta de conciliação', function () {
    it('acende sem conciliação nas últimas 48 h ou com divergência, e apaga quando a última está ok', function () {
        $alerta = fn () => Livewire::actingAs($this->admin)->test(ReconciliationAlertWidget::class);
        $conciliacao = fn (string $status, int $divergencias, $quando) => FirearmReconciliation::create([
            'ran_at' => $quando, 'firearms_checked' => 3, 'discrepancies_found' => $divergencias,
            'status' => $status, 'details' => [],
        ]);

        $alerta()->assertSee('Sem conciliação nas últimas 48 h');

        $conciliacao('ok', 0, now()->subHours(49));
        $alerta()->assertSee('Sem conciliação nas últimas 48 h');

        $conciliacao('ok', 0, now()->subHour());
        $alerta()->assertSee('sem divergência');

        $conciliacao('mismatch_detected', 2, now());
        $alerta()->assertSee('2 divergência(s)');
    });

    it('divergência antiga (fim de semana, > 48 h) continua aparecendo como divergência (achado 12)', function () {
        FirearmReconciliation::create([
            'ran_at' => now()->subHours(68), 'firearms_checked' => 3, 'discrepancies_found' => 1,
            'status' => 'mismatch_detected', 'details' => [],
        ]);

        Livewire::actingAs($this->admin)->test(ReconciliationAlertWidget::class)
            ->assertSee('1 divergência(s)')->assertDontSee('Sem conciliação nas últimas 48 h');
    });
});
