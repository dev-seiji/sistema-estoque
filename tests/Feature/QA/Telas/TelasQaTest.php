<?php

use App\Filament\Pages\Reports;
use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Filament\Resources\Owners\Pages\CreateOwner;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Models\Owner;
use App\Models\User;
use Database\Factories\OwnerFactory;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->actingAs($this->admin);
    app()->setLocale('pt_BR'); // locale de produção (docs/implantacao.md: APP_LOCALE=pt_BR)
});

function qaMensagens($teste): string
{
    return collect($teste->errors()->getMessages())->flatten()->implode(' | ');
}

it('C1: mensagens de validação do formulário de proprietário vêm em português', function () {
    $msgs = qaMensagens(Livewire::test(CreateOwner::class)
        ->fillForm(['document_type' => 'cpf', 'document' => '', 'name' => '', 'email' => 'x', 'address_state' => '1', 'zip_code' => '12'])
        ->call('create')->assertHasFormErrors(['document', 'name', 'email', 'address_state', 'zip_code']));

    expect($msgs)->not->toMatch('/\b(The|field|must be|required|valid email|has already been taken)\b/')
        ->toContain('é obrigatório')->toContain('e-mail válido');
});

it('C1: CPF duplicado e e-mail duplicado avisam em português', function () {
    $cpf = OwnerFactory::gerarCpf();
    Owner::factory()->create(['document' => $cpf]);
    $m1 = qaMensagens(Livewire::test(CreateOwner::class)->fillForm(['document_type' => 'cpf', 'document' => $cpf, 'name' => 'Fulano'])->call('create'));

    $m2 = qaMensagens(Livewire::test(CreateUser::class)
        ->fillForm(['name' => 'Outro', 'email' => $this->admin->email, 'password' => '12345678', 'role' => 'viewer'])->call('create'));

    expect($m1.' '.$m2)->not->toMatch('/\b(The|has already been taken)\b/')->toContain('Já existe');
});

it('C2: o nome do campo na mensagem de erro não vem com a primeira letra minúscula (cPF, uF)', function () {
    $msgs = qaMensagens(Livewire::test(CreateOwner::class)
        ->fillForm(['document_type' => 'cpf', 'document' => '123', 'address_state' => '1', 'zip_code' => '12'])
        ->call('create'));

    expect($msgs)->not->toContain('cPF')->and($msgs)->not->toContain('uF')->and($msgs)->not->toContain('cEP')
        ->and($msgs)->toContain('CPF/CNPJ')->toContain('UF')->toContain('CEP');
});

it('C3: a tela de auditoria mostra o evento em português, não created/updated', function () {
    Owner::factory()->create();

    $html = Livewire::test(ListActivityLogs::class)->html();

    expect($html)->not->toMatch('/>\s*(created|updated|deleted|restored)\s*</')->toContain('Criado');
});

it('C4: histórico por proprietário distingue donos com o mesmo nome', function () {
    Owner::factory()->create(['name' => 'João da Silva']);
    Owner::factory()->create(['name' => 'João da Silva']);

    $comp = collect(Livewire::test(Reports::class)->instance()->form->getFlatComponents())->first(fn ($c) => method_exists($c, 'getName') && $c->getName() === 'owner');
    $labels = collect($comp->getOptions())->values();

    expect($labels->unique())->toHaveCount(2);
});
