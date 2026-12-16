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
use Illuminate\Validation\ValidationException;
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

    it('o admin desliga o 2FA de outro usuário, com log, mas não o próprio', function () {
        $this->actingAs($this->admin);

        Livewire::test(ViewUser::class, ['record' => $this->admin->id])->assertActionHidden('reset2fa');
        Livewire::test(ViewUser::class, ['record' => $this->operator->id])->callAction('reset2fa');

        expect($this->operator->fresh()->app_authentication_secret)->toBeNull()
            ->and(DB::table('activity_log')->where('event', 'user.2fa_reset')->count())->toBe(1);
    });

    it('exige senha de no mínimo 12 caracteres', function () {
        $this->actingAs($this->admin);

        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'Curta', 'email' => 'curta@example.test', 'password' => 'curta-11-ch', 'role' => 'viewer'])
            ->call('create')->assertHasFormErrors(['password' => 'min']);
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

describe('correções da revisão da Fase 3', function () {
    it('o admin não muda o próprio papel nem se desativa (achado 5)', function () {
        $this->actingAs($this->admin);

        Livewire::test(EditUser::class, ['record' => $this->admin->id])
            ->assertFormFieldDisabled('role')->assertFormFieldDisabled('is_active')
            ->fillForm(['role' => 'viewer', 'is_active' => false, 'name' => 'Admin Renomeado'])
            ->call('save')->assertHasNoFormErrors();

        $admin = $this->admin->fresh();
        expect($admin->getRoleNames()->all())->toBe(['admin'])->and($admin->is_active)->toBeTrue()
            ->and($admin->name)->toBe('Admin Renomeado');
        Livewire::test(EditUser::class, ['record' => $this->operator->id])
            ->assertFormFieldEnabled('role')->assertFormFieldEnabled('is_active');
    });

    it('a checagem do servidor recusa auto-rebaixamento mesmo sem o campo desabilitado', function () {
        $this->actingAs($this->admin);
        $page = Livewire::test(EditUser::class, ['record' => $this->admin->id])->instance();
        $handle = (new ReflectionMethod($page, 'handleRecordUpdate'));

        expect(fn () => $handle->invoke($page, $this->admin, ['role' => UserRole::Viewer]))->toThrow(ValidationException::class);
        expect(fn () => $handle->invoke($page, $this->admin, ['is_active' => false]))->toThrow(ValidationException::class);
        expect($this->admin->fresh()->getRoleNames()->all())->toBe(['admin']);
    });

    it('troca de papel vira evento com só o id e os dois papéis (achado 6)', function () {
        $this->actingAs($this->admin);

        Livewire::test(EditUser::class, ['record' => $this->viewer->id])
            ->fillForm(['role' => 'admin'])->call('save')->assertHasNoFormErrors();

        $evento = DB::table('activity_log')->where('event', 'user.role_changed')->sole();
        expect(json_decode($evento->properties, true))->toEqual(['user_id' => $this->viewer->id, 'old_role' => 'viewer', 'new_role' => 'admin'])
            ->and($evento->causer_id)->toBe($this->admin->id);

        Livewire::test(EditUser::class, ['record' => $this->viewer->id])
            ->fillForm(['name' => 'Só o nome'])->call('save')->assertHasNoFormErrors();
        expect(DB::table('activity_log')->where('event', 'user.role_changed')->count())->toBe(1);
    });

    it('troca a senha na edição sem vazar no activity_log', function () {
        $this->actingAs($this->admin);

        Livewire::test(EditUser::class, ['record' => $this->operator->id])
            ->fillForm(['password' => 'nova-senha-secreta-9'])->call('save')->assertHasNoFormErrors();

        expect(Hash::check('nova-senha-secreta-9', $this->operator->fresh()->password))->toBeTrue();
        $log = DB::table('activity_log')->get(['properties', 'attribute_changes'])->toJson();
        expect($log)->not->toContain('nova-senha-secreta-9')->not->toContain($this->operator->fresh()->password);
    });

    it('grava o e-mail sem espaços e em minúsculas; e-mail igual em outra caixa vira erro de campo (achados 14 e 23a)', function () {
        $this->actingAs($this->admin);

        Livewire::test(CreateUser::class)
            ->fillForm(['name' => ' Caixa ', 'email' => ' Caixa@Example.TEST ', 'password' => 'senha-forte-123', 'role' => 'viewer', 'is_active' => true])
            ->call('create')->assertHasNoFormErrors();
        expect(User::where('email', 'caixa@example.test')->sole()->name)->toBe('Caixa');

        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'Outro', 'email' => 'CAIXA@example.test', 'password' => 'senha-forte-123', 'role' => 'viewer'])
            ->call('create')->assertHasFormErrors(['email']);
        expect(User::where('name', 'Outro')->exists())->toBeFalse();
    });

    it('grava o e-mail em minúsculas ao criar usuário e a regra unique barra duplicata em outra caixa', function () {
        $this->actingAs($this->admin);

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Fulano',
                'email' => 'Fulano@Exemplo.test',
                'password' => 'senha-forte-123',
                'role' => 'viewer',
                'is_active' => true,
            ])
            ->call('create')->assertHasNoFormErrors();

        expect(User::where('email', 'fulano@exemplo.test')->exists())->toBeTrue()
            ->and(User::where('email', 'Fulano@Exemplo.test')->exists())->toBeFalse();

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Outro Fulano',
                'email' => 'FULANO@EXEMPLO.TEST',
                'password' => 'senha-forte-123',
                'role' => 'viewer',
                'is_active' => true,
            ])
            ->call('create')->assertHasFormErrors(['email' => 'unique']);
    });
});
