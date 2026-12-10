<?php

use App\Actions\Custody\RegisterFirearmEntryAction;
use App\DTOs\RegisterFirearmEntryData;
use App\Enums\FirearmType;
use App\Enums\RegistrySystem;
use App\Enums\ServiceOrderStatus;
use App\Enums\TransitDocType;
use App\Models\Owner;
use App\Models\User;
use App\Providers\Filament\AdminPanelProvider;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Enums\ThemeMode;
use Filament\Facades\Filament;
use Filament\Panel;
use Filament\PanelRegistry;
use Filament\Support\Colors\Color;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

describe('visual modelo A (D24)', function () {
    $painel = fn () => (new AdminPanelProvider(app()))->panel(Panel::make());

    it('o painel é sempre escuro, sem botão de troca', function () use ($painel) {
        $p = $painel();

        expect($p->isDarkModeForced())->toBeTrue()
            ->and($p->getDefaultThemeMode())->toBe(ThemeMode::Dark);
    });

    it('o cinza é Neutral, sem o tom azulado do Slate', function () use ($painel) {
        expect($painel()->getColors()['gray'])->toBe(Color::Neutral);
    });

    it('o login carrega public/css/painel.css', function () {
        expect(file_exists(public_path('css/painel.css')))->toBeTrue();

        $this->get('/admin/login')->assertOk()->assertSee('css/painel.css', false)->assertSee('Entrar');
    });

    it('o login mostra o nome da empresa e não mostra "Laravel"', function () use ($painel) {
        config(['company.name' => 'Oficina Teste', 'app.name' => 'Sistema Estoque']);
        // O painel registrado foi montado no boot; troca pelo montado com a config do teste.
        app(PanelRegistry::class)->panels['admin'] = $painel();

        $this->get('/admin/login')->assertOk()
            ->assertSee('Oficina Teste')->assertDontSee('Laravel');
    });

    it('a bolinha da situação da OS: aberta neutra, entregue cinza, estornada vermelha', function () {
        expect(ServiceOrderStatus::Open->getColor())->toBe('primary')
            ->and(ServiceOrderStatus::Delivered->getColor())->toBe('gray')
            ->and(ServiceOrderStatus::Reversed->getColor())->toBe('danger');
    });
});

// QA do D24: toda tela do admin abre escura, com o CSS e sem "Laravel" (inclusive com uma OS aberta nas listas e no painel).
it('todas as telas do admin abrem com o visual novo e sem "Laravel"', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $admin = User::factory()->create()->assignRole('admin');
    $dono = Owner::factory()->create();
    $os = app(RegisterFirearmEntryAction::class)->execute(new RegisterFirearmEntryData(
        ownerId: $dono->id, type: FirearmType::Pistola, brand: 'TAURUS', model: 'G2C', caliber: '9MM',
        serialNumber: 'VIS123', registrySystem: RegistrySystem::Sinarm, registryNumber: 'REG0001',
        crafNumber: 'CRAF0001', crafValidUntil: null, transitDocType: TransitDocType::GuiaPf,
        transitDocNumber: 'GUIA0001', transitDocIssuer: 'PF', transitDocValidUntil: null,
        transitDocArchived: true, serviceRequested: 'Limpeza geral',
    ), $admin);
    $this->actingAs($admin);

    $urls = ['/admin', '/admin/movimentacao', '/admin/relatorios',
        '/admin/service-orders', '/admin/service-orders/create', "/admin/service-orders/{$os->id}",
        '/admin/firearms', "/admin/firearms/{$os->firearm_id}", "/admin/firearms/{$os->firearm_id}/edit",
        '/admin/owners', '/admin/owners/create', "/admin/owners/{$dono->id}", "/admin/owners/{$dono->id}/edit",
        '/admin/users', '/admin/users/create', "/admin/users/{$admin->id}", "/admin/users/{$admin->id}/edit",
        '/admin/auditoria'];

    foreach ($urls as $url) {
        $this->get($url)->assertOk()->assertSee('css/painel.css', false)
            ->assertSee('fi dark', false)->assertDontSee('fi-theme-switcher', false)->assertDontSee('Laravel');
    }
});

it('o cadastro (Pedir acesso) também abre escuro e sem "Laravel"', function () {
    $this->get('/admin/register')->assertOk()->assertSee('css/painel.css', false)
        ->assertSee('fi dark', false)->assertDontSee('fi-theme-switcher', false)->assertDontSee('Laravel');
});

// A cor do botão vem de dark:fi-bg-color-* na camada "utilities" do Filament; fora dela o botão volta a ser cinza.
it('as regras do botão principal e da chave ligada (brancos) ficam na camada utilities', function () {
    $css = file_get_contents(public_path('css/painel.css'));

    expect($css)->toMatch('/@layer utilities\s*\{\s*\.fi-btn\.fi-color-primary:not\(\.fi-outlined\)\s*\{[^}]*--dark-bg:\s*#fafafa/');
    // O bloco utilities é o último do arquivo: as regras da chave ficam nele, antes do } que o fecha.
    $utilities = substr($css, strpos($css, '@layer utilities'));
    $fim = strrpos($utilities, '}');
    $chave = strpos($utilities, '.fi-toggle.fi-toggle-on.fi-color-primary {');
    $bolinha = strpos($utilities, '.fi-toggle.fi-toggle-on.fi-color-primary > :first-child {');
    expect($chave)->toBeInt()->toBeLessThan($fim)
        ->and($bolinha)->toBeInt()->toBeLessThan($fim)
        ->and(trim(substr($utilities, $fim + 1)))->toBe('');
});

it('as páginas de erro saem em português, no visual escuro e sem "Laravel"', function () {
    $this->get('/pagina-que-nao-existe')->assertNotFound()
        ->assertSee('Página não encontrada')->assertSee('#0a0a0a', false)
        ->assertSee('Voltar ao painel')->assertDontSee('Laravel')->assertDontSee('Not Found');
});

// O .env local define APP_NAME; aqui os padrões são lidos com APP_NAME vazio (e sem MAIL_FROM_NAME/SESSION_COOKIE).
it('sem APP_NAME no ambiente, os padrões não dizem "Laravel"', function () {
    $nomes = ['APP_NAME' => '', 'MAIL_FROM_NAME' => '', 'SESSION_COOKIE' => null];
    [$env, $server, $getenv] = [$_ENV, $_SERVER, []];
    foreach ($nomes as $nome => $valor) {
        $getenv[$nome] = getenv($nome);
        unset($_ENV[$nome], $_SERVER[$nome]);
        putenv($nome);
        if ($valor !== null) {
            $_ENV[$nome] = $_SERVER[$nome] = $valor;
            putenv("{$nome}={$valor}");
        }
    }

    try {
        $app = require config_path('app.php');
        $session = require config_path('session.php');
        $mail = require config_path('mail.php');
    } finally {
        [$_ENV, $_SERVER] = [$env, $server];
        foreach ($getenv as $nome => $valor) {
            putenv($valor === false ? $nome : "{$nome}={$valor}");
        }
    }

    expect($app['name'])->toBe('Sistema Estoque')
        ->and($session['cookie'])->toBe('sistema-estoque-session')
        ->and($mail['from']['name'])->toBe('Sistema Estoque');
});
