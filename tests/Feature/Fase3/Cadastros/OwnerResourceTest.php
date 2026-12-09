<?php

use App\Filament\Resources\Owners\OwnerResource;
use App\Filament\Resources\Owners\Pages\CreateOwner;
use App\Filament\Resources\Owners\Pages\EditOwner;
use App\Filament\Resources\Owners\Pages\ListOwners;
use App\Filament\Resources\Owners\Pages\ViewOwner;
use App\Models\Owner;
use App\Models\User;
use Database\Factories\OwnerFactory;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

require_once __DIR__."/Helpers.php";

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->operator = User::factory()->create()->assignRole('operator');
    $this->viewer = User::factory()->create()->assignRole('viewer');
    $this->cpf = OwnerFactory::gerarCpf();
    $this->dono = Owner::factory()->create([
        'document' => $this->cpf, 'name' => 'Dono Cadastro', 'phone' => '11988887777', 'email' => 'dono-cadastro@example.test',
        'address_street' => 'Rua Sigilosa Cadastro', 'address_number' => '4321', 'address_complement' => 'Apto Oculto',
        'address_district' => 'Bairro Oculto', 'address_city' => 'Cidade Oculta', 'address_state' => 'ZZ', 'zip_code' => '09876543',
    ]);
    $this->empresa = Owner::factory()->cnpj()->create(['name' => 'Empresa Cadastro']);
});

describe('acesso por papel', function () {
    it('admin e operator abrem lista, detalhe, criar e editar', function (string $papel) {
        $this->actingAs($this->{$papel});

        $this->get(OwnerResource::getUrl('index'))->assertOk();
        $this->get(OwnerResource::getUrl('create'))->assertOk();
        $this->get(OwnerResource::getUrl('view', ['record' => $this->dono]))->assertOk();
        $this->get(OwnerResource::getUrl('edit', ['record' => $this->dono]))->assertOk();
    })->with(['admin', 'operator']);

    it('viewer abre lista e detalhe, mas recebe 403 em criar e editar', function () {
        $this->actingAs($this->viewer);

        $this->get(OwnerResource::getUrl('index'))->assertOk();
        $this->get(OwnerResource::getUrl('view', ['record' => $this->dono]))->assertOk();
        $this->get(OwnerResource::getUrl('create'))->assertForbidden();
        $this->get(OwnerResource::getUrl('edit', ['record' => $this->dono]))->assertForbidden();
    });

    it('só o admin vê Arquivar e Apagar contato; Editar é de admin e operator', function () {
        $this->actingAs($this->admin);
        Livewire::test(ViewOwner::class, ['record' => $this->dono->id])
            ->assertActionVisible('edit')->assertActionVisible('delete')->assertActionVisible('eraseContact')->assertActionHidden('restore');
        Livewire::test(ListOwners::class)
            ->assertActionVisible(TestAction::make('delete')->table($this->dono))
            ->assertActionVisible(TestAction::make('edit')->table($this->dono));

        $this->actingAs($this->operator);
        Livewire::test(ViewOwner::class, ['record' => $this->dono->id])
            ->assertActionVisible('edit')->assertActionHidden('delete')->assertActionHidden('eraseContact')->assertActionHidden('restore');
        Livewire::test(ListOwners::class)
            ->assertActionHidden(TestAction::make('delete')->table($this->dono))
            ->assertActionVisible(TestAction::make('edit')->table($this->dono));

        $this->actingAs($this->viewer);
        Livewire::test(ViewOwner::class, ['record' => $this->dono->id])
            ->assertActionHidden('edit')->assertActionHidden('delete')->assertActionHidden('eraseContact')->assertActionHidden('restore');
        Livewire::test(ListOwners::class)
            ->assertActionHidden(TestAction::make('delete')->table($this->dono))
            ->assertActionHidden(TestAction::make('edit')->table($this->dono))
            ->assertActionVisible(TestAction::make('view')->table($this->dono));
    });

    it('só o admin restaura um dono arquivado', function () {
        $this->dono->delete();

        $this->actingAs($this->operator);
        Livewire::test(ViewOwner::class, ['record' => $this->dono->id])->assertActionHidden('restore');
        $this->actingAs($this->viewer);
        Livewire::test(ViewOwner::class, ['record' => $this->dono->id])->assertActionHidden('restore');

        $this->actingAs($this->admin);
        Livewire::test(ViewOwner::class, ['record' => $this->dono->id])
            ->assertActionHidden('delete')
            ->callAction('restore')->assertNotified();

        expect($this->dono->fresh()->trashed())->toBeFalse();
    });

    it('o admin arquiva pela tabela', function () {
        $this->actingAs($this->admin);
        Livewire::test(ListOwners::class)->callAction(TestAction::make('delete')->table($this->dono));

        expect($this->dono->fresh()->trashed())->toBeTrue();
    });
});

describe('máscara para o viewer (LGPD)', function () {
    it('lista e detalhe não mostram documento, contato nem endereço crus', function () {
        $this->actingAs($this->viewer);
        $crus = [$this->cpf, '11988887777', 'dono-cadastro@example.test', 'Rua Sigilosa Cadastro', 'Apto Oculto',
            'Bairro Oculto', 'Cidade Oculta', '09876543', $this->empresa->document, $this->empresa->responsible_cpf];
        $mascarado = '***.'.substr($this->cpf, 3, 3).'.'.substr($this->cpf, 6, 3).'-**';

        $lista = $this->get(OwnerResource::getUrl('index'))->assertOk()->assertSee($mascarado)->assertSee('(oculto)');
        $detalhe = $this->get(OwnerResource::getUrl('view', ['record' => $this->dono]))->assertOk()->assertSee($mascarado)->assertSee('(oculto)');
        $empresa = $this->get(OwnerResource::getUrl('view', ['record' => $this->empresa]))->assertOk()
            ->assertSee('****'.substr($this->empresa->document, -4))
            ->assertSee('***.'.substr($this->empresa->responsible_cpf, 3, 3).'.'.substr($this->empresa->responsible_cpf, 6, 3).'-**');

        foreach ($crus as $cru) {
            $lista->assertDontSee($cru);
            $detalhe->assertDontSee($cru);
            $empresa->assertDontSee($cru);
        }
    });

    it('operator vê os dados completos', function () {
        $this->actingAs($this->operator);

        $this->get(OwnerResource::getUrl('view', ['record' => $this->dono]))
            ->assertSee($this->cpf)->assertSee('dono-cadastro@example.test')->assertSee('Rua Sigilosa Cadastro');
    });
});

describe('busca', function () {
    it('acha o dono pelo CPF com e sem máscara, pelo telefone e pelo nome', function (string $busca) {
        $this->actingAs($this->operator);
        $busca = str_replace('{cpf}', $this->cpf, $busca);
        $busca = str_replace('{cpf_mascara}', substr($this->cpf, 0, 3).'.'.substr($this->cpf, 3, 3).'.'.substr($this->cpf, 6, 3).'-'.substr($this->cpf, 9), $busca);

        Livewire::test(ListOwners::class)->searchTable($busca)
            ->assertCanSeeTableRecords([$this->dono])->assertCanNotSeeTableRecords([$this->empresa]);
    })->with(['{cpf}', '{cpf_mascara}', '(11) 98888-7777', 'dono cadastro']);
});

describe('formulário', function () {
    it('cria dono CPF com máscara colada, salva só dígitos e preenche autoria', function () {
        $this->actingAs($this->operator);
        $cpf = OwnerFactory::gerarCpf();
        $mascara = substr($cpf, 0, 3).'.'.substr($cpf, 3, 3).'.'.substr($cpf, 6, 3).'-'.substr($cpf, 9);

        Livewire::test(CreateOwner::class)
            ->fillForm(['document_type' => 'cpf', 'document' => $mascara, 'name' => 'Novo Dono', 'phone' => '(11) 3333-4444', 'zip_code' => '01234-567'])
            ->call('create')->assertHasNoFormErrors();

        $novo = Owner::where('name', 'Novo Dono')->sole();
        expect($novo->document)->toBe($cpf)->and($novo->phone)->toBe('1133334444')->and($novo->zip_code)->toBe('01234567')
            ->and($novo->created_by)->toBe($this->operator->id)->and($novo->updated_by)->toBe($this->operator->id);
    });

    it('recusa CPF inválido, CNPJ sem responsável e documento já cadastrado', function () {
        $this->actingAs($this->operator);

        Livewire::test(CreateOwner::class)
            ->fillForm(['document_type' => 'cpf', 'document' => '12345678900', 'name' => 'X'])
            ->call('create')->assertHasFormErrors(['document']);
        Livewire::test(CreateOwner::class)
            ->fillForm(['document_type' => 'cnpj', 'document' => OwnerFactory::gerarCnpj(), 'name' => 'Y'])
            ->call('create')->assertHasFormErrors(['responsible_name' => 'required', 'responsible_cpf' => 'required']);
        Livewire::test(CreateOwner::class)
            ->fillForm(['document_type' => 'cpf', 'document' => $this->cpf, 'name' => 'Z'])
            ->call('create')->assertHasFormErrors(['document' => 'unique']);
    });

    it('ao trocar CNPJ por CPF limpa o responsável e registra quem editou', function () {
        $this->actingAs($this->admin);
        $cpf = OwnerFactory::gerarCpf();

        Livewire::test(EditOwner::class, ['record' => $this->empresa->id])
            ->fillForm(['document_type' => 'cpf', 'document' => $cpf])
            ->call('save')->assertHasNoFormErrors();

        expect($this->empresa->fresh())->responsible_cpf->toBeNull()->responsible_name->toBeNull()
            ->document->toBe($cpf)->updated_by->toBe($this->admin->id);
    });

    it('o campo ativo só aparece para o admin', function () {
        $this->actingAs($this->operator);
        Livewire::test(EditOwner::class, ['record' => $this->dono->id])->assertFormFieldHidden('is_active');
        $this->actingAs($this->admin);
        Livewire::test(EditOwner::class, ['record' => $this->dono->id])->assertFormFieldVisible('is_active');
    });
});

describe('regras de negócio', function () {
    it('arquivar dono com OS aberta vira aviso, sem exceção', function () {
        cadastrosAbrirOs($this->dono, $this->operator, 'SERIEOWN1');
        $this->actingAs($this->admin);

        Livewire::test(ViewOwner::class, ['record' => $this->dono->id])
            ->callAction('delete')->assertNotified('Não foi possível concluir');

        expect($this->dono->fresh()->trashed())->toBeFalse();
    });

    it('restaurar dono com documento já usado por outro ativo vira aviso', function () {
        $this->dono->delete();
        Owner::factory()->create(['document' => $this->cpf]);
        $this->actingAs($this->admin);

        Livewire::test(ViewOwner::class, ['record' => $this->dono->id])
            ->callAction('restore')->assertNotified('Não foi possível concluir');

        expect($this->dono->fresh()->trashed())->toBeTrue();
    });
});

describe('apagar contato (LGPD)', function () {
    it('zera contato e endereço e o log guarda só o evento e o id', function () {
        $this->actingAs($this->admin);

        Livewire::test(ViewOwner::class, ['record' => $this->dono->id])->callAction('eraseContact')->assertHasNoActionErrors();

        $dono = $this->dono->fresh();
        foreach (['phone', 'email', 'address_street', 'address_number', 'address_complement', 'address_district', 'address_city', 'address_state', 'zip_code'] as $campo) {
            expect($dono->{$campo})->toBeNull();
        }
        expect($dono->document)->toBe($this->cpf);

        $evento = DB::table('activity_log')->where('event', 'owner.contact_erased')->sole();
        expect(json_decode($evento->properties, true))->toBe(['owner_id' => $this->dono->id])
            ->and($evento->causer_id)->toBe($this->admin->id);

        $log = DB::table('activity_log')->get(['properties', 'attribute_changes'])->toJson();
        foreach (['11988887777', 'dono-cadastro@example.test', 'Rua Sigilosa Cadastro', '4321', 'Apto Oculto', 'Bairro Oculto', 'Cidade Oculta', '09876543'] as $valor) {
            expect($log)->not->toContain($valor);
        }
    });

    it('não aparece com OS aberta nem para operator e viewer', function () {
        $this->actingAs($this->operator);
        Livewire::test(ViewOwner::class, ['record' => $this->dono->id])->assertActionHidden('eraseContact');

        cadastrosAbrirOs($this->dono, $this->operator, 'SERIEOWN2');
        $this->actingAs($this->admin);
        Livewire::test(ViewOwner::class, ['record' => $this->dono->id])->assertActionHidden('eraseContact');
    });
});
