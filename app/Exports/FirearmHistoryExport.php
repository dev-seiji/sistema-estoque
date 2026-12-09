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
        return ServiceOrder::whereIn('firearm_id', Firearm::withTrashed()->where('serial_number', $this->serial)->select('id'))->lazyById();
    }
}
