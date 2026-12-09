<?php

use App\Filament\Resources\Firearms\Pages\EditFirearm;
use App\Filament\Resources\Owners\Pages\CreateOwner;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Models\Firearm;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('todo campo de texto tem maxLength igual à coluna (text = 5000)', function (string $page, string $table) {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    $params = $page === EditFirearm::class ? ['record' => Firearm::factory()->create()->id] : [];

    $colunas = collect(DB::select(
        'SELECT column_name, data_type, character_maximum_length FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = ?',
        [$table],
    ))->keyBy('column_name');

    $campos = collect(Livewire::test($page, $params)->instance()->form->getFlatFields(withHidden: true))
        ->filter(fn ($campo) => $campo instanceof TextInput || $campo instanceof Textarea);

    expect($campos)->not->toBeEmpty();
    foreach ($campos as $campo) {
        $coluna = $colunas[$campo->getName()];
        $esperado = $coluna->data_type === 'text' ? 5000 : $coluna->character_maximum_length;
        expect($campo->getMaxLength())->toBe($esperado, "{$table}.{$campo->getName()}");
    }
})->with([
    [CreateOwner::class, 'owners'],
    [EditFirearm::class, 'firearms'],
    [CreateUser::class, 'users'],
]);
