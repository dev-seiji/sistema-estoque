<?php

namespace App\Filament\Resources\Owners\Pages;

use App\Filament\Resources\Owners\OwnerResource;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EditOwner extends EditRecord
{
    protected static string $resource = OwnerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make()->label('Ver'),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return [...OwnerResource::normalize($data), 'updated_by' => auth()->id()];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            // Transação: no PostgreSQL o erro 23505 não pode abortar a transação de fora.
            return DB::transaction(fn () => parent::handleRecordUpdate($record, $data));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['data.document' => 'Já existe um proprietário ativo com este documento.']);
        }
    }
}
