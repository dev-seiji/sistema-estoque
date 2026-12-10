<?php

namespace App\Filament\Resources\Owners\Pages;

use App\Filament\Resources\Owners\OwnerResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListOwners extends ListRecords
{
    protected static string $resource = OwnerResource::class;

    /** Sem #[Url]: o termo buscado (CPF, série, telefone) não vai para a URL, o histórico nem o access.log (QA, agy b1). */
    public $tableSearch = '';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Novo proprietário'),
        ];
    }
}
