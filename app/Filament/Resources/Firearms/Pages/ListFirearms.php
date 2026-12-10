<?php

namespace App\Filament\Resources\Firearms\Pages;

use App\Filament\Resources\Firearms\FirearmResource;
use Filament\Resources\Pages\ListRecords;

class ListFirearms extends ListRecords
{
    protected static string $resource = FirearmResource::class;

    /** Sem #[Url]: o termo buscado (CPF, série, telefone) não vai para a URL, o histórico nem o access.log (QA, agy b1). */
    public $tableSearch = '';
}
