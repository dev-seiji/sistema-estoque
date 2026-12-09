<?php

namespace App\Exports;

use App\Models\ServiceOrder;

/** Relatório 3: todas as OS de um dono, arquivado inclusive (o filtro é pela FK, sem escopo de soft delete). */
class OwnerHistoryExport extends ReportExport
{
    use ServiceOrderHistory;

    public function __construct(private int $ownerId, bool $mask)
    {
        parent::__construct($mask);
    }

    public function title(): string
    {
        return 'Histórico por proprietário';
    }

    protected function orders(): iterable
    {
        return ServiceOrder::where('owner_id', $this->ownerId)->lazyById();
    }
}
