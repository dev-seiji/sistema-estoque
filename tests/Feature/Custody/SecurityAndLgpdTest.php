<?php

use App\Actions\Custody\RegisterFirearmEntryAction;
use App\Actions\Custody\RegisterFirearmExitAction;
use App\Actions\Custody\ReverseFirearmMovementAction;
use App\DTOs\RegisterFirearmEntryData;
use App\DTOs\RegisterFirearmExitData;
use App\Enums\FirearmType;
use App\Enums\RegistrySystem;
use App\Enums\TransitDocType;
use App\Exceptions\ArchiveNotAllowedException;
use App\Exceptions\ImmutableRecordException;
use App\Models\Firearm;
use App\Models\FirearmMovement;
use App\Models\Owner;
use App\Models\ServiceOrder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->operador = User::factory()->create()->assignRole('operator');
    $this->dono = Owner::factory()->create([
        'phone' => '11988887777', 'email' => 'dono-lgpd@example.test', 'address_street' => 'Rua Sigilosa LGPD',
        'address_number' => '4321', 'address_complement' => 'Apto Oculto', 'address_district' => 'Bairro Oculto',
        'address_city' => 'Cidade Oculta', 'address_state' => 'ZZ', 'zip_code' => '09876543', 'notes' => 'nota-lgpd-sigilosa',
    ]);
    $this->os = app(RegisterFirearmEntryAction::class)->execute(new RegisterFirearmEntryData(
        ownerId: $this->dono->id, type: FirearmType::Pistola, brand: 'TAURUS', model: 'G2C', caliber: '9MM',
        serialNumber: 'SERIELGPD77', registrySystem: RegistrySystem::Sinarm, registryNumber: 'REGLGPD55',
        crafNumber: 'CRAFLGPD11', crafValidUntil: CarbonImmutable::parse('2030-01-01'), transitDocType: TransitDocType::Porte,
        transitDocNumber: 'GUIALGPD22', transitDocIssuer: 'PF', transitDocValidUntil: CarbonImmutable::parse('2027-01-01'),
        transitDocArchived: true, serviceRequested: 'pedido-lgpd-sigiloso',
    ), $this->operador);
});

function saidaSeg(ServiceOrder $os, User $ator): ServiceOrder
{
    return app(RegisterFirearmExitAction::class)->execute($os, new RegisterFirearmExitData(
        servicePerformed: 'servico-lgpd-sigiloso', deliveredToName: 'Quem Retira',
        deliveredToDocument: $os->owner_snapshot['document'], deliveredToIdDoc: 'RGLGPD44',
        returnTransitDocNumber: 'RETLGPD33', returnTransitDocValidUntil: CarbonImmutable::parse('2027-02-01'),
    ), $ator);
}

describe('livro imutável (F2-032)', function () {
    it('barra update e delete pelo Eloquent e por SQL direto', function () {
        $movimento = FirearmMovement::sole();

        expect(fn () => $movimento->update(['direction' => 'out']))->toThrow(ImmutableRecordException::class)
            ->and(fn () => $movimento->delete())->toThrow(ImmutableRecordException::class);

        // Savepoint: o erro do trigger não aborta a transação do RefreshDatabase.
        foreach ([fn () => DB::table('firearm_movements')->update(['direction' => 'out']),
            fn () => DB::table('firearm_movements')->delete()] as $sql) {
            try {
                DB::transaction($sql);
                $this->fail('o trigger deixou alterar o livro');
            } catch (QueryException $e) {
                expect($e->getCode())->toBe('P0001')->and($e->getMessage())->toContain('imutável');
            }
        }

        expect(FirearmMovement::sole()->direction->value)->toBe('in');
    });
});

describe('arquivamento (F2-037)', function () {
    it('barra soft delete de arma presente e de dono com OS aberta', function () {
        expect(fn () => Firearm::sole()->delete())->toThrow(ArchiveNotAllowedException::class)
            ->and(fn () => $this->dono->delete())->toThrow(ArchiveNotAllowedException::class)
            ->and(Firearm::onlyTrashed()->exists())->toBeFalse()
            ->and(Owner::onlyTrashed()->exists())->toBeFalse();
    });

    it('libera o soft delete depois da saída', function () {
        saidaSeg($this->os, $this->operador);

        Firearm::sole()->delete();
        $this->dono->delete();

        expect(Firearm::onlyTrashed()->count())->toBe(1)
            ->and(Owner::onlyTrashed()->count())->toBe(1);
    });
});

describe('activity_log sem dados protegidos (F2-040)', function () {
    it('depois de entrada, saída, estorno e troca de senha, não guarda nome nem valor protegido', function () {
        saidaSeg($this->os, $this->operador);
        app(ReverseFirearmMovementAction::class)->execute(
            FirearmMovement::where('direction', 'out')->sole(), 'Saída marcada por engano', $this->admin);
        // forceFill: remember_token não é fillable.
        $this->operador->forceFill(['password' => 'senha-nova-lgpd-123', 'remember_token' => 'tokenlgpd999'])->save();

        $texto = fn ($consulta) => $consulta
            ->selectRaw("coalesce(properties::text, '') || ' ' || coalesce(attribute_changes::text, '') as t")
            ->pluck('t')->implode("\n");
        $log = $texto(DB::table('activity_log'));
        // users.email e users.name não são da lista única; os nomes de campo dos cadastros vêm só dos logs de custódia.
        $logCustodia = $texto(DB::table('activity_log')->where('subject_type', '<>', User::class));

        $valores = [$this->dono->document, '11988887777', 'dono-lgpd@example.test', 'Rua Sigilosa LGPD', 'Apto Oculto',
            'Bairro Oculto', 'Cidade Oculta', '09876543', 'nota-lgpd-sigilosa', 'SERIELGPD77', 'REGLGPD55', 'CRAFLGPD11',
            'GUIALGPD22', 'RETLGPD33', 'RGLGPD44', 'pedido-lgpd-sigiloso', 'servico-lgpd-sigiloso',
            'senha-nova-lgpd-123', $this->operador->fresh()->password, 'tokenlgpd999'];
        foreach ($valores as $valor) {
            expect($log)->not->toContain($valor);
        }

        // Nome como chave JSON ("campo":): o texto livre só aparece como valor em free_text_changed.
        $campos = ['document', 'responsible_cpf', 'delivered_to_document', 'delivered_to_id_doc', 'serial_number',
            'registry_number', 'craf_number', 'transit_doc_number', 'return_transit_doc_number', 'owner_snapshot',
            'firearm_snapshot', 'delivery_snapshot', 'phone', 'email', 'address_street', 'address_number',
            'address_complement', 'address_district', 'address_city', 'address_state', 'zip_code', 'notes',
            'service_requested', 'service_performed', 'reference_notes', 'dpa_base_fix_notes'];
        foreach ($campos as $campo) {
            expect($logCustodia)->not->toContain("\"{$campo}\":");
        }
        expect($log)->not->toContain('"password":')->not->toContain('"remember_token":');

        foreach (['custody.entry', 'custody.exit', 'custody.reversal'] as $evento) {
            $properties = json_decode(DB::table('activity_log')->where('event', $evento)->sole()->properties, true);

            expect(array_diff(array_keys($properties), ['service_order_id', 'code', 'movement_id']))->toBeEmpty()
                ->and($properties['service_order_id'])->toBe($this->os->id)
                ->and($properties['code'])->toBe($this->os->code);
        }
    });
});
