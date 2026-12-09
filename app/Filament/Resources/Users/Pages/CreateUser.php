<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $role = Arr::pull($data, 'role');

        try {
            // Transação: usuário e papel juntos; no PostgreSQL o erro 23505 não pode abortar a transação de fora.
            return DB::transaction(function () use ($data, $role) {
                $user = parent::handleRecordCreation([...$data, 'created_by' => auth()->id(), 'updated_by' => auth()->id()]);
                $user->syncRoles([$role->value]);
                UserResource::logRoleChange($user, null, $role->value);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['data.email' => 'Já existe um usuário ativo com este e-mail.']);
        }
    }
}
