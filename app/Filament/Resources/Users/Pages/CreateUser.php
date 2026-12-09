<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $role = Arr::pull($data, 'role');
        $user = parent::handleRecordCreation([...$data, 'created_by' => auth()->id(), 'updated_by' => auth()->id()]);
        $user->syncRoles([$role->value]);

        return $user;
    }
}
