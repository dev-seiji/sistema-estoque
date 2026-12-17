<?php

// Tela Perfil (->profile()): as mesmas regras do cadastro de usuários (D31: senha de 12; D34: e-mail normalizado).

use App\Filament\Auth\EditProfile;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->usuario = User::factory()->create(['email' => 'perfil@exemplo.test', 'password' => 'senha-atual-1234'])->assignRole('operator');
    $this->actingAs($this->usuario);
});

it('o painel usa a EditProfile própria na tela Perfil', function () {
    expect(Filament::getDefaultPanel()->getProfilePage())->toBe(EditProfile::class);
});

it('recusa senha com menos de 12 caracteres e aceita com 12', function () {
    Livewire::test(EditProfile::class)
        ->fillForm(['password' => 'curta-11chr', 'passwordConfirmation' => 'curta-11chr', 'currentPassword' => 'senha-atual-1234'])
        ->call('save')->assertHasFormErrors(['password']);
    expect(Hash::check('senha-atual-1234', $this->usuario->fresh()->password))->toBeTrue();

    Livewire::test(EditProfile::class)
        ->fillForm(['password' => 'nova-senha-12', 'passwordConfirmation' => 'nova-senha-12', 'currentPassword' => 'senha-atual-1234'])
        ->call('save')->assertHasNoFormErrors();
    expect(Hash::check('nova-senha-12', $this->usuario->fresh()->password))->toBeTrue();
});

it('grava o e-mail em minúsculas e barra duplicata em outra caixa', function () {
    User::factory()->create(['email' => 'outro@exemplo.test']);

    Livewire::test(EditProfile::class)
        ->fillForm(['email' => ' OUTRO@Exemplo.test ', 'currentPassword' => 'senha-atual-1234'])
        ->call('save')->assertHasFormErrors(['email' => 'unique']);

    Livewire::test(EditProfile::class)
        ->fillForm(['email' => ' Novo@Exemplo.TEST ', 'currentPassword' => 'senha-atual-1234'])
        ->call('save')->assertHasNoFormErrors();
    expect($this->usuario->fresh()->email)->toBe('novo@exemplo.test');
});
