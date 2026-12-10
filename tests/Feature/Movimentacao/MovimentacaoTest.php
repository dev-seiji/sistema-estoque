<?php

use App\Actions\Custody\RegisterFirearmEntryAction;
use App\Actions\Custody\RegisterFirearmExitAction;
use App\Actions\Custody\ReverseFirearmMovementAction;
use App\DTOs\RegisterFirearmEntryData;
use App\DTOs\RegisterFirearmExitData;
use App\Enums\FirearmType;
use App\Enums\RegistrySystem;
use App\Enums\TransitDocType;
use App\Filament\Widgets\MovementsChartWidget;
use App\Filament\Widgets\MovementsStatsWidget;
use App\Models\Owner;
use App\Models\ServiceOrder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Widgets\StatsOverviewWidget\Stat;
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

function movEntrada(string $serie, User $ator): ServiceOrder
{
    return app(RegisterFirearmEntryAction::class)->execute(new RegisterFirearmEntryData(
        ownerId: Owner::factory()->create()->id, type: FirearmType::Pistola, brand: 'TAURUS', model: 'G2C',
        caliber: '9MM', serialNumber: $serie, registrySystem: RegistrySystem::Sinarm, registryNumber: 'REG0001',
        crafNumber: 'CRAF0001', crafValidUntil: null, transitDocType: TransitDocType::GuiaPf,
        transitDocNumber: 'GUIA0001', transitDocIssuer: 'PF', transitDocValidUntil: null,
        transitDocArchived: true, serviceRequested: 'Limpeza geral',
    ), $ator);
}

function movSaida(ServiceOrder $os, User $ator): ServiceOrder
{
    return app(RegisterFirearmExitAction::class)->execute($os, new RegisterFirearmExitData(
        servicePerformed: 'Troca de mola', deliveredToName: 'Quem Retira',
        deliveredToDocument: $os->owner_snapshot['document'], deliveredToIdDoc: 'RG 12.345.678-9',
        returnTransitDocNumber: 'RET0001', returnTransitDocValidUntil: CarbonImmutable::parse('2027-02-01'),
    ), $ator);
}

function movEm(string $quando): void
{
    test()->travelTo(CarbonImmutable::parse($quando, 'America/Sao_Paulo'));
}

/** @return array{labels: list<string>, in: list<int>, out: list<int>} */
function movGrafico(User $quem, string $filtro = '30d'): array
{
    $data = Livewire::actingAs($quem)->test(MovementsChartWidget::class)->set('filter', $filtro)->invade()->getData();

    return ['labels' => $data['labels'], 'in' => $data['datasets'][0]['data'], 'out' => $data['datasets'][1]['data']];
}

/** @return list<array{string, string, string}> rótulo, valor e descrição de cada cartão, na ordem */
function movCartoes(User $quem): array
{
    $stats = Livewire::actingAs($quem)->test(MovementsStatsWidget::class)->invade()->getStats();

    return array_map(fn (Stat $s) => [$s->getLabel(), (string) $s->getValue(), $s->getDescription()], $stats);
}

describe('acesso', function () {
    it('abre para os 3 papéis, com os dois widgets; sem papel não; sem login vai para o login', function () {
        foreach (['admin', 'operador', 'viewer'] as $quem) {
            $this->actingAs($this->{$quem})->get('/admin/movimentacao')->assertOk()
                ->assertSee('Movimentação')
                ->assertSeeLivewire(MovementsStatsWidget::class)->assertSeeLivewire(MovementsChartWidget::class);
        }
        $this->actingAs($this->semPapel)->get('/admin/movimentacao')->assertRedirect('/admin/login'); // sem papel nem entra no painel (D22)
        $this->actingAs($this->semPapel);
        expect(MovementsChartWidget::canView())->toBeFalse()->and(MovementsStatsWidget::canView())->toBeFalse();
        auth()->logout();
        $this->get('/admin/movimentacao')->assertRedirect('/admin/login');
        expect(MovementsChartWidget::canView())->toBeFalse()->and(MovementsStatsWidget::canView())->toBeFalse();
    });

    it('os widgets não aparecem no Dashboard', function () {
        $this->actingAs($this->admin)->get('/admin')->assertOk()
            ->assertDontSeeLivewire(MovementsChartWidget::class)->assertDontSeeLivewire(MovementsStatsWidget::class);
    });

    it('fica no menu colada em Relatórios, logo depois do Painel', function () {
        $html = $this->actingAs($this->admin)->get('/admin')->assertOk()->getContent();
        preg_match_all('/fi-sidebar-item-label[^>]*>\s*([^<]+?)\s*</', $html, $m);

        expect(array_slice($m[1], 0, 3))->toBe(['Painel de Controle', 'Movimentação', 'Relatórios']);
    });
});

describe('gráfico', function () {
    it('conta entradas e saídas por dia no fuso de São Paulo, com zero nos dias sem movimento', function () {
        movEm('2026-12-08 10:00');
        $a = movEntrada('SERIE0001', $this->operador);
        movEntrada('SERIE0002', $this->operador);
        movEm('2026-12-08 23:30'); // 02:30 UTC do dia 9: ainda é dia 8 aqui
        movEntrada('SERIE0003', $this->operador);
        movEm('2026-12-09 10:00');
        movSaida($a, $this->operador);
        movEm('2026-12-10 15:00');
        DB::statement("SET LOCAL TIME ZONE 'UTC'"); // prova o AT TIME ZONE: não depende do fuso da sessão

        $g = movGrafico($this->viewer);

        expect($g['labels'])->toHaveCount(30)
            ->and($g['labels'][0])->toBe('11/11')->and($g['labels'][29])->toBe('10/12')
            ->and(array_slice($g['in'], 27))->toBe([3, 0, 0])
            ->and(array_slice($g['out'], 27))->toBe([0, 1, 0])
            ->and(array_sum($g['in']) + array_sum($g['out']))->toBe(4);

        $s = movGrafico($this->viewer, '7d');
        expect($s['labels'])->toBe(['04/12', '05/12', '06/12', '07/12', '08/12', '09/12', '10/12'])
            ->and($s['in'])->toBe([0, 0, 0, 0, 3, 0, 0])->and($s['out'])->toBe([0, 0, 0, 0, 0, 1, 0]);
    });

    it('não conta o estorno nem o movimento estornado', function () {
        movEm('2026-12-09 10:00');
        $entradaEstornada = movEntrada('ESTORNO01', $this->operador);
        app(ReverseFirearmMovementAction::class)->execute($entradaEstornada->movements()->sole(), 'Lançamento feito por engano', $this->admin);
        $saidaEstornada = movSaida(movEntrada('ESTORNO02', $this->operador), $this->operador);
        app(ReverseFirearmMovementAction::class)->execute($saidaEstornada->movements()->latest('id')->first(), 'Saída lançada por engano', $this->admin);
        movEm('2026-12-10 15:00');

        $g = movGrafico($this->admin, '7d');

        // Sobra só a entrada da ESTORNO02 (a saída dela foi estornada).
        expect($g['in'])->toBe([0, 0, 0, 0, 0, 1, 0])->and($g['out'])->toBe([0, 0, 0, 0, 0, 0, 0]);
    });

    it('o filtro de 12 meses agrupa por mês', function () {
        movEm('2025-12-31 10:00'); // fora: 12 meses atrás
        movEntrada('MES00003', $this->operador);
        movEm('2026-01-15 10:00');
        $os = movEntrada('MES00001', $this->operador);
        movEm('2026-01-31 23:59'); // ainda janeiro no fuso local
        movEntrada('MES00002', $this->operador);
        movEm('2026-03-02 10:00');
        movSaida($os, $this->operador);
        movEm('2026-12-10 15:00');

        $g = movGrafico($this->operador, '12m');

        expect($g['labels'])->toBe(['Jan/26', 'Fev/26', 'Mar/26', 'Abr/26', 'Mai/26', 'Jun/26', 'Jul/26', 'Ago/26', 'Set/26', 'Out/26', 'Nov/26', 'Dez/26'])
            ->and($g['in'])->toBe([2, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0])
            ->and($g['out'])->toBe([0, 0, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0]);
    });
});

describe('cartões', function () {
    it('mostram a variação contra os 30 dias anteriores e o dia com mais movimento', function () {
        // Período anterior (12/10 a 10/11): 2 entradas, 1 saída.
        movEm('2026-10-20 10:00');
        $x = movEntrada('ANT00001', $this->operador);
        movEntrada('ANT00002', $this->operador);
        movSaida($x, $this->operador);
        // Período atual (11/11 a 10/12): 3 entradas, 1 saída; dia 05/12 com 3 movimentos.
        movEm('2026-11-20 10:00');
        movEntrada('ATU00001', $this->operador);
        movEm('2026-12-05 10:00');
        $y = movEntrada('ATU00002', $this->operador);
        movEntrada('ATU00003', $this->operador);
        movSaida($y, $this->operador);
        movEm('2026-12-10 15:00');

        expect(movCartoes($this->viewer))->toBe([
            ['Entradas no período', '3', '+50% vs 30 dias anteriores'],
            ['Saídas no período', '1', 'Igual aos 30 dias anteriores'],
            ['Dia com mais movimento', '05/12/2026', '3 movimento(s): 2 entrada(s), 1 saída(s)'],
        ]);
    });

    it('as bordas das janelas seguem o dia de São Paulo: atual de 11/11 a hoje, anterior de 12/10 a 10/11', function () {
        $bordas = ['2026-10-11 23:59:59', // fora das duas
            '2026-10-12 00:00:00', '2026-11-10 23:59:59', // anterior: primeiro e último instante
            '2026-11-11 00:00:00', '2026-12-10 00:00:00', '2026-12-10 23:59:59']; // atual: primeiro instante, hoje e último instante de hoje
        foreach ($bordas as $i => $quando) {
            movEm($quando);
            movEntrada("BORDA00{$i}", $this->operador);
        }

        expect(movCartoes($this->viewer))->toBe([
            ['Entradas no período', '3', '+50% vs 30 dias anteriores'],
            ['Saídas no período', '0', 'Igual aos 30 dias anteriores'],
            ['Dia com mais movimento', '10/12/2026', '2 movimento(s): 2 entrada(s), 0 saída(s)'],
        ]);
    });

    it('a variação dá +N quando antes era zero e ±<1% quando arredonda para zero', function (int $agora, int $antes, string $texto) {
        $stat = (new ReflectionMethod(MovementsStatsWidget::class, 'compare'))->invoke(new MovementsStatsWidget, 'Entradas no período', $agora, $antes);

        expect($stat->getDescription())->toBe("{$texto} vs 30 dias anteriores");
    })->with([
        'antes zero' => [3, 0, '+3'],
        'alta de 0,1%' => [1001, 1000, '+<1%'],
        'queda de 0,1%' => [1000, 1001, '-<1%'],
    ]);

    it('queda fica negativa e sem movimento não quebra', function () {
        expect(movCartoes($this->admin)[2])->toBe(['Dia com mais movimento', '—', 'Nenhum movimento no período']);

        movEm('2026-11-01 10:00');
        movEntrada('ANT00001', $this->operador);
        movEntrada('ANT00002', $this->operador);
        movEm('2026-12-01 10:00');
        movEntrada('ATU00001', $this->operador);
        movEm('2026-12-10 15:00');

        expect(movCartoes($this->admin)[0])->toBe(['Entradas no período', '1', '-50% vs 30 dias anteriores']);
    });
});
