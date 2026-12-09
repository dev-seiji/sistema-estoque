<?php

namespace App\Exports;

use App\Models\Firearm;
use App\Models\ServiceOrder;

/** Relatório 4: todas as passagens (OS) de todas as fichas com a série, arquivadas inclusive. */
class FirearmHistoryExport extends ReportExport
{
    use ServiceOrderHistory;

    /** @param string $serial já normalizada (Documents::normalizeSerial) */
    public function __construct(private string $serial, bool $mask)
    {
        parent::__construct($mask);
    }

    public function title(): string
    {
        return 'Histórico por número de série';
    }

    protected function orders(): iterable
    {
        // Também a série do firearm_snapshot: a ficha pode ter sido corrigida depois da OS. Agrupado por causa do id > ? do lazyById.
        return ServiceOrder::where(fn ($q) => $q
            ->whereIn('firearm_id', Firearm::withTrashed()->where('serial_number', $this->serial)->select('id'))
            ->orWhere('firearm_snapshot->serial_number', $this->serial)
        )->lazyById();
    }
}
