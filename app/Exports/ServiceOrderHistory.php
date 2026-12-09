<?php

namespace App\Exports;

use App\Models\ServiceOrder;

/** Colunas comuns aos históricos (relatórios 3 e 4): uma linha por OS. */
trait ServiceOrderHistory
{
    /** @return iterable<ServiceOrder> */
    abstract protected function orders(): iterable;

    public function headings(): array
    {
        return ['OS', 'Situação', 'Entrada', 'Saída', 'Dono', 'CPF/CNPJ', 'Arma', 'Série', 'Registro', 'CRAF', 'Guia ou porte', 'Serviço solicitado', 'Serviço realizado'];
    }

    public function rows(): iterable
    {
        foreach ($this->orders() as $order) {
            yield [
                $order->code,
                $order->status->label(),
                $this->dateTime($order->received_at),
                $this->dateTime($order->delivered_at),
                $this->owner($order),
                $this->ownerDocument($order),
                $this->firearm($order),
                $this->serial($order),
                $this->registry($order),
                $this->craf($order),
                $this->transitDoc($order),
                $order->service_requested,
                $order->service_performed,
            ];
        }
    }
}
