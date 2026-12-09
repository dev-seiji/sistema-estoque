<?php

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
use App\Policies\ActivityPolicy;
use App\Policies\FirearmMovementPolicy;
use App\Policies\FirearmPolicy;
use App\Policies\OwnerPolicy;
use App\Policies\ServiceOrderPolicy;
use App\Policies\UserPolicy;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->usuarios = [
        'admin' => User::factory()->create()->assignRole('admin'),
        'operator' => User::factory()->create()->assignRole('operator'),
        'viewer' => User::factory()->create()->assignRole('viewer'),
        'sem papel' => User::factory()->create(),
    ];
});

// OS em memória: as Policies de OS só leem os atributos, e assim cada estado fica explícito.
function ppOs(array $atributos): ServiceOrder
{
    return (new ServiceOrder)->forceFill($atributos + ['status' => 'open', 'dpa_base_entry_at' => null,
        'dpa_base_exit_at' => null, 'dpa_base_fix_pending' => false]);
}

/** Registros usados pela matriz; criados só quando o caso pede. */
function ppRegistro(string $chave, User $ator): mixed
{
    return match ($chave) {
        'owner' => Owner::factory()->create(),
        'owner com OS aberta' => tap(Owner::factory()->create(), fn (Owner $dono) => app(RegisterFirearmEntryAction::class)
            ->execute(new RegisterFirearmEntryData(
                ownerId: $dono->id, type: FirearmType::Pistola, brand: 'TAURUS', model: 'G2C', caliber: '9MM',
                serialNumber: 'MATRIZ1', registrySystem: RegistrySystem::Sinarm, registryNumber: 'REG0001',
                crafNumber: 'CRAF0001', crafValidUntil: null, transitDocType: TransitDocType::GuiaPf,
                transitDocNumber: 'GUIA0001', transitDocIssuer: 'PF', transitDocValidUntil: null,
                transitDocArchived: true, serviceRequested: 'Limpeza geral',
            ), $ator)),
        'owner arquivado' => tap(Owner::factory()->create(), fn ($m) => $m->delete()),
        'firearm' => Firearm::factory()->create(),
        'firearm arquivada' => tap(Firearm::factory()->create(), fn ($m) => $m->delete()),
        'outro usuário' => User::factory()->create(),
        'o próprio usuário' => $ator,
        'usuário arquivado' => tap(User::factory()->create(), fn ($m) => $m->delete()),
        'OS aberta' => ppOs([]),
        'OS aberta com entrada lançada' => ppOs(['dpa_base_entry_at' => now()]),
        'OS aberta com correção pendente' => ppOs(['dpa_base_entry_at' => now(), 'dpa_base_fix_pending' => true]),
        'OS entregue' => ppOs(['status' => 'delivered']),
        'OS entregue com saída lançada' => ppOs(['status' => 'delivered', 'dpa_base_entry_at' => now(), 'dpa_base_exit_at' => now()]),
        'OS estornada' => ppOs(['status' => 'reversed']),
        'OS estornada com correção pendente' => ppOs(['status' => 'reversed', 'dpa_base_entry_at' => now(), 'dpa_base_fix_pending' => true]),
        'movimento' => new FirearmMovement,
        'registro de auditoria' => new Activity,
    };
}

const PP_NINGUEM = ['admin' => false, 'operator' => false, 'viewer' => false];
const PP_TODOS = ['admin' => true, 'operator' => true, 'viewer' => true];
const PP_STAFF = ['admin' => true, 'operator' => true, 'viewer' => false];
const PP_ADMIN = ['admin' => true, 'operator' => false, 'viewer' => false];

/**
 * Matriz 4.1 (decisoes-arquitetura.md), por Policy: [método, registro (ou null = só a classe), quem pode].
 * O usuário sem papel não pode nada.
 */
function ppMatriz(): array
{
    $cadastro = fn (string $r, string $rArq) => [
        ['viewAny', null, PP_TODOS], ['view', $r, PP_TODOS], ['create', null, PP_STAFF],
        ['update', $r, PP_STAFF], ['update', $rArq, PP_NINGUEM],
        ['delete', $r, PP_ADMIN], ['delete', $rArq, PP_NINGUEM], ['deleteAny', null, PP_NINGUEM],
        ['restore', $rArq, PP_ADMIN], ['restore', $r, PP_NINGUEM], ['restoreAny', null, PP_NINGUEM],
        ['forceDelete', $r, PP_NINGUEM], ['forceDelete', $rArq, PP_NINGUEM], ['forceDeleteAny', null, PP_NINGUEM],
    ];
    $soLeitura = fn (string $r, array $ver) => [
        ['viewAny', null, $ver], ['view', $r, $ver], ['create', null, PP_NINGUEM], ['update', $r, PP_NINGUEM],
        ['delete', $r, PP_NINGUEM], ['deleteAny', null, PP_NINGUEM], ['restore', $r, PP_NINGUEM],
        ['restoreAny', null, PP_NINGUEM], ['forceDelete', $r, PP_NINGUEM], ['forceDeleteAny', null, PP_NINGUEM],
    ];

    return [
        Owner::class => [...$cadastro('owner', 'owner arquivado'),
            ['eraseContact', 'owner', PP_ADMIN], ['eraseContact', 'owner com OS aberta', PP_NINGUEM],
            ['eraseContact', 'owner arquivado', PP_NINGUEM]],
        Firearm::class => $cadastro('firearm', 'firearm arquivada'),
        User::class => [
            ['viewAny', null, PP_ADMIN], ['view', 'outro usuário', PP_ADMIN], ['create', null, PP_ADMIN],
            ['update', 'outro usuário', PP_ADMIN], ['update', 'usuário arquivado', PP_NINGUEM],
            ['delete', 'outro usuário', PP_ADMIN], ['delete', 'o próprio usuário', PP_NINGUEM],
            ['delete', 'usuário arquivado', PP_NINGUEM], ['deleteAny', null, PP_NINGUEM],
            ['restore', 'usuário arquivado', PP_ADMIN], ['restore', 'outro usuário', PP_NINGUEM], ['restoreAny', null, PP_NINGUEM],
            ['forceDelete', 'outro usuário', PP_NINGUEM], ['forceDelete', 'usuário arquivado', PP_NINGUEM],
            ['forceDeleteAny', null, PP_NINGUEM],
        ],
        ServiceOrder::class => [
            ['viewAny', null, PP_TODOS], ['view', 'OS aberta', PP_TODOS], ['create', null, PP_STAFF],
            ['update', 'OS aberta', PP_ADMIN], ['update', 'OS entregue', PP_ADMIN],
            ['registerExit', 'OS aberta', PP_STAFF], ['registerExit', 'OS entregue', PP_NINGUEM],
            ['registerExit', 'OS estornada', PP_NINGUEM],
            ['markDpaBaseEntry', 'OS aberta', PP_STAFF], ['markDpaBaseEntry', 'OS entregue', PP_STAFF],
            ['markDpaBaseEntry', 'OS aberta com entrada lançada', PP_NINGUEM], ['markDpaBaseEntry', 'OS estornada', PP_NINGUEM],
            ['markDpaBaseExit', 'OS entregue', PP_STAFF], ['markDpaBaseExit', 'OS entregue com saída lançada', PP_NINGUEM],
            ['markDpaBaseExit', 'OS aberta', PP_NINGUEM], ['markDpaBaseExit', 'OS estornada', PP_NINGUEM],
            ['markDpaBaseFixed', 'OS aberta com correção pendente', PP_STAFF],
            ['markDpaBaseFixed', 'OS estornada com correção pendente', PP_STAFF], ['markDpaBaseFixed', 'OS aberta', PP_NINGUEM],
            ['reverse', 'OS aberta', PP_ADMIN], ['reverse', 'OS entregue', PP_ADMIN], ['reverse', 'OS estornada', PP_NINGUEM],
            ['delete', 'OS aberta', PP_NINGUEM], ['deleteAny', null, PP_NINGUEM], ['restore', 'OS aberta', PP_NINGUEM],
            ['restoreAny', null, PP_NINGUEM], ['forceDelete', 'OS aberta', PP_NINGUEM], ['forceDeleteAny', null, PP_NINGUEM],
        ],
        FirearmMovement::class => $soLeitura('movimento', PP_TODOS),
        Activity::class => $soLeitura('registro de auditoria', PP_ADMIN),
    ];
}

dataset('matriz', function () {
    foreach (ppMatriz() as $modelo => $linhas) {
        foreach ($linhas as [$metodo, $registro, $quem]) {
            foreach ([...array_keys($quem), 'sem papel'] as $papel) {
                $nome = sprintf('%s %s::%s(%s)', $papel, class_basename($modelo), $metodo, $registro ?? '');
                yield $nome => [$modelo, $metodo, $registro, $papel, $quem[$papel] ?? false];
            }
        }
    }
});

it('segue a matriz 4.1', function (string $modelo, string $metodo, ?string $registro, string $papel, bool $esperado) {
    $ator = $this->usuarios[$papel];

    expect($ator->can($metodo, $registro ? ppRegistro($registro, $ator) : $modelo))
        ->toBe($esperado);
})->with('matriz');

it('cobre todo método público de toda Policy', function () {
    $policies = [Owner::class => OwnerPolicy::class, Firearm::class => FirearmPolicy::class, User::class => UserPolicy::class,
        ServiceOrder::class => ServiceOrderPolicy::class, FirearmMovement::class => FirearmMovementPolicy::class,
        Activity::class => ActivityPolicy::class];

    foreach (ppMatriz() as $modelo => $linhas) {
        expect(Gate::getPolicyFor($modelo))->toBeInstanceOf($policies[$modelo])
            ->and(array_values(array_unique(array_column($linhas, 0))))->toEqualCanonicalizing(get_class_methods($policies[$modelo]));
    }
});
