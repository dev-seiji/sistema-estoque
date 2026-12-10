<?php

// Conferência visual do D24 num navegador de verdade (Pest + Playwright), com o admin logado.
// Fora da suíte padrão: rodar com `php artisan test tests/Browser` (precisa do Playwright do ambiente).
// As fotos ficam em tests/Browser/Screenshots (fora do Git).

use App\Actions\Custody\RegisterFirearmEntryAction;
use App\Actions\Custody\RegisterFirearmExitAction;
use App\Actions\Custody\ReverseFirearmMovementAction;
use App\DTOs\RegisterFirearmEntryData;
use App\DTOs\RegisterFirearmExitData;
use App\Enums\FirearmType;
use App\Enums\RegistrySystem;
use App\Enums\TransitDocType;
use App\Models\FirearmMovement;
use App\Models\Owner;
use App\Models\ServiceOrder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function entradaTela(Owner $dono, string $serie, User $ator): ServiceOrder
{
    return app(RegisterFirearmEntryAction::class)->execute(new RegisterFirearmEntryData(
        ownerId: $dono->id, type: FirearmType::Pistola, brand: 'TAURUS', model: 'G2C', caliber: '9MM',
        serialNumber: $serie, registrySystem: RegistrySystem::Sinarm, registryNumber: 'REG0001',
        crafNumber: 'CRAF0001', crafValidUntil: null, transitDocType: TransitDocType::GuiaPf,
        transitDocNumber: 'GUIA0001', transitDocIssuer: 'PF', transitDocValidUntil: null,
        transitDocArchived: true, serviceRequested: 'Limpeza geral',
    ), $ator);
}

it('as telas logadas abrem no visual preto fosco, sem erro de JavaScript', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $admin = User::factory()->create(['name' => 'Admin Teste'])->assignRole('admin');

    // Uma OS em cada situação, para ver as três bolinhas.
    $aberta = entradaTela(Owner::factory()->create(), 'TELA001', $admin);
    $entregue = entradaTela(Owner::factory()->create(), 'TELA002', $admin);
    app(RegisterFirearmExitAction::class)->execute($entregue, new RegisterFirearmExitData(
        servicePerformed: 'Troca de mola', deliveredToName: 'Quem Retira',
        deliveredToDocument: $entregue->owner_snapshot['document'], deliveredToIdDoc: 'RG 12.345.678-9',
        returnTransitDocNumber: 'RET0001', returnTransitDocValidUntil: CarbonImmutable::parse('2027-02-01'),
    ), $admin);
    $estornada = entradaTela(Owner::factory()->create(), 'TELA003', $admin);
    app(ReverseFirearmMovementAction::class)->execute(
        FirearmMovement::where('service_order_id', $estornada->id)->sole(), 'Lançamento feito por engano', $admin,
    );

    $this->actingAs($admin);

    $telas = ['painel' => '/admin', 'movimentacao' => '/admin/movimentacao', 'relatorios' => '/admin/relatorios',
        'os' => '/admin/service-orders', 'os-aberta' => "/admin/service-orders/{$aberta->id}", 'os-detalhe' => "/admin/service-orders/{$entregue->id}",
        'os-nova' => '/admin/service-orders/create', 'armas' => '/admin/firearms', 'proprietarios' => '/admin/owners',
        'usuarios' => '/admin/users', 'usuario-editar' => "/admin/users/{$admin->id}/edit", 'auditoria' => '/admin/auditoria'];

    foreach ($telas as $nome => $url) {
        $tela = visit($url)->resize(1500, 950);
        if (in_array($nome, ['painel', 'movimentacao'], true)) {
            $tela->wait(2); // widgets e gráfico carregam depois da página
        }
        $tela->assertNoJavaScriptErrors()
            ->assertDontSee('Laravel')
            ->screenshot(filename: $nome);
    }
});
