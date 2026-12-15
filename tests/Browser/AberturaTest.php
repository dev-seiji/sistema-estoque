<?php

// Tela de abertura depois do login num navegador de verdade (Pest + Playwright, D25).
// Fora da suíte padrão: `php artisan test tests/Browser`. A foto fica em tests/Browser/Screenshots/abertura.png.

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('depois do login a tela de abertura aparece, some sozinha e não volta na recarga', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    User::factory()->create(['email' => 'abertura@example.test', 'password' => 'Senha-Certa-123'])->assignRole('admin');

    $tela = visit('/admin/login')->resize(1500, 950)
        ->type('input[type=email]', 'abertura@example.test')
        ->type('input[type=password]', 'Senha-Certa-123')
        ->press('Entrar')
        ->wait(1);

    // A foto do Pest adianta as animações até o fim (a tela sumiria): tira a saída só para a foto e depois a reinicia.
    $tela->assertScript("document.getElementById('painel-abertura')?.getAttribute('role') === 'status'")
        ->assertScript("(() => { window.saida = document.getAnimations().find(a => a.animationName === 'painel-abertura-sai'); window.saida.cancel(); return true; })()")
        ->screenshot(fullPage: false, filename: 'abertura')
        ->assertScript('(() => { window.saida.play(); return true; })()')
        // Some sozinha (1,6 s + 0,4 s de fade) e deixa de receber cliques.
        ->assertScript("async () => { const t = document.getElementById('painel-abertura'); for (let i = 0; i < 50; i++) { if (getComputedStyle(t).visibility === 'hidden') return true; await new Promise(r => setTimeout(r, 100)); } return false; }")
        ->assertNoJavaScriptErrors()
        ->refresh()
        ->assertScript("document.getElementById('painel-abertura') === null")
        ->assertSee('Armas na oficina');
});
