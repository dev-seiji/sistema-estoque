<?php

namespace App\Exports;

use App\Enums\ServiceOrderStatus;
use App\Models\ServiceOrder;

/** Relatório 1: armas presentes agora (vistoria da PF). */
class FirearmsPresentExport extends ReportExport
{
    public function title(): string
    {
        return 'Armas presentes na oficina em '.$this->dateTime(now());
    }

    public function headings(): array
    {
        return ['OS', 'Entrada', 'Dias na oficina', 'Dono', 'Arma', 'Série', 'CRAF', 'Guia ou porte'];
    }

    public function rows(): iterable
    {
        foreach (ServiceOrder::where('status', ServiceOrderStatus::Open)->lazyById() as $order) {
            yield [
                $order->code,
                $this->dateTime($order->received_at),
                (int) $order->received_at->diffInDays(),
                $this->owner($order),
                $this->firearm($order),
                $this->serial($order),
                $this->craf($order),
                $this->transitDoc($order),
            ];
        }
    }
}
