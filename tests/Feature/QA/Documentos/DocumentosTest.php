<?php

// QA, agente D (documentos): cada teste falha hoje e prova um bug do relatório qa-D-documentos.md.

use App\Filament\Pages\Reports;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Livewire\Livewire;

require_once __DIR__.'/../../Fase3/OrdensDeServico/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = osUsuario('admin');
});

function qaDocUrl(string $report, string $format, array $query = []): string
{
    return route('reports.export', ['report' => $report, 'format' => $format] + $query);
}

// D1: o ano 0000 passa no date_format:Y-m-d, mas o PostgreSQL não tem ano zero (SQLSTATE 22008).
it('D1: livro com ano 0000 na URL vira erro de validação, não erro 500 nem arquivo quebrado', function (string $format) {
    $this->actingAs($this->admin)->from('/admin/relatorios')
        ->get(qaDocUrl('livro', $format, ['de' => '0000-01-01', 'ate' => '0000-01-02']))
        ->assertRedirect('/admin/relatorios')
        ->assertSessionHasErrors('de');

    expect(DB::table('activity_log')->where('event', 'book.printed')->exists())->toBeFalse();
})->with(['csv', 'xlsx', 'pdf']);

// D3: o controller devolve o erro na sessão (o redirect já é coberto na Fase 4); a página Relatórios precisa mostrá-lo.
// A sessão vem montada como chega num pedido real (ViewErrorBag); o Filament 5 entrega a notificação fora do HTML inicial.
it('D3: erro de validação de um relatório aparece na página Relatórios depois do redirecionamento', function () {
    $mensagem = 'O livro em PDF aceita no máximo 31 dias. Para um período maior, baixe em CSV ou XLSX.';
    $this->actingAs($this->admin);
    session()->put('errors', (new ViewErrorBag)->put('default', new MessageBag(['ate' => [$mensagem]])));

    Livewire::test(Reports::class)->assertNotified($mensagem);
});
