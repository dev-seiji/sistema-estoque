<?php

use App\Actions\Custody\RegisterFirearmEntryAction;
use App\Actions\Custody\RegisterFirearmExitAction;
use App\DTOs\RegisterFirearmEntryData;
use App\DTOs\RegisterFirearmExitData;
use App\Enums\FirearmType;
use App\Enums\MovementDirection;
use App\Enums\RegistrySystem;
use App\Enums\ServiceOrderStatus;
use App\Enums\TransitDocType;
use App\Exceptions\FirearmAlreadyPresentException;
use App\Exceptions\FirearmNotPresentException;
use App\Exceptions\WithdrawerNotOwnerException;
use App\Models\Firearm;
use App\Models\FirearmMovement;
use App\Models\Owner;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Rules\CpfCnpj;
use App\Support\Documents;
use Carbon\CarbonImmutable;
use Database\Factories\OwnerFactory;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->operador = User::factory()->create()->assignRole('operator');
});

function entradaEE(Owner $dono, User $ator, array $campos = []): ServiceOrder
{
    return app(RegisterFirearmEntryAction::class)->execute(new RegisterFirearmEntryData(...$campos + [
        'ownerId' => $dono->id, 'type' => FirearmType::Pistola, 'brand' => 'TAURUS', 'model' => 'G2C',
        'caliber' => '9MM', 'serialNumber' => 'ABC123', 'registrySystem' => RegistrySystem::Sinarm,
        'registryNumber' => 'REG0001', 'crafNumber' => 'CRAF0001', 'crafValidUntil' => CarbonImmutable::parse('2030-01-01'),
        'transitDocType' => TransitDocType::GuiaPf, 'transitDocNumber' => 'GUIA0001', 'transitDocIssuer' => 'PF',
        'transitDocValidUntil' => CarbonImmutable::parse('2027-01-01'), 'transitDocArchived' => true,
        'serviceRequested' => 'Limpeza geral',
    ]), $ator);
}

// Sem CPF informado, retira o dono (ou o responsável, se CNPJ) do snapshot da OS.
function saidaEE(ServiceOrder $os, User $ator, array $campos = []): ServiceOrder
{
    return app(RegisterFirearmExitAction::class)->execute($os, new RegisterFirearmExitData(...$campos + [
        'servicePerformed' => 'Troca de mola', 'deliveredToName' => 'Quem Retira',
        'deliveredToDocument' => $os->owner_snapshot['responsible_cpf'] ?? $os->owner_snapshot['document'],
        'deliveredToIdDoc' => 'RG 12.345.678-9', 'returnTransitDocNumber' => 'RET0001',
        'returnTransitDocValidUntil' => CarbonImmutable::parse('2027-02-01'),
    ]), $ator);
}

describe('entrada e saída (F2-026)', function () {
    it('registra a entrada com hora do servidor, autoria, dados normalizados e snapshots só com os campos previstos', function () {
        $this->travelTo(CarbonImmutable::parse('2026-05-10 09:30:00'));
        $dono = Owner::factory()->create();

        $os = entradaEE($dono, $this->operador, ['brand' => ' taurus ', 'serialNumber' => ' abc 12 3 ']);

        $arma = Firearm::sole();
        $movimento = FirearmMovement::sole();
        expect($os->status)->toBe(ServiceOrderStatus::Open)
            ->and($os->code)->toMatch('/^OS-2026-\d{6}$/')
            ->and($os->created_by)->toBe($this->operador->id)
            ->and($os->received_at->equalTo(now()))->toBeTrue()
            ->and($arma->brand)->toBe('TAURUS')
            ->and($arma->serial_number)->toBe('ABC123')
            ->and($arma->open_service_order_id)->toBe($os->id)
            ->and($arma->created_by)->toBe($this->operador->id)
            ->and($arma->updated_by)->toBe($this->operador->id)
            ->and(array_keys($os->fresh()->owner_snapshot))->toEqualCanonicalizing(['document_type', 'document', 'name', 'responsible_name', 'responsible_cpf'])
            ->and($os->fresh()->firearm_snapshot)->toEqual(['type' => 'pistola', 'brand' => 'TAURUS', 'model' => 'G2C',
                'caliber' => '9MM', 'serial_number' => 'ABC123', 'registry_system' => 'sinarm', 'registry_number' => 'REG0001'])
            ->and($movimento->direction)->toBe(MovementDirection::In)
            ->and($movimento->is_reversal)->toBeFalse()
            ->and($movimento->service_order_id)->toBe($os->id)
            ->and($movimento->created_by)->toBe($this->operador->id)
            ->and($movimento->occurred_at->equalTo(now()))->toBeTrue();
    });

    it('registra a saída, fecha a OS, limpa a arma presente e grava o delivery_snapshot', function () {
        $dono = Owner::factory()->create();
        $os = entradaEE($dono, $this->operador);
        $this->travelTo(now()->addDay()->startOfSecond());

        $os = saidaEE($os, $this->operador)->fresh();

        $saida = FirearmMovement::where('direction', 'out')->sole();
        expect($os->status)->toBe(ServiceOrderStatus::Delivered)
            ->and($os->delivered_at->equalTo(now()))->toBeTrue()
            ->and($os->delivered_by)->toBe($this->operador->id)
            ->and($os->delivered_to_document)->toBe($dono->document)
            ->and($os->service_performed)->toBe('Troca de mola')
            ->and(Firearm::sole()->open_service_order_id)->toBeNull()
            ->and($saida->created_by)->toBe($this->operador->id)
            ->and($saida->occurred_at->equalTo(now()))->toBeTrue()
            ->and($saida->delivery_snapshot)->toMatchArray([
                'service_performed' => 'Troca de mola', 'delivered_to_name' => 'Quem Retira',
                'delivered_to_document' => $dono->document, 'delivered_to_id_doc' => 'RG 12.345.678-9',
                'delivered_by' => $this->operador->id, 'return_transit_doc_number' => 'RET0001',
            ])
            ->and(array_keys($saida->delivery_snapshot))->toEqualCanonicalizing(['service_performed', 'delivered_to_name',
                'delivered_to_document', 'delivered_to_id_doc', 'delivered_by', 'return_transit_doc_number', 'return_transit_doc_valid_until']);
    });
});

describe('arma já presente (F2-027)', function () {
    it('barra a segunda entrada da mesma arma sem gravar nada', function () {
        $os = entradaEE(Owner::factory()->create(), $this->operador);

        expect(fn () => entradaEE(Owner::factory()->create(), $this->operador))->toThrow(FirearmAlreadyPresentException::class)
            ->and(ServiceOrder::count())->toBe(1)
            ->and(FirearmMovement::count())->toBe(1)
            ->and(Firearm::sole()->open_service_order_id)->toBe($os->id);
    });

    it('converte o 23505 de duas entradas concorrentes em FirearmAlreadyPresentException', function () {
        $dono = Owner::factory()->create();
        $arma = Firearm::factory()->for($dono)->create(['serial_number' => 'ABC123']);

        // A entrada concorrente já gravou a OS aberta, mas esta Action ainda vê a arma ausente:
        // o INSERT da OS viola uq_service_orders_one_open_per_firearm.
        DB::table('service_orders')->insert([
            'code' => 'OS-2026-999999', 'firearm_id' => $arma->id, 'owner_id' => $dono->id,
            'owner_snapshot' => json_encode(['document_type' => 'cpf', 'document' => $dono->document, 'name' => $dono->name,
                'responsible_name' => null, 'responsible_cpf' => null]),
            'firearm_snapshot' => json_encode(['serial_number' => 'ABC123']),
            'craf_number' => 'CRAF0001', 'transit_doc_type' => 'guia_pf', 'transit_doc_number' => 'GUIA0001',
            'transit_doc_issuer' => 'PF', 'transit_doc_archived' => true, 'service_requested' => 'Concorrente',
            'status' => 'open', 'received_at' => now(), 'created_by' => $this->operador->id,
        ]);

        expect(fn () => entradaEE($dono, $this->operador))->toThrow(FirearmAlreadyPresentException::class)
            ->and(ServiceOrder::count())->toBe(1)
            ->and(FirearmMovement::count())->toBe(0)
            ->and($arma->fresh()->open_service_order_id)->toBeNull();
    });
});

describe('casos da revisão', function () {
    it('converte o 23505 do índice da arma (duas fichas novas ao mesmo tempo)', function () {
        // A outra entrada já criou a ficha, mas esta transação não a enxergou: o INSERT viola uq_firearms_brand_serial_active.
        Firearm::creating(function (Firearm $nova) {
            DB::table('firearms')->insert(['owner_id' => $nova->owner_id, 'type' => 'pistola', 'brand' => 'TAURUS', 'model' => 'G2C',
                'caliber' => '9MM', 'serial_number' => 'ABC123', 'registry_system' => 'sinarm', 'registry_number' => 'REG0001']);
        });

        expect(fn () => entradaEE(Owner::factory()->create(), $this->operador))->toThrow(FirearmAlreadyPresentException::class);
    });

    it('não chama de arma presente o 23505 de outro índice', function () {
        DB::table('document_sequences')->insert(['prefix' => 'OS', 'year' => now()->year, 'last_number' => 0]);
        entradaEE(Owner::factory()->create(), $this->operador);
        DB::table('document_sequences')->update(['last_number' => 0]);

        expect(fn () => entradaEE(Owner::factory()->create(), $this->operador, ['serialNumber' => 'OUTRA1']))
            ->toThrow(Illuminate\Database\QueryException::class);
    });

    it('recusa a entrada de arma com cadastro arquivado, sem criar outra ficha (D13)', function () {
        $dono = Owner::factory()->create();
        $arma = Firearm::factory()->for($dono)->create(['serial_number' => 'ABC123']);
        $arma->delete();

        expect(fn () => entradaEE($dono, $this->operador))->toThrow(ValidationException::class)
            ->and(Firearm::withTrashed()->count())->toBe(1)
            ->and(ServiceOrder::count())->toBe(0);
    });

    it('recusa CPF de quem retira com letras', function () {
        $os = entradaEE(Owner::factory()->create(), $this->operador);

        expect(fn () => saidaEE($os, $this->operador, ['deliveredToDocument' => 'CPF '.$os->owner_snapshot['document']]))
            ->toThrow(ValidationException::class);
    });

    it('barra arquivar arma presente mesmo com o modelo desatualizado em memória', function () {
        $dono = Owner::factory()->create();
        $arma = Firearm::factory()->for($dono)->create(['serial_number' => 'ABC123']);
        entradaEE($dono, $this->operador);

        expect(fn () => $arma->delete())->toThrow(App\Exceptions\ArchiveNotAllowedException::class);
    });
});

describe('saída barrada', function () {
    it('barra a saída de arma ausente (F2-028)', function () {
        $os = saidaEE(entradaEE(Owner::factory()->create(), $this->operador), $this->operador);

        expect(fn () => saidaEE($os->fresh(), $this->operador))->toThrow(FirearmNotPresentException::class)
            ->and(FirearmMovement::count())->toBe(2)
            ->and($os->fresh()->status)->toBe(ServiceOrderStatus::Delivered);
    });

    it('barra a retirada por CPF diferente do dono (F2-029)', function () {
        $os = entradaEE(Owner::factory()->create(), $this->operador);

        expect(fn () => saidaEE($os, $this->operador, ['deliveredToDocument' => OwnerFactory::gerarCpf()]))
            ->toThrow(WithdrawerNotOwnerException::class)
            ->and($os->fresh()->status)->toBe(ServiceOrderStatus::Open)
            ->and(FirearmMovement::count())->toBe(1)
            ->and(Firearm::sole()->open_service_order_id)->toBe($os->id);
    });

    it('com dono CNPJ, exige o CPF do responsável (F2-030)', function () {
        $dono = Owner::factory()->cnpj()->create();
        $os = entradaEE($dono, $this->operador);

        expect(fn () => saidaEE($os, $this->operador, ['deliveredToDocument' => OwnerFactory::gerarCpf()]))
            ->toThrow(WithdrawerNotOwnerException::class)
            ->and($os->fresh()->status)->toBe(ServiceOrderStatus::Open);

        $os = saidaEE($os, $this->operador, ['deliveredToName' => $dono->responsible_name])->fresh();

        expect($os->status)->toBe(ServiceOrderStatus::Delivered)
            ->and($os->delivered_to_document)->toBe($dono->responsible_cpf)
            ->and($os->owner_snapshot['responsible_cpf'])->toBe($dono->responsible_cpf);
    });
});

describe('validação (F2-031)', function () {
    it('barra série vazia ou inválida e campos obrigatórios vazios sem gravar nada', function (array $campos) {
        expect(fn () => entradaEE(Owner::factory()->create(), $this->operador, $campos))->toThrow(ValidationException::class)
            ->and(Firearm::count())->toBe(0)
            ->and(ServiceOrder::count())->toBe(0);
    })->with([
        'série vazia' => [['serialNumber' => '']],
        'série só com espaços' => [['serialNumber' => '   ']],
        'série com caractere inválido' => [['serialNumber' => 'ABC#123']],
        'serviço solicitado vazio' => [['serviceRequested' => '  ']],
        'CRAF vazio' => [['crafNumber' => '']],
    ]);

    it('barra entrada de dono inativo ou arquivado', function () {
        $inativo = Owner::factory()->create(['is_active' => false]);
        $arquivado = Owner::factory()->create();
        $arquivado->delete();

        expect(fn () => entradaEE($inativo, $this->operador))->toThrow(ValidationException::class)
            ->and(fn () => entradaEE($arquivado, $this->operador))->toThrow(ValidationException::class)
            ->and(ServiceOrder::count())->toBe(0);
    });

    it('barra a saída com CPF de dígito verificador errado', function () {
        $dono = Owner::factory()->create();
        $os = entradaEE($dono, $this->operador);
        $errado = substr($dono->document, 0, 10).((int) $dono->document[10] + 1) % 10;

        expect(fn () => saidaEE($os, $this->operador, ['deliveredToDocument' => $errado]))->toThrow(ValidationException::class)
            ->and($os->fresh()->status)->toBe(ServiceOrderStatus::Open)
            ->and(FirearmMovement::count())->toBe(1);
    });

    it('a regra CpfCnpj aceita DV certo, com ou sem máscara, e barra DV errado', function () {
        $valido = fn (string $doc) => Validator::make(['doc' => $doc], ['doc' => [new CpfCnpj]])->passes();

        expect($valido('52998224725'))->toBeTrue()
            ->and($valido('529.982.247-25'))->toBeTrue()
            ->and($valido('11222333000181'))->toBeTrue()
            ->and($valido('11.222.333/0001-81'))->toBeTrue()
            ->and($valido('52998224724'))->toBeFalse()
            ->and($valido('11222333000182'))->toBeFalse()
            // As factories geram documentos válidos.
            ->and(Documents::isValidCpf(OwnerFactory::gerarCpf()))->toBeTrue()
            ->and(Documents::isValidCnpj(OwnerFactory::gerarCnpj()))->toBeTrue();
    });
});

it('não dá alarme falso na conciliação depois de entrada, saída e nova entrada pelas Actions', function () {
    $dono = Owner::factory()->create();
    saidaEE(entradaEE($dono, $this->operador), $this->operador);
    entradaEE($dono, $this->operador);
    entradaEE($dono, $this->operador, ['serialNumber' => 'OUTRA1']);

    $this->artisan('firearms:reconcile')->assertExitCode(0);
});
