<?php

// QA agente A (custódia): cada teste falha hoje e prova um bug; o nome descreve o comportamento correto.
// Relatório: qa-A-custodia.md (achados A1 a A4).

use App\Actions\Custody\RegisterFirearmEntryAction;
use App\DTOs\RegisterFirearmEntryData;
use App\Enums\FirearmType;
use App\Enums\RegistrySystem;
use App\Enums\TransitDocType;
use App\Models\Firearm;
use App\Models\FirearmMovement;
use App\Models\Owner;
use App\Models\ServiceOrder;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->operador = User::factory()->create()->assignRole('operator');
});

function qaAEntrada(Owner $dono, User $ator, array $campos = []): ServiceOrder
{
    return app(RegisterFirearmEntryAction::class)->execute(new RegisterFirearmEntryData(...$campos + [
        'ownerId' => $dono->id, 'type' => FirearmType::Pistola, 'brand' => 'TAURUS', 'model' => 'G2C',
        'caliber' => '9MM', 'serialNumber' => 'ABC123', 'registrySystem' => RegistrySystem::Sinarm,
        'registryNumber' => 'REG0001', 'crafNumber' => 'CRAF0001', 'crafValidUntil' => null,
        'transitDocType' => TransitDocType::GuiaPf, 'transitDocNumber' => 'GUIA0001', 'transitDocIssuer' => 'PF',
        'transitDocValidUntil' => null, 'transitDocArchived' => true, 'serviceRequested' => 'Limpeza geral',
    ]), $ator);
}

// A1: DECISOES.md #8 e decisoes-arquitetura.md 3.2 (série ausente não pode ser cadastrada).
it('recusa número de série sem nenhuma letra ou número, que equivale a série ausente', function (string $serie) {
    expect(fn () => qaAEntrada(Owner::factory()->create(), $this->operador, ['serialNumber' => $serie]))
        ->toThrow(ValidationException::class)
        ->and(Firearm::count())->toBe(0)
        ->and(ServiceOrder::count())->toBe(0);
})->with(['hífen' => '-', 'ponto' => '.', 'barra' => '/', 'hífens' => '---', 'mistura' => './-']);

// A2: decisoes-arquitetura.md 3.2 passo 3 e D13 — com uma ficha ativa da mesma marca e série, a entrada usa a ativa.
it('usa a ficha ativa quando também existe uma ficha arquivada com a mesma marca e série', function () {
    $dono = Owner::factory()->create();
    $arquivada = Firearm::factory()->for($dono)->create(['serial_number' => 'X1']);
    $arquivada->delete();
    // Caminho real: a ficha B (série digitada errada) é corrigida para X1 na tela de edição da arma,
    // que só barra colisão com ficha ativa.
    $ativa = Firearm::factory()->for($dono)->create(['serial_number' => 'X1']);

    $os = qaAEntrada($dono, $this->operador, ['serialNumber' => 'X1']);

    expect($os->firearm_id)->toBe($ativa->id)
        ->and($ativa->fresh()->open_service_order_id)->toBe($os->id);
});

// A3: decisoes-arquitetura.md 3.4 e docs/modelo-de-dados.md (o livro é imutável, "barra até SQL direto").
it('barra TRUNCATE no livro de movimentos, inclusive em cascata', function (string $sql) {
    qaAEntrada(Owner::factory()->create(), $this->operador);

    try {
        // Savepoint: o erro do PostgreSQL não aborta a transação do RefreshDatabase.
        DB::transaction(fn () => DB::statement($sql));
        $erro = null;
    } catch (QueryException $e) {
        $erro = $e;
    }

    expect($erro?->getCode())->toBe('P0001')
        ->and($erro->getMessage())->toContain('imutável')
        ->and(FirearmMovement::count())->toBe(1);
})->with(['TRUNCATE firearm_movements', 'TRUNCATE owners CASCADE']);

// A4: docs/modelo-de-dados.md (owners: soft delete bloqueado com OS open) e decisoes-arquitetura.md 3.2 passo 1.
it('não abre OS para dono arquivado entre a validação e a transação da entrada', function () {
    $dono = Owner::factory()->create();
    // Simula o admin arquivando o dono (ainda sem OS aberta) logo depois de a Action validar o dono.
    $arquivou = false;
    Owner::retrieved(function (Owner $o) use (&$arquivou) {
        if (! $arquivou) {
            $arquivou = true;
            DB::table('owners')->where('id', $o->id)->update(['deleted_at' => now()]);
        }
    });

    expect(fn () => qaAEntrada($dono, $this->operador))->toThrow(fn (ValidationException $e) => expect($e->errors())->toHaveKey('owner_id'));

    expect(ServiceOrder::where('owner_id', $dono->id)->where('status', 'open')->exists())->toBeFalse()
        ->and(Firearm::withTrashed()->count())->toBe(0); // a ficha criada antes da checagem do dono também volta
});

it('não abre OS para dono desativado entre a validação e a transação da entrada', function () {
    $dono = Owner::factory()->create();
    $desativou = false;
    Owner::retrieved(function (Owner $o) use (&$desativou) {
        if (! $desativou) {
            $desativou = true;
            DB::table('owners')->where('id', $o->id)->update(['is_active' => false]);
        }
    });

    expect(fn () => qaAEntrada($dono, $this->operador))->toThrow(ValidationException::class);
    expect(ServiceOrder::where('owner_id', $dono->id)->exists())->toBeFalse();
});
