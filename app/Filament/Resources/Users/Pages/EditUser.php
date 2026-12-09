<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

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
        $role = Arr::pull($data, 'role');
        $record->syncRoles([$role->value]);

        return parent::handleRecordUpdate($record, [...$data, 'updated_by' => auth()->id()]);
    }
}
