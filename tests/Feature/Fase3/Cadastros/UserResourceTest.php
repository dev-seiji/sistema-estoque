<?php

use App\Enums\UserRole;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->operator = User::factory()->create()->assignRole('operator');
    $this->viewer = User::factory()->create()->assignRole('viewer');
});

describe('acesso por papel', function () {
    it('o admin abre lista, criar, detalhe e editar', function () {
        $this->actingAs($this->admin);

        $this->get(UserResource::getUrl('index'))->assertOk();
        $this->get(UserResource::getUrl('create'))->assertOk();
        $this->get(UserResource::getUrl('view', ['record' => $this->operator]))->assertOk();
        $this->get(UserResource::getUrl('edit', ['record' => $this->operator]))->assertOk();
    });

    it('operator e viewer recebem 403 em todas as telas', function (string $papel) {
        $this->actingAs($this->{$papel});

        $this->get(UserResource::getUrl('index'))->assertForbidden();
        $this->get(UserResource::getUrl('create'))->assertForbidden();
        $this->get(UserResource::getUrl('view', ['record' => $this->admin]))->assertForbidden();
        $this->get(UserResource::getUrl('edit', ['record' => $this->admin]))->assertForbidden();
    })->with(['operator', 'viewer']);

    it('o admin não arquiva a si mesmo, mas arquiva e restaura outro usuário', function () {
        $this->actingAs($this->admin);

        Livewire::test(ViewUser::class, ['record' => $this->admin->id])->assertActionHidden('delete');
        Livewire::test(ListUsers::class)
            ->assertActionHidden(TestAction::make('delete')->table($this->admin))
            ->callAction(TestAction::make('delete')->table($this->operator));
        expect($this->operator->fresh()->trashed())->toBeTrue();

        Livewire::test(ViewUser::class, ['record' => $this->operator->id])->callAction('restore');
        expect($this->operator->fresh()->trashed())->toBeFalse();
    });
});

describe('formulário', function () {
    it('cria usuário com papel, senha com hash e autoria', function () {
        $this->actingAs($this->admin);

        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'Novo Operador', 'email' => 'novo@example.test', 'password' => 'senha-forte-123', 'role' => 'operator', 'is_active' => true])
            ->call('create')->assertHasNoFormErrors();

        $novo = User::where('email', 'novo@example.test')->sole();
        expect($novo->hasRole('operator'))->toBeTrue()->and($novo->getRoleNames()->all())->toBe(['operator'])
            ->and(Hash::check('senha-forte-123', $novo->password))->toBeTrue()
            ->and($novo->created_by)->toBe($this->admin->id);
        expect(DB::table('activity_log')->get(['properties', 'attribute_changes'])->toJson())->not->toContain('senha-forte-123');
    });

    it('exige senha ao criar e e-mail único entre os ativos', function () {
        $this->actingAs($this->admin);

        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'X', 'email' => $this->viewer->email, 'role' => 'viewer'])
            ->call('create')->assertHasFormErrors(['password' => 'required', 'email' => 'unique']);
    });

    it('editar sem senha mantém a senha; troca o papel com syncRoles', function () {
        $this->actingAs($this->admin);
        $hash = $this->viewer->password;

        Livewire::test(EditUser::class, ['record' => $this->viewer->id])
            ->assertFormSet(['role' => UserRole::Viewer])
            ->fillForm(['role' => 'operator', 'name' => 'Promovido'])
            ->call('save')->assertHasNoFormErrors();

        $user = $this->viewer->fresh();
        expect($user->password)->toBe($hash)->and($user->name)->toBe('Promovido')
            ->and($user->getRoleNames()->all())->toBe(['operator'])->and($user->updated_by)->toBe($this->admin->id);
    });
});
