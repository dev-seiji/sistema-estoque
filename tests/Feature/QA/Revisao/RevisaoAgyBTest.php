<?php

// Revisão do agy sobre o QA, parte B (docs/qa/agy-b.md): um teste por achado corrigido.

use App\Enums\FirearmType;
use App\Filament\Pages\Reports;
use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Filament\Resources\Firearms\Pages\ListFirearms;
use App\Filament\Resources\Owners\Pages\ListOwners;
use App\Filament\Resources\ServiceOrders\Pages\ListServiceOrders;
use App\Models\Owner;
use App\Rules\CpfCnpj;
use App\Support\Mask;
use Database\Factories\OwnerFactory;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../../Fase3/OrdensDeServico/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = osUsuario('admin');
    app()->setLocale('pt_BR');
});

it('b1: o termo buscado nas tabelas não entra pela URL (?search=)', function (string $pagina) {
    $this->actingAs($this->admin);

    Livewire::withQueryParams(['search' => '12345678909'])->test($pagina)->assertSet('tableSearch', '');
})->with([ListOwners::class, ListFirearms::class, ListServiceOrders::class]);

it('b2: a auditoria acha o registro pelo rótulo em português mostrado na tela', function () {
    $this->actingAs($this->admin);
    Owner::factory()->create();
    $criado = Activity::where('event', 'created')->where('subject_type', Owner::class)->sole();

    Livewire::test(ListActivityLogs::class)->searchTable('Criado')->assertCanSeeTableRecords([$criado])
        ->searchTable('created')->assertCanSeeTableRecords([$criado]);
});

it('b8: a auditoria mostra em português os eventos de DPA-BASE, contato e papel', function () {
    $this->actingAs($this->admin);
    foreach (['custody.dpa_base_marked', 'custody.dpa_base_fixed', 'owner.contact_erased', 'user.role_changed'] as $evento) {
        activity()->event($evento)->log('registro de teste');
    }

    Livewire::test(ListActivityLogs::class)
        ->assertSee(['Lançado no DPA-BASE', 'Corrigido no DPA-BASE', 'Contato apagado', 'Papel alterado'])
        ->assertDontSee('custody.dpa_base_marked');
});

it('b3: enum, prohibited e os campos do relatório têm mensagem em português', function () {
    $enum = Validator::make(['tipo' => 'canhao'], ['tipo' => [Rule::enum(FirearmType::class)]])->errors()->first();
    $proibido = Validator::make(['x' => 'a'], ['x' => 'prohibited'])->errors()->first();
    $data = Validator::make(['de' => 'ontem'], ['de' => 'date_format:Y-m-d'])->errors()->first();

    expect($enum)->toBe('O tipo selecionado é inválido.')
        ->and($proibido)->toBe('O campo x não é permitido.')
        ->and($data)->toContain('data inicial');
});

it('b5: o viewer vê o documento mascarado nas opções de proprietário da página Relatórios', function () {
    $cpf = OwnerFactory::gerarCpf();
    Owner::factory()->create(['name' => 'Fulano', 'document' => $cpf]);
    $this->actingAs(osUsuario('viewer'));

    $campo = collect(Livewire::test(Reports::class)->instance()->form->getFlatComponents())
        ->first(fn ($c) => method_exists($c, 'getName') && $c->getName() === 'owner');
    $rotulo = collect($campo->getOptions())->first();

    expect($rotulo)->toContain(Mask::document($cpf))->not->toContain($cpf)->not->toContain(substr($cpf, 0, 3).'.');
});

it('b6: erro de relatório volta sempre à página Relatórios, mesmo sem página anterior', function () {
    $this->actingAs($this->admin)
        ->get(route('reports.export', ['report' => 'livro', 'format' => 'csv', 'de' => '2026-12-09']))
        ->assertRedirect(Reports::getUrl())
        ->assertSessionHasErrors('ate');
});

it('b9: o livro recusa período fora de 2000 a 2100, sem gravar book.printed', function (string $de, string $ate, string $campo) {
    $this->actingAs($this->admin)
        ->get(route('reports.export', ['report' => 'livro', 'format' => 'csv', 'de' => $de, 'ate' => $ate]))
        ->assertRedirect(Reports::getUrl())
        ->assertSessionHasErrors($campo);

    expect(DB::table('activity_log')->where('event', 'book.printed')->exists())->toBeFalse();
})->with([
    'antes de 2000' => ['1999-12-31', '2000-01-05', 'de'],
    'ano 9999' => ['2026-01-01', '9999-12-31', 'ate'],
    'PDF de um dia em 9999' => ['9999-12-31', '9999-12-31', 'de'],
]);

it('b14: a mensagem do CpfCnpj não fala em CNPJ num campo que é só de CPF', function () {
    $msg = Validator::make(['cpf' => '111'], ['cpf' => [new CpfCnpj]], [], ['cpf' => 'CPF do responsável'])->errors()->first();

    expect($msg)->toBe('O campo CPF do responsável não é válido.');
});
