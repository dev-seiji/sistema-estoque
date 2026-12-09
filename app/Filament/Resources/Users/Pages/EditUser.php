<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make()->label('Ver'),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [...$data, 'role' => $this->getRecord()->roles->value('name')];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        // Campo desabilitado não volta no formulário: sem papel, mantém o atual.
        $oldRole = $record->roles->value('name');
        $newRole = Arr::pull($data, 'role')?->value ?? $oldRole;

        if ($record->is(auth()->user()) && ($newRole !== $oldRole || ($data['is_active'] ?? true) === false)) {
            throw ValidationException::withMessages(['data.role' => 'Você não pode mudar o próprio papel nem se desativar.']);
        }

        try {
            // Transação: dados e papel juntos; no PostgreSQL o erro 23505 não pode abortar a transação de fora.
            return DB::transaction(function () use ($record, $data, $oldRole, $newRole) {
                $record = parent::handleRecordUpdate($record, [...$data, 'updated_by' => auth()->id()]);

                if ($newRole !== $oldRole) {
                    $record->syncRoles([$newRole]);
                    UserResource::logRoleChange($record, $oldRole, $newRole);
                }

                return $record;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['data.email' => 'Já existe um usuário ativo com este e-mail.']);
        }
    }
}
