<?php

namespace App\Filament\Resources\Owners\Pages;

use App\Filament\Resources\Owners\OwnerResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateOwner extends CreateRecord
{
    protected static string $resource = OwnerResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return [...OwnerResource::normalize($data), 'created_by' => auth()->id(), 'updated_by' => auth()->id()];
    }

    protected function handleRecordCreation(array $data): Model
    {
        try {
            // Transação: no PostgreSQL o erro 23505 não pode abortar a transação de fora.
            return DB::transaction(fn () => parent::handleRecordCreation($data));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['data.document' => 'Já existe um proprietário ativo com este documento.']);
        }
    }
}
