<?php

use App\Exceptions\ArchiveNotAllowedException;
use App\Filament\Support\DomainGuard;
use App\Models\User;
use App\Policies\Roles;
use App\Support\Mask;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Action;
use Filament\Support\Exceptions\Halt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

describe('Mask (achado 10)', function () {
    it('tail com 4 caracteres ou menos não mostra nada do valor', function () {
        expect(Mask::tail('1234'))->toBe('****')
            ->and(Mask::tail('AB'))->toBe('****')
            ->and(Mask::tail('12345'))->toBe('****2345')
            ->and(Mask::field('serial_number', 'X9'))->toBe('****')
            ->and(Mask::tail(null))->toBeNull();
    });

    it('field manda o snapshot (array) para snapshot()', function () {
        $snap = ['name' => 'Fulano', 'document' => '12345678909', 'phone' => '11999998888', 'serial_number' => 'ABC12345'];

        expect(Mask::field('owner_snapshot', $snap))->toBe(Mask::snapshot($snap))
            ->and(Mask::field('owner_snapshot', $snap))->toBe(['name' => 'Fulano', 'document' => '***.456.789-**', 'phone' => '(oculto)', 'serial_number' => '****2345'])
            ->and(Mask::field('delivery_snapshot', null))->toBeNull();
    });

    it('não muda o tipo de valores fora da lista', function () {
        expect(Mask::field('delivered_by', 5))->toBe(5)
            ->and(Mask::snapshot(['delivered_by' => 5, 'ok' => true]))->toBe(['delivered_by' => 5, 'ok' => true])
            ->and(Mask::field('serial_number', 123456))->toBe('****3456');
    });
});

describe('DomainGuard (achado 21)', function () {
    it('devolve o resultado quando não há erro', function () {
        expect(DomainGuard::run(Action::make('x'), fn () => 42))->toBe(42);
    });

    it('erro de domínio ou de validação vira aviso e interrompe com rollback', function (Closure $erro) {
        try {
            DomainGuard::run(Action::make('x'), $erro);
            $this->fail('não interrompeu');
        } catch (Halt $h) {
            expect($h->shouldRollbackDatabaseTransaction())->toBeTrue();
        }
    })->with([
        'domínio' => fn () => throw new ArchiveNotAllowedException,
        'validação' => fn () => throw ValidationException::withMessages(['x' => 'inválido']),
    ]);

    it('outro erro não é engolido', function () {
        DomainGuard::run(Action::make('x'), fn () => throw new RuntimeException('boom'));
    })->throws(RuntimeException::class, 'boom');
});

describe('Roles exige usuário ativo e não arquivado (achado 21)', function () {
    it('admin desativado ou arquivado não tem papel', function (string $estado) {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create()->assignRole('admin');
        expect(Roles::admin($admin))->toBeTrue();

        $estado === 'desativado' ? $admin->update(['is_active' => false]) : $admin->delete();

        expect(Roles::admin($admin))->toBeFalse()->and(Roles::staff($admin))->toBeFalse()->and(Roles::any($admin))->toBeFalse();
    })->with(['desativado', 'arquivado']);
});
