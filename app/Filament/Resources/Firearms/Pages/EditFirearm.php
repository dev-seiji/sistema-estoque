<?php

namespace App\Filament\Resources\Firearms\Pages;

use App\Filament\Resources\Firearms\FirearmResource;
use App\Models\Firearm;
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
            return DB::transaction(function () use ($record, $data) {
                // D13: arma arquivada não ganha segunda ficha; o índice único só olha as ativas (revisão do QA).
                // Só quando a marca ou a série mudam: uma ficha que já tem par arquivado continua editável.
                // withTrashed + FOR UPDATE: espera um arquivamento em curso da outra ficha e relê o deleted_at (revisão final).
                $mudouChave = $record->brand !== $data['brand'] || $record->serial_number !== $data['serial_number'];
                if ($mudouChave && Firearm::withTrashed()->where('brand', $data['brand'])->where('serial_number', $data['serial_number'])
                    ->whereKeyNot($record->getKey())->lockForUpdate()->get()->contains(fn (Firearm $f) => $f->trashed())) {
                    throw ValidationException::withMessages([
                        'data.serial_number' => 'Esta marca e série são de uma arma com cadastro arquivado. Peça ao administrador para restaurar aquele cadastro.',
                    ]);
                }

                return parent::handleRecordUpdate($record, $data);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'data.serial_number' => 'Já existe outra arma ativa com esta marca e número de série.',
            ]);
        }
    }
}
