<?php

// Revisão do QA (agy parte A e segunda revisão, docs/qa/agy-a.md e docs/qa/segunda-revisao.md): custódia e banco.

use App\Actions\Custody\ReverseFirearmMovementAction;
use App\Filament\Resources\Firearms\Pages\EditFirearm;
use App\Models\Firearm;
use App\Models\FirearmMovement;
use App\Models\Owner;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Contracts\Database\ConcurrencyErrorDetector;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

require_once __DIR__.'/../../Fase3/OrdensDeServico/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = osUsuario('admin');
});

/** SQL das consultas em owners feitas durante $acao. */
function revOwnerSql(Closure $acao): array
{
    DB::enableQueryLog();
    DB::flushQueryLog();
    $acao();
    $sql = collect(DB::getQueryLog())->pluck('query')->filter(fn ($q) => str_contains($q, 'from "owners"'))->values()->all();
    DB::disableQueryLog();

    return $sql;
}

it('a2: a entrada relê o dono com FOR SHARE, nunca FOR UPDATE (sem deadlock com o FOR KEY SHARE da FK)', function () {
    $sql = revOwnerSql(fn () => osEntrada(Owner::factory()->create(), $this->admin));

    expect(collect($sql)->contains(fn ($q) => str_ends_with($q, 'for share')))->toBeTrue()
        ->and(collect($sql)->contains(fn ($q) => str_contains($q, 'for update')))->toBeFalse();
});

it('a3: o estorno de saída lê o dono com FOR SHARE (serializa com o arquivamento)', function () {
    $os = osSaida(osEntrada(Owner::factory()->create(), $this->admin), $this->admin);
    $saida = FirearmMovement::where('service_order_id', $os->id)->where('direction', 'out')->sole();

    $sql = revOwnerSql(fn () => app(ReverseFirearmMovementAction::class)->execute($saida, 'Entrega registrada por engano', $this->admin));

    expect(collect($sql)->contains(fn ($q) => str_ends_with($q, 'for share')))->toBeTrue();
});

it('a4: a edição não cria segunda ficha de uma arma arquivada (D13)', function () {
    $dono = Owner::factory()->create();
    Firearm::factory()->for($dono)->create(['brand' => 'GLOCK', 'serial_number' => 'X1'])->delete();
    $outra = Firearm::factory()->for($dono)->create(['brand' => 'GLOCK', 'serial_number' => 'X2']);
    $this->actingAs($this->admin);

    Livewire::test(EditFirearm::class, ['record' => $outra->id])
        ->fillForm(['serial_number' => 'x1'])->call('save')
        ->assertHasErrors(['data.serial_number']);

    expect($outra->fresh()->serial_number)->toBe('X2');
});

it('a4: a ficha que já tem par arquivado continua editável quando marca e série não mudam', function () {
    $dono = Owner::factory()->create();
    Firearm::factory()->for($dono)->create(['brand' => 'GLOCK', 'serial_number' => 'X1'])->delete();
    // Par criado antes da correção, direto no banco (o índice único só olha as ativas).
    $ativa = Firearm::factory()->for($dono)->create(['brand' => 'GLOCK', 'serial_number' => 'X1']);
    $this->actingAs($this->admin);

    Livewire::test(EditFirearm::class, ['record' => $ativa->id])
        ->fillForm(['model' => 'G19 GEN5'])->call('save')
        ->assertHasNoErrors();

    expect($ativa->fresh()->model)->toBe('G19 GEN5');
});

it('a4: a edição trava as fichas da mesma marca e série (FOR UPDATE), para esperar um arquivamento em curso', function () {
    $outra = Firearm::factory()->create(['brand' => 'GLOCK', 'serial_number' => 'X2']);
    $this->actingAs($this->admin);
    DB::enableQueryLog();

    Livewire::test(EditFirearm::class, ['record' => $outra->id])->fillForm(['serial_number' => 'x3'])->call('save')->assertHasNoErrors();

    $sql = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();
    expect($sql->contains(fn ($q) => str_contains($q, 'from "firearms"') && str_ends_with($q, 'for update')))->toBeTrue();
});

it('a5: o CHECK do banco recusa série só com pontuação', function (string $serie) {
    $arma = Firearm::factory()->create();

    try {
        DB::transaction(fn () => DB::table('firearms')->where('id', $arma->id)->update(['serial_number' => $serie]));
        $codigo = null;
    } catch (QueryException $e) {
        $codigo = $e->getCode();
    }

    expect($codigo)->toBe('23514')->and($arma->fresh()->serial_number)->not->toBe($serie);
})->with(['-', '.', '/', '---']);

it('a8: a mensagem da série diz que precisa de ao menos uma letra ou número', function () {
    try {
        osEntrada(Owner::factory()->create(), $this->admin, ['serialNumber' => '-']);
        $msg = null;
    } catch (ValidationException $e) {
        $msg = $e->errors()['serial_number'][0] ?? null;
    }

    expect($msg)->toContain('ao menos uma letra ou número');
});

it('série que cresce ao normalizar ("ß" vira "SS") é recusada na validação, não no banco', function () {
    expect(fn () => osEntrada(Owner::factory()->create(), $this->admin, ['serialNumber' => str_repeat('ß', 21)]))
        ->toThrow(fn (ValidationException $e) => expect($e->errors())->toHaveKey('serial_number'));

    expect(Firearm::withTrashed()->count())->toBe(0);
});

it('a10: o schema tem os 3 triggers do livro, inclusive o de TRUNCATE', function () {
    $triggers = collect(DB::select("SELECT tgname FROM pg_trigger WHERE tgrelid = 'firearm_movements'::regclass AND NOT tgisinternal"))->pluck('tgname');

    expect($triggers)->toContain('trg_firearm_movements_immutable', 'trg_firearm_movements_reversal_target', 'trg_firearm_movements_no_truncate');
});

it('novo 1: deadlock do PostgreSQL em português também repete a transação (SQLSTATE 40P01)', function () {
    $pdo = new class('SQLSTATE[40P01]: ERRO: impasse detectado') extends PDOException
    {
        protected $code = '40P01';
    };
    $erro = new QueryException('pgsql', 'select 1', [], $pdo);

    expect(app(ConcurrencyErrorDetector::class)->causedByConcurrencyError($erro))->toBeTrue();
});
