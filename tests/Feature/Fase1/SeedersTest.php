<?php

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

it('cria os papéis admin, operator e viewer sem duplicar', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);

    expect(Role::where('guard_name', 'web')->pluck('name')->sort()->values()->all())
        ->toBe(collect(UserRole::cases())->pluck('value')->sort()->values()->all());
});

it('não cria usuário admin durante os testes', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(AdminUserSeeder::class);

    expect(User::count())->toBe(0);
});
