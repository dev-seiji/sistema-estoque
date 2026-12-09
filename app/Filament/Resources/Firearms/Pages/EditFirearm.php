<?php

namespace App\Filament\Resources\Firearms\Pages;

use App\Filament\Resources\Firearms\FirearmResource;
use App\Support\Documents;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EditFirearm extends EditRecord
{
    protected static string $resource = FirearmResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make()->label('Ver'),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return [
            ...$data,
            'brand' => Documents::normalizeBrand($data['brand']),
            'model' => trim($data['model']),
            'caliber' => trim($data['caliber']),
            'serial_number' => Documents::normalizeSerial($data['serial_number']),
            'registry_number' => trim($data['registry_number']),
            'updated_by' => auth()->id(),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            // Transação: no PostgreSQL o erro 23505 não pode abortar a transação de fora.
            return DB::transaction(fn () => parent::handleRecordUpdate($record, $data));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'data.serial_number' => 'Já existe outra arma ativa com esta marca e número de série.',
            ]);
        }
    }
}
