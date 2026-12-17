<?php

use App\Actions\Custody\RegisterFirearmEntryAction;
use App\Actions\Custody\RegisterFirearmExitAction;
use App\Actions\Custody\ReverseFirearmMovementAction;
use App\DTOs\RegisterFirearmEntryData;
use App\DTOs\RegisterFirearmExitData;
use App\Enums\FirearmType;
use App\Enums\MovementDirection;
use App\Enums\RegistrySystem;
use App\Enums\ServiceOrderStatus;
use App\Enums\TransitDocType;
use App\Exceptions\ReversalNotAllowedException;
use App\Models\Firearm;
use App\Models\FirearmMovement;
use App\Models\Owner;
use App\Models\ServiceOrder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

const MOTIVO_REV = 'Lançamento feito por engano';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->operador = User::factory()->create()->assignRole('operator');
    $this->dono = Owner::factory()->create();
    $this->os = app(RegisterFirearmEntryAction::class)->execute(new RegisterFirearmEntryData(
        ownerId: $this->dono->id, type: FirearmType::Pistola, brand: 'TAURUS', model: 'G2C', caliber: '9MM',
        serialNumber: 'ABC123', registrySystem: RegistrySystem::Sinarm, registryNumber: 'REG0001',
        crafNumber: 'CRAF0001', crafValidUntil: null, transitDocType: TransitDocType::GuiaPf,
        transitDocNumber: 'GUIA0001', transitDocIssuer: 'PF', transitDocValidUntil: null,
        transitDocArchived: true, serviceRequested: 'Limpeza geral',
    ), $this->operador);
});

function saidaRev(ServiceOrder $os, User $ator): FirearmMovement
{
    app(RegisterFirearmExitAction::class)->execute($os, new RegisterFirearmExitData(
        servicePerformed: 'Troca de mola', deliveredToName: 'Quem Retira',
        deliveredToDocument: $os->owner_snapshot['document'], deliveredToIdDoc: 'RG 12.345.678-9',
        returnTransitDocNumber: 'RET0001', returnTransitDocValidUntil: CarbonImmutable::parse('2027-02-01'),
    ), $ator);

    return FirearmMovement::where('direction', 'out')->where('is_reversal', false)->sole();
}

function estornarRev(FirearmMovement $movimento, User $ator, string $motivo = MOTIVO_REV): FirearmMovement
{
    return app(ReverseFirearmMovementAction::class)->execute($movimento, $motivo, $ator);
}

function entradaRev(): FirearmMovement
{
    return FirearmMovement::where('direction', 'in')->where('is_reversal', false)->sole();
}

describe('estorno (F2-033)', function () {
    it('estornar a entrada devolve a ficha ao dono da passagem anterior (revisão final do QA)', function () {
        saidaRev($this->os, $this->operador);
        $outro = Owner::factory()->create();
        $dados = $this->os->firearm_snapshot;
        app(RegisterFirearmEntryAction::class)->execute(new RegisterFirearmEntryData(
            ownerId: $outro->id, type: FirearmType::Pistola, brand: $dados['brand'], model: 'G2C', caliber: '9MM',
            serialNumber: $dados['serial_number'], registrySystem: RegistrySystem::Sinarm, registryNumber: 'REG0001',
            crafNumber: 'CRAF0002', crafValidUntil: null, transitDocType: TransitDocType::GuiaPf,
            transitDocNumber: 'GUIA0002', transitDocIssuer: 'PF', transitDocValidUntil: null,
            transitDocArchived: true, serviceRequested: 'Revisão',
        ), $this->operador);
        expect(Firearm::sole()->owner_id)->toBe($outro->id);

        estornarRev(FirearmMovement::where('direction', 'in')->where('is_reversal', false)->latest('id')->first(), $this->admin);

        expect(Firearm::sole()->owner_id)->toBe($this->dono->id);
    });

    it('estornar a primeira entrada mantém o dono da ficha', function () {
        estornarRev(entradaRev(), $this->admin);

        expect(Firearm::sole()->owner_id)->toBe($this->dono->id);
    });

    it('estorna a entrada: grava out de estorno, OS estornada e arma ausente', function () {
        $estorno = estornarRev(entradaRev(), $this->admin);

        expect($estorno->is_reversal)->toBeTrue()
            ->and($estorno->direction)->toBe(MovementDirection::Out)
            ->and($estorno->reverses_movement_id)->toBe(entradaRev()->id)
            ->and($estorno->reversal_reason)->toBe(MOTIVO_REV)
            ->and($estorno->created_by)->toBe($this->admin->id)
            ->and($estorno->delivery_snapshot)->toBeNull()
            ->and($this->os->fresh()->status)->toBe(ServiceOrderStatus::Reversed)
            ->and(Firearm::sole()->open_service_order_id)->toBeNull();
    });

    it('estorna a saída: reabre a OS, limpa a entrega e preserva o delivery_snapshot', function () {
        $saida = saidaRev($this->os, $this->operador);
        $snapshot = $saida->delivery_snapshot;

        $estorno = estornarRev($saida, $this->admin);

        $os = $this->os->fresh();
        expect($estorno->is_reversal)->toBeTrue()
            ->and($estorno->direction)->toBe(MovementDirection::In)
            ->and($estorno->reverses_movement_id)->toBe($saida->id)
            ->and($os->status)->toBe(ServiceOrderStatus::Open)
            ->and($os->only(['delivered_at', 'delivered_to_name', 'delivered_to_document', 'delivered_to_id_doc', 'delivered_by',
                'service_performed', 'return_transit_doc_number', 'return_transit_doc_valid_until']))->each->toBeNull()
            ->and(Firearm::sole()->open_service_order_id)->toBe($os->id)
            ->and($saida->fresh()->delivery_snapshot)->toBe($snapshot)
            ->and($snapshot['delivered_to_document'])->toBe($this->dono->document);
    });
});

describe('estorno barrado', function () {
    it('barra estorno por quem não é admin (operator)', function () {
        expect(fn () => estornarRev(entradaRev(), $this->operador))->toThrow(ReversalNotAllowedException::class)
            ->and(FirearmMovement::where('is_reversal', true)->exists())->toBeFalse()
            ->and($this->os->fresh()->status)->toBe(ServiceOrderStatus::Open);
    });

    it('barra estorno de movimento que não é o último da arma (F2-034)', function () {
        saidaRev($this->os, $this->operador);

        expect(fn () => estornarRev(entradaRev(), $this->admin))->toThrow(ReversalNotAllowedException::class)
            ->and(FirearmMovement::where('is_reversal', true)->exists())->toBeFalse()
            ->and($this->os->fresh()->status)->toBe(ServiceOrderStatus::Delivered);
    });

    it('barra motivo com menos de 10 caracteres depois do trim (F2-034)', function () {
        expect(fn () => estornarRev(entradaRev(), $this->admin, '   123456789   '))->toThrow(ReversalNotAllowedException::class)
            ->and(FirearmMovement::where('is_reversal', true)->exists())->toBeFalse()
            ->and($this->os->fresh()->status)->toBe(ServiceOrderStatus::Open);
    });

    it('barra estorno duplicado e estorno de estorno (F2-035)', function () {
        $estorno = estornarRev(entradaRev(), $this->admin);

        expect(fn () => estornarRev(entradaRev(), $this->admin))->toThrow(ReversalNotAllowedException::class, 'já foi estornado')
            ->and(fn () => estornarRev($estorno, $this->admin))->toThrow(ReversalNotAllowedException::class, 'estornar um estorno')
            ->and(FirearmMovement::count())->toBe(2)
            ->and($this->os->fresh()->status)->toBe(ServiceOrderStatus::Reversed);
    });

    it('barra estorno de saída com a arma arquivada (F2-036)', function () {
        $saida = saidaRev($this->os, $this->operador);
        Firearm::sole()->delete();

        expect(fn () => estornarRev($saida, $this->admin))->toThrow(ReversalNotAllowedException::class)
            ->and($this->os->fresh()->status)->toBe(ServiceOrderStatus::Delivered)
            ->and(FirearmMovement::count())->toBe(2);
    });

    it('barra estorno de saída com o dono arquivado (F2-036)', function () {
        $saida = saidaRev($this->os, $this->operador);
        $this->dono->delete();

        expect(fn () => estornarRev($saida, $this->admin))->toThrow(ReversalNotAllowedException::class)
            ->and($this->os->fresh()->status)->toBe(ServiceOrderStatus::Delivered)
            ->and(FirearmMovement::count())->toBe(2);
    });
});

describe('DPA-BASE no estorno (F2-038)', function () {
    it('estorno de entrada não lançada não liga a correção', function () {
        estornarRev(entradaRev(), $this->admin);

        expect($this->os->fresh()->dpa_base_fix_pending)->toBeFalse();
    });

    it('estorno de entrada já lançada liga a correção', function () {
        $this->os->update(['dpa_base_entry_at' => now(), 'dpa_base_entry_by' => $this->operador->id, 'dpa_base_entry_protocol' => 'PROT-ENT-1']);

        estornarRev(entradaRev(), $this->admin);

        expect($this->os->fresh()->dpa_base_fix_pending)->toBeTrue();
    });

    it('estorno de saída não lançada não liga a correção, mesmo com a entrada lançada', function () {
        $this->os->update(['dpa_base_entry_at' => now(), 'dpa_base_entry_by' => $this->operador->id, 'dpa_base_entry_protocol' => 'PROT-ENT-1']);
        $saida = saidaRev($this->os->fresh(), $this->operador);

        estornarRev($saida, $this->admin);

        $os = $this->os->fresh();
        expect($os->dpa_base_fix_pending)->toBeFalse()
            ->and($os->dpa_base_entry_protocol)->toBe('PROT-ENT-1');
    });

    it('estorno de saída lançada guarda data e protocolo em dpa_base_fix_notes antes de limpar dpa_base_exit_*', function () {
        $saida = saidaRev($this->os, $this->operador);
        $this->os->fresh()->update(['dpa_base_exit_at' => CarbonImmutable::parse('2026-03-15 12:00:00'),
            'dpa_base_exit_by' => $this->operador->id, 'dpa_base_exit_protocol' => 'PROT-SAI-9']);

        estornarRev($saida, $this->admin);

        $os = $this->os->fresh();
        expect($os->dpa_base_fix_pending)->toBeTrue()
            ->and($os->dpa_base_fix_notes)->toContain('PROT-SAI-9')
            ->and($os->dpa_base_fix_notes)->toMatch('#15/03/2026|2026-03-15#')
            ->and($os->only(['dpa_base_exit_at', 'dpa_base_exit_by', 'dpa_base_exit_protocol']))->each->toBeNull();
    });
});
