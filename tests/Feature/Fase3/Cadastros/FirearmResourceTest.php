<?php

use App\Filament\Resources\Firearms\FirearmResource;
use App\Filament\Resources\Firearms\Pages\EditFirearm;
use App\Filament\Resources\Firearms\Pages\ListFirearms;
use App\Filament\Resources\Firearms\Pages\ViewFirearm;
use App\Models\Firearm;
use App\Models\Owner;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

require_once __DIR__.'/Helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->operator = User::factory()->create()->assignRole('operator');
    $this->viewer = User::factory()->create()->assignRole('viewer');
    $this->dono = Owner::factory()->create(['name' => 'Fulano Atirador']);
    $this->arma = Firearm::factory()->create([
        'owner_id' => $this->dono->id, 'brand' => 'GLOCK', 'model' => 'G17', 'serial_number' => 'ABC12345', 'registry_number' => 'REG98765432',
    ]);
    $this->outra = Firearm::factory()->create(['brand' => 'TAURUS', 'model' => 'TH9', 'serial_number' => 'ZZZ99999']);
});

describe('acesso por papel', function () {
    it('admin e operator abrem lista, detalhe e editar', function (string $papel) {
        $this->actingAs($this->{$papel});

        $this->get(FirearmResource::getUrl('index'))->assertOk();
        $this->get(FirearmResource::getUrl('view', ['record' => $this->arma]))->assertOk();
        $this->get(FirearmResource::getUrl('edit', ['record' => $this->arma]))->assertOk();
    })->with(['admin', 'operator']);

    it('viewer abre lista e detalhe, mas recebe 403 em editar', function () {
        $this->actingAs($this->viewer);

        $this->get(FirearmResource::getUrl('index'))->assertOk();
        $this->get(FirearmResource::getUrl('view', ['record' => $this->arma]))->assertOk();
        $this->get(FirearmResource::getUrl('edit', ['record' => $this->arma]))->assertForbidden();
    });

    it('não tem página nem botão de criar: a arma nasce na entrada da OS', function () {
        expect(FirearmResource::hasPage('create'))->toBeFalse();
        $this->actingAs($this->admin);
        Livewire::test(ListFirearms::class)->assertActionDoesNotExist('create');
    });

    it('só o admin arquiva e restaura; editar é de admin e operator', function () {
        $this->actingAs($this->admin);
        Livewire::test(ViewFirearm::class, ['record' => $this->arma->id])
            ->assertActionVisible('edit')->assertActionVisible('delete')->assertActionHidden('restore');

        foreach (['operator' => true, 'viewer' => false] as $papel => $edita) {
            $this->actingAs($this->{$papel});
            Livewire::test(ViewFirearm::class, ['record' => $this->arma->id])
                ->{$edita ? 'assertActionVisible' : 'assertActionHidden'}('edit')
                ->assertActionHidden('delete')->assertActionHidden('restore');
            Livewire::test(ListFirearms::class)
                ->assertActionHidden(TestAction::make('delete')->table($this->arma))
                ->assertActionVisible(TestAction::make('view')->table($this->arma));
        }

        $this->actingAs($this->admin);
        Livewire::test(ListFirearms::class)->callAction(TestAction::make('delete')->table($this->arma));
        expect($this->arma->fresh()->trashed())->toBeTrue();

        foreach (['operator', 'viewer'] as $papel) {
            $this->actingAs($this->{$papel});
            Livewire::test(ViewFirearm::class, ['record' => $this->arma->id])->assertActionHidden('restore');
        }

        $this->actingAs($this->admin);
        Livewire::test(ViewFirearm::class, ['record' => $this->arma->id])->callAction('restore');
        expect($this->arma->fresh()->trashed())->toBeFalse();
    });
});

describe('máscara para o viewer (LGPD)', function () {
    it('lista e detalhe não mostram série nem registro crus', function () {
        $this->actingAs($this->viewer);

        foreach ([FirearmResource::getUrl('index'), FirearmResource::getUrl('view', ['record' => $this->arma])] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('****2345')->assertDontSee('ABC12345')
                ->assertDontSee('REG98765432');
        }
        $this->get(FirearmResource::getUrl('view', ['record' => $this->arma]))->assertSee('****5432');
    });

    it('operator vê série e registro completos', function () {
        $this->actingAs($this->operator);

        $this->get(FirearmResource::getUrl('view', ['record' => $this->arma]))->assertSee('ABC12345')->assertSee('REG98765432');
    });
});

describe('busca e filtros', function () {
    it('acha a arma pela série com espaço e minúsculas, pela marca, modelo e dono', function (string $busca) {
        $this->actingAs($this->viewer);

        Livewire::test(ListFirearms::class)->searchTable($busca)
            ->assertCanSeeTableRecords([$this->arma])->assertCanNotSeeTableRecords([$this->outra]);
    })->with(['abc 12345', ' abc12345 ', 'glock', 'g17', 'fulano']); // viewer: série só inteira (QA B1)

    it('filtra as armas na oficina agora e as arquivadas', function () {
        cadastrosAbrirOs($this->dono, $this->operator, 'ABC12345', 'GLOCK');
        $this->outra->delete();
        $this->actingAs($this->operator);

        Livewire::test(ListFirearms::class)
            ->assertCanSeeTableRecords([$this->arma])->assertCanNotSeeTableRecords([$this->outra])
            ->filterTable('present')
            ->assertCanSeeTableRecords([$this->arma])->assertCountTableRecords(1)
            ->resetTableFilters()
            ->filterTable('trashed', false)
            ->assertCanSeeTableRecords([$this->outra])->assertCanNotSeeTableRecords([$this->arma]);
    });
});

describe('formulário', function () {
    it('normaliza marca e série ao salvar e registra quem editou', function () {
        $this->actingAs($this->operator);

        Livewire::test(EditFirearm::class, ['record' => $this->arma->id])
            ->fillForm(['brand' => '  glock ', 'serial_number' => 'abc 999-x', 'model' => 'G19'])
            ->call('save')->assertHasNoFormErrors();

        expect($this->arma->fresh())->brand->toBe('GLOCK')->serial_number->toBe('ABC999-X')->model->toBe('G19')
            ->updated_by->toBe($this->operator->id);
    });

    it('recusa série com caractere inválido', function () {
        $this->actingAs($this->operator);

        Livewire::test(EditFirearm::class, ['record' => $this->arma->id])
            ->fillForm(['serial_number' => 'ABC#123'])
            ->call('save')->assertHasFormErrors(['serial_number']);
    });

    it('marca e série de outra arma ativa viram erro no formulário, não 500', function () {
        $this->actingAs($this->operator);

        Livewire::test(EditFirearm::class, ['record' => $this->arma->id])
            ->fillForm(['brand' => 'taurus', 'serial_number' => 'zzz 99999'])
            ->call('save')->assertHasFormErrors(['serial_number']);

        expect($this->arma->fresh()->serial_number)->toBe('ABC12345');
        // A transação de fora continua usável depois do 23505.
        expect(Firearm::count())->toBe(2);
    });
});

describe('regras de negócio', function () {
    it('arquivar arma presente na oficina vira aviso, sem exceção', function () {
        cadastrosAbrirOs($this->dono, $this->operator, 'ABC12345', 'GLOCK');
        $this->actingAs($this->admin);

        Livewire::test(ViewFirearm::class, ['record' => $this->arma->id])
            ->callAction('delete')->assertNotified('Não foi possível concluir');

        expect($this->arma->fresh()->trashed())->toBeFalse();
    });

    it('restaurar arma com marca e série já usadas por outra ativa vira aviso', function () {
        $this->arma->delete();
        Firearm::factory()->create(['brand' => 'GLOCK', 'serial_number' => 'ABC12345']);
        $this->actingAs($this->admin);

        Livewire::test(ViewFirearm::class, ['record' => $this->arma->id])
            ->callAction('restore')->assertNotified('Não foi possível concluir');

        expect($this->arma->fresh()->trashed())->toBeTrue();
    });
});

describe('correções da revisão da Fase 3', function () {
    it('marca só com espaços é recusada, sem 500 (achado 14)', function () {
        $this->actingAs($this->operator);

        Livewire::test(EditFirearm::class, ['record' => $this->arma->id])
            ->fillForm(['brand' => '   '])
            ->call('save')->assertHasFormErrors(['brand' => 'required']);

        expect($this->arma->fresh()->brand)->toBe('GLOCK');
    });

    it('% e _ na busca valem literais (achado 16)', function (string $busca) {
        $this->actingAs($this->operator); // o viewer só busca pelo valor inteiro (D20): o LIKE se testa com o operator

        Livewire::test(ListFirearms::class)->searchTable($busca)->assertCanNotSeeTableRecords([$this->arma, $this->outra]);
    })->with(['%', 'ABC_2345', 'G_7', 'Fulano_Atirador']);

    it('o detalhe mostra o dono arquivado (achado 11)', function () {
        $this->dono->delete();
        $this->actingAs($this->operator);

        $this->get(FirearmResource::getUrl('view', ['record' => $this->arma]))->assertOk()->assertSee('Fulano Atirador');
    });

    it('CHECK do banco ao arquivar (corrida) vira aviso, não 500 (achado 15)', function () {
        cadastrosAbrirOs($this->dono, $this->operator, 'ABC12345', 'GLOCK');
        // Simula a corrida: sem o hook que confere a OS aberta, quem barra é o chk_firearms_trashed_absent.
        Firearm::flushEventListeners();
        $this->actingAs($this->admin);

        Livewire::test(ViewFirearm::class, ['record' => $this->arma->id])
            ->callAction('delete')->assertNotified('Não foi possível concluir');

        expect($this->arma->fresh()->trashed())->toBeFalse();
    });
});
