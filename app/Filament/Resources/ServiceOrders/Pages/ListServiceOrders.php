<?php

namespace App\Filament\Resources\ServiceOrders\Pages;

use App\Filament\Resources\ServiceOrders\ServiceOrderResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListServiceOrders extends ListRecords
{
    protected static string $resource = ServiceOrderResource::class;

    /** Sem #[Url]: o termo buscado (CPF, série, telefone) não vai para a URL, o histórico nem o access.log (QA, agy b1). */
    public $tableSearch = '';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Registrar entrada'),
        ];
    }
}
