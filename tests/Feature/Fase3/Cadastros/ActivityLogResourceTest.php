<?php

use App\Filament\Resources\ActivityLogs\ActivityLogResource;
use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Models\Owner;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->operator = User::factory()->create()->assignRole('operator');
    $this->viewer = User::factory()->create()->assignRole('viewer');
    $this->actingAs($this->admin);
    Owner::factory()->create(['name' => 'Dono Auditado']);
    $this->registro = Activity::where('event', 'created')->where('subject_type', Owner::class)->sole();
});

it('o admin abre a lista e o detalhe, com evento, quem e objeto', function () {
    $this->get(ActivityLogResource::getUrl('index'))->assertOk()->assertSee('Criado')->assertSee($this->admin->name); // rótulo em português (QA C3)
    $this->get(ActivityLogResource::getUrl('view', ['record' => $this->registro]))->assertOk()
        ->assertSee('Owner #'.$this->registro->subject_id)->assertSee('Dono Auditado');
});

it('operator e viewer recebem 403', function (string $papel) {
    $this->actingAs($this->{$papel});

    $this->get(ActivityLogResource::getUrl('index'))->assertForbidden();
    $this->get(ActivityLogResource::getUrl('view', ['record' => $this->registro]))->assertForbidden();
})->with(['operator', 'viewer']);

it('é só leitura: sem criar, editar nem apagar', function () {
    expect(ActivityLogResource::hasPage('create'))->toBeFalse()->and(ActivityLogResource::hasPage('edit'))->toBeFalse();

    Livewire::test(ListActivityLogs::class)
        ->assertCanSeeTableRecords([$this->registro])
        ->assertActionDoesNotExist('create')
        ->assertActionDoesNotExist(TestAction::make('delete')->table($this->registro))
        ->assertActionDoesNotExist(TestAction::make('edit')->table($this->registro));
});

it('mostra quem fez mesmo depois de o usuário ser arquivado (achado 11)', function () {
    $this->operator->delete();
    activity()->causedBy($this->operator)->event('teste.causador')->log('feito pelo operador');
    $registro = Activity::where('event', 'teste.causador')->sole();

    $this->get(ActivityLogResource::getUrl('index'))->assertOk()->assertSee($this->operator->name);
    $this->get(ActivityLogResource::getUrl('view', ['record' => $registro]))->assertOk()->assertSee($this->operator->name);
});
