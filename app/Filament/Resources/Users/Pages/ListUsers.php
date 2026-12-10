<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    /** Sem #[Url]: o e-mail buscado não vai para a URL, o histórico nem o access.log (D20). */
    public $tableSearch = '';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Novo usuário'),
        ];
    }
}
