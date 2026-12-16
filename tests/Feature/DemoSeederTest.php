<?php

use App\Enums\OwnerDocumentType;
use App\Enums\ServiceOrderStatus;
use App\Enums\UserRole;
use App\Models\Firearm;
use App\Models\FirearmMovement;
use App\Models\FirearmReconciliation;
use App\Models\Owner;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Support\Documents;
use App\Support\MovementCounts;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('recusa rodar em produção mesmo com --force', function () {
    $previousEnv = app()->environment();
    config(['demo.password' => Str::password(16)]);
    app()->detectEnvironment(fn () => 'production');

    try {
        expect(fn () => Artisan::call('db:seed', [
            '--class' => DemoSeeder::class,
            '--force' => true,
            '--no-interaction' => true,
        ]))->toThrow(RuntimeException::class, 'O DemoSeeder não pode rodar em produção.');
    } finally {
        app()->detectEnvironment(fn () => $previousEnv);
        config(['demo.password' => null]);
    }

    expect(User::withTrashed()->count())->toBe(0)
        ->and(Owner::withTrashed()->count())->toBe(0)
        ->and(Firearm::withTrashed()->count())->toBe(0)
        ->and(ServiceOrder::count())->toBe(0)
        ->and(FirearmMovement::count())->toBe(0)
        ->and(FirearmReconciliation::count())->toBe(0);
});

it('recusa rodar se o banco já tiver registros ativos ou arquivados', function (Closure $prepare) {
    $prepare();
    config(['demo.password' => Str::password(16)]);

    try {
        expect(fn () => Artisan::call('db:seed', [
            '--class' => DemoSeeder::class,
            '--no-interaction' => true,
        ]))->toThrow(RuntimeException::class, 'O banco já possui registros.');
    } finally {
        config(['demo.password' => null]);
    }

    expect(ServiceOrder::count())->toBe(0)
        ->and(FirearmMovement::count())->toBe(0)
        ->and(FirearmReconciliation::count())->toBe(0);
})->with([
    'usuário ativo' => [fn () => User::factory()->create()],
    'usuário arquivado (soft-deleted)' => [fn () => User::factory()->create()->delete()],
    'proprietário ativo' => [fn () => Owner::factory()->create()],
    'proprietário arquivado (soft-deleted)' => [fn () => Owner::factory()->create()->delete()],
]);

it('não é chamado pelo DatabaseSeeder', function () {
    $source = file_get_contents(database_path('seeders/DatabaseSeeder.php'));
    expect($source)->not->toContain('DemoSeeder');

    $this->seed(DatabaseSeeder::class);

    expect(User::withTrashed()->count())->toBe(0)
        ->and(Owner::withTrashed()->count())->toBe(0)
        ->and(Firearm::withTrashed()->count())->toBe(0)
        ->and(ServiceOrder::count())->toBe(0)
        ->and(FirearmMovement::count())->toBe(0)
        ->and(FirearmReconciliation::count())->toBe(0);
});

it('recusa rodar em modo não-interativo sem demo.password ou com senha menor que 12 caracteres', function (mixed $password) {
    config(['demo.password' => $password]);

    try {
        expect(fn () => Artisan::call('db:seed', [
            '--class' => DemoSeeder::class,
            '--no-interaction' => true,
        ]))->toThrow(RuntimeException::class);
    } finally {
        config(['demo.password' => null]);
    }

    expect(User::withTrashed()->count())->toBe(0)
        ->and(Owner::withTrashed()->count())->toBe(0)
        ->and(ServiceOrder::count())->toBe(0);
})->with([
    'sem senha (null)' => [null],
    'senha vazia' => [''],
    'senha curta (11 caracteres)' => ['curta123456'],
]);

it('não usa Faker, factories nem env() no código-fonte do DemoSeeder', function () {
    $source = file_get_contents(database_path('seeders/DemoSeeder.php'));

    expect($source)
        ->not->toContain('Faker')
        ->not->toContain('fake(')
        ->not->toContain('::factory(')
        ->not->toMatch('/\benv\s*\(/');
});

it('popula dados fictícios consistentes, com documentos válidos, duas janelas de 30 dias e conciliação OK', function () {
    $password = Str::password(16);
    config(['demo.password' => $password]);

    try {
        $exitCode = Artisan::call('db:seed', [
            '--class' => DemoSeeder::class,
            '--no-interaction' => true,
        ]);
    } finally {
        config(['demo.password' => null]);
    }

    expect($exitCode)->toBe(0)
        ->and(Carbon::hasTestNow())->toBeFalse()
        ->and(CarbonImmutable::hasTestNow())->toBeFalse();

    // Usuários: 3 papéis ativos + 1 pedido pendente (D22).
    $admin = User::where('email', 'admin@oficina-exemplo.test')->first();
    $operator = User::where('email', 'operador@oficina-exemplo.test')->first();
    $viewer = User::where('email', 'consulta@oficina-exemplo.test')->first();
    $pending = User::where('email', 'pendente@oficina-exemplo.test')->first();

    expect($admin)->not->toBeNull()
        ->and($admin->is_active)->toBeTrue()
        ->and($admin->hasRole(UserRole::Admin->value))->toBeTrue()
        ->and(Hash::check($password, $admin->password))->toBeTrue()
        ->and($operator)->not->toBeNull()
        ->and($operator->is_active)->toBeTrue()
        ->and($operator->hasRole(UserRole::Operator->value))->toBeTrue()
        ->and(Hash::check($password, $operator->password))->toBeTrue()
        ->and($viewer)->not->toBeNull()
        ->and($viewer->is_active)->toBeTrue()
        ->and($viewer->hasRole(UserRole::Viewer->value))->toBeTrue()
        ->and(Hash::check($password, $viewer->password))->toBeTrue()
        ->and($pending)->not->toBeNull()
        ->and($pending->is_active)->toBeFalse()
        ->and($pending->roles()->count())->toBe(0)
        ->and(Hash::check($password, $pending->password))->toBeFalse();

    // Proprietários: ao menos 4 PF e 1 PJ, todos com CPF/CNPJ matematicamente válidos.
    $owners = Owner::withTrashed()->get();
    $pfCount = 0;
    $pjCount = 0;

    foreach ($owners as $owner) {
        if ($owner->document_type === OwnerDocumentType::Cpf) {
            $pfCount++;
            expect(Documents::isValidCpf($owner->document))->toBeTrue()
                ->and($owner->responsible_cpf)->toBeNull();
        } else {
            $pjCount++;
            expect(Documents::isValidCnpj($owner->document))->toBeTrue()
                ->and($owner->responsible_cpf)->not->toBeNull()
                ->and(Documents::isValidCpf($owner->responsible_cpf))->toBeTrue();
        }
    }

    expect($pfCount)->toBeGreaterThanOrEqual(4)
        ->and($pjCount)->toBeGreaterThanOrEqual(1);

    // Todos os CPFs de retirada gravados em service_orders e delivery_snapshot são válidos.
    $deliveredOrders = ServiceOrder::whereNotNull('delivered_to_document')->get();
    expect($deliveredOrders->count())->toBeGreaterThanOrEqual(4);

    foreach ($deliveredOrders as $order) {
        expect(Documents::isValidCpf($order->delivered_to_document))->toBeTrue();
    }

    $exitMovements = FirearmMovement::whereNotNull('delivery_snapshot')->get();
    expect($exitMovements->count())->toBeGreaterThanOrEqual(4);

    foreach ($exitMovements as $movement) {
        $cpf = $movement->delivery_snapshot['delivered_to_document'] ?? null;
        expect($cpf)->not->toBeNull()
            ->and(Documents::isValidCpf($cpf))->toBeTrue();
    }

    // Mix de OS: abertas, entregues, estornada, estorno de saída (3 movimentos no livro + correção DPA-BASE pendente) e entrega para PJ.
    $openCount = ServiceOrder::where('status', ServiceOrderStatus::Open)->count();
    $deliveredCount = ServiceOrder::where('status', ServiceOrderStatus::Delivered)->count();
    $reversedCount = ServiceOrder::where('status', ServiceOrderStatus::Reversed)->count();
    $reopenedWithFix = ServiceOrder::where('status', ServiceOrderStatus::Open)
        ->where('dpa_base_fix_pending', true)
        ->withCount('movements')
        ->first();
    $pjDeliveredExists = ServiceOrder::where('status', ServiceOrderStatus::Delivered)
        ->whereHas('owner', fn ($query) => $query->where('document_type', OwnerDocumentType::Cnpj))
        ->exists();

    expect($openCount)->toBeGreaterThanOrEqual(4)
        ->and($deliveredCount)->toBeGreaterThanOrEqual(4)
        ->and($reversedCount)->toBeGreaterThanOrEqual(1)
        ->and($reopenedWithFix)->not->toBeNull()
        ->and($reopenedWithFix->movements_count)->toBe(3)
        ->and($pjDeliveredExists)->toBeTrue();

    // Movimentos reais distribuídos nas duas janelas de 30 dias, com dia de pico na janela atual.
    $start = CarbonImmutable::today(config('app.timezone'))->subDays(29);
    $current = MovementCounts::series('day', $start, $start->addDays(30));
    $previous = MovementCounts::series('day', $start->subDays(30), $start);

    $currentIn = array_sum(array_column($current, 'in'));
    $currentOut = array_sum(array_column($current, 'out'));
    $previousIn = array_sum(array_column($previous, 'in'));
    $previousOut = array_sum(array_column($previous, 'out'));
    $peakDayTotal = max(array_map(fn (array $day) => $day['in'] + $day['out'], $current));

    expect($previousIn)->toBeGreaterThan(0)
        ->and($previousOut)->toBeGreaterThan(0)
        ->and($currentIn)->toBeGreaterThan(0)
        ->and($currentOut)->toBeGreaterThan(0)
        ->and($peakDayTotal)->toBeGreaterThanOrEqual(3);

    // Conciliação registrada, recente, OK e sem divergências.
    $reconciliation = FirearmReconciliation::query()->latest('ran_at')->latest('id')->first();

    expect($reconciliation)->not->toBeNull()
        ->and($reconciliation->status)->toBe('ok')
        ->and($reconciliation->discrepancies_found)->toBe(0)
        ->and($reconciliation->details)->toBe([])
        ->and($reconciliation->firearms_checked)->toBe(Firearm::withTrashed()->count())
        ->and($reconciliation->ran_at->greaterThanOrEqualTo(now()->subMinute()))->toBeTrue();
});
