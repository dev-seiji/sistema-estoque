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
use App\Providers\Filament\AdminPanelProvider;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Filament\Panel;
use Filament\PanelRegistry;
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
    // Isola identidade da oficina para nunca vazar o .env local nem public/images/logo.png nas capturas.
    config([
        'company.name' => 'Oficina Teste',
        'company.cnpj' => null,
        'company.address' => null,
        'company.phone' => null,
        'company.gunsmith_name' => null,
        'company.gunsmith_pf_license' => null,
        'company.privacy_contact' => null,
        'company.support_whatsapp' => null,
        'company.logo_path' => null,
        'company.primary_color' => null,
    ]);
    $registry = app(PanelRegistry::class);
    $panel = (new AdminPanelProvider(app()))->panel(Panel::make());
    $registry->panels['admin'] = $panel;
    $registry->defaultPanel = $panel;
    Filament::setCurrentPanel($panel);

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

    // Widgets e gráfico carregam depois da página; o assertSee do plugin não espera, então a espera é em JS (até 5 s).
    $carregou = [
        'painel' => "document.body.innerText.includes('Armas na oficina') && document.body.innerText.includes('Backup')",
        'movimentacao' => "document.body.innerText.includes('Entradas e saídas') && document.querySelectorAll('.fi-wi-stats-overview-stat').length === 3 && !!document.querySelector('.fi-wi-chart canvas')?.\$chartjs",
    ];
    // Cor de fundo do body convertida para RGB num canvas (o Filament usa oklch).
    $fundo = "(() => { const c = document.createElement('canvas').getContext('2d'); c.fillStyle = getComputedStyle(document.body).backgroundColor; c.fillRect(0, 0, 1, 1); return Array.from(c.getImageData(0, 0, 1, 1).data.slice(0, 3)).join(','); })()";

    foreach ($telas as $nome => $url) {
        $tela = visit($url)->resize(1500, 950);
        if (isset($carregou[$nome])) {
            $tela->assertScript("async () => { for (let i = 0; i < 50; i++) { if ({$carregou[$nome]}) return true; await new Promise(r => setTimeout(r, 100)); } return false; }");
        }
        $tela->assertNoJavaScriptErrors()
            ->assertScript("document.documentElement.classList.contains('dark')")
            ->assertScript($fundo, '10,10,10') // #0a0a0a, o preto fosco do D24
            ->assertDontSee('Laravel')
            ->screenshot(filename: $nome);
    }
});
