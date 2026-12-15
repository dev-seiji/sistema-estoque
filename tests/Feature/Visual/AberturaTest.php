<?php

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

const AB_SENHA = 'Senha-Certa-123';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->usuario = User::factory()->create(['name' => 'Fulano Abertura', 'email' => 'abertura@example.test', 'password' => AB_SENHA])->assignRole('operator');
    // Arquivos temporários com nome aleatório: a validação (CompanyLogo, D28) exige arquivo real em public/,
    // e a logo local da instalação (public/images/logo.png) nunca é tocada.
    $this->arquivos = [];
    $this->criar = function (string $extensao): string {
        $relativo = 'images/teste-abertura-'.bin2hex(random_bytes(6)).'.'.$extensao;
        @mkdir(dirname(public_path($relativo)), 0777, true);
        file_put_contents(public_path($relativo), 'x');
        $this->arquivos[] = public_path($relativo);

        return $relativo;
    };
    $this->logo = ($this->criar)('png');
    config(['company.loading_path' => null, 'company.logo_path' => $this->logo, 'company.name' => 'Oficina Teste']);
});

afterEach(function () {
    foreach ($this->arquivos as $arquivo) {
        @unlink($arquivo);
    }
});

function abEntrar(): void
{
    Livewire::test(Login::class)->fillForm(['email' => 'abertura@example.test', 'password' => AB_SENHA])
        ->call('authenticate')->assertHasNoFormErrors()->assertRedirect();
}

it('a tela de abertura aparece na primeira página depois do login e não na segunda', function () {
    $this->get('/admin/login')->assertDontSee('painel-abertura', false);

    abEntrar();

    $html = $this->get('/admin')->assertOk()
        ->assertSee('id="painel-abertura" role="status" aria-label="Carregando"', false)->getContent();
    // A tela em si não leva dados do usuário nem caminhos internos (o resto do painel mostra o nome normalmente).
    $inicio = strpos($html, '<div id="painel-abertura"');
    $tela = substr($html, $inicio, strpos($html, '</style>', $inicio) - $inicio);
    expect($tela)->not->toContain('Fulano Abertura')->not->toContain('abertura@example.test')
        ->not->toContain(base_path())->not->toContain(public_path());
    $this->get('/admin')->assertOk()->assertDontSee('painel-abertura', false);
});

it('quem já estava logado (sem login novo) não vê a tela', function () {
    $this->actingAs($this->usuario)->get('/admin')->assertOk()->assertDontSee('painel-abertura', false);
});

it('sem COMPANY_LOADING_PATH usa a logo com animação em CSS', function () {
    abEntrar();

    $this->get('/admin')->assertSee('class="painel-abertura-logo"', false)
        ->assertSee(asset($this->logo), false)->assertDontSee('<video', false);
});

it('com .webm usa <video> e some no fim do vídeo', function () {
    config(['company.loading_path' => $video = ($this->criar)('webm')]);
    abEntrar();

    $this->get('/admin')->assertSee('<video src="'.asset($video).'" autoplay muted playsinline', false)
        ->assertSee('painel-abertura-video', false)->assertSee("addEventListener('ended'", false);
});

it('com imagem animada usa <img>', function () {
    config(['company.loading_path' => $gif = ($this->criar)('gif')]);
    abEntrar();

    $this->get('/admin')->assertSee('<img src="'.asset($gif).'"', false)
        ->assertDontSee('<video', false)->assertDontSee('class="painel-abertura-logo"', false);
});

it('sem logo mostra o nome da empresa', function () {
    config(['company.logo_path' => null]);
    abEntrar();

    $this->get('/admin')->assertSee('<span class="painel-abertura-nome">Oficina Teste</span>', false);
});

it('caminho de animação inválido (fora de public/, com .. ou inexistente) cai na logo', function (string $caminho) {
    config(['company.loading_path' => $caminho]);
    abEntrar();

    $this->get('/admin')->assertSee('class="painel-abertura-logo"', false)->assertDontSee('<video', false);
})->with(['inexistente' => 'images/nao-existe.webm', 'subindo' => '../.env', 'url' => 'https://exemplo.test/a.webm']);
