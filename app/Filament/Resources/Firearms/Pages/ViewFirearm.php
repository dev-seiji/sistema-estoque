<?php

namespace App\Filament\Resources\Firearms\Pages;

use App\Filament\Resources\ArchiveActions;
use App\Filament\Resources\Firearms\FirearmResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewFirearm extends ViewRecord
{
    protected static string $resource = FirearmResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->label('Editar'),
            ...ArchiveActions::make(),
        ];
    }
}
