<?php

namespace App\Exports;

use App\Enums\MovementDirection;
use App\Models\FirearmMovement;
use Carbon\CarbonImmutable;

/** Relatório 2: livro de entrada e saída por período, um movimento por linha (F4-019). */
class CustodyBookExport extends ReportExport
{
    /** @param CarbonImmutable $from e $to: dias no fuso do app, inclusive */
    public function __construct(private CarbonImmutable $from, private CarbonImmutable $to, bool $mask)
    {
        parent::__construct($mask);
    }

    public function title(): string
    {
        return 'Livro de entrada e saída de '.$this->date($this->from).' a '.$this->date($this->to);
    }

    public function headings(): array
    {
        return ['Data e hora', 'Tipo', 'OS', 'Dono', 'CPF/CNPJ', 'Arma', 'Série', 'Registro', 'CRAF', 'Guia ou porte', 'Quem retirou', 'Guia de retorno'];
    }

    public function rows(): iterable
    {
        // lazy() e não lazyById(): o lazyById reordena por id, e o livro é por occurred_at, id.
        $movements = FirearmMovement::with('serviceOrder')
            // Semiaberto e com offset: o Laravel formataria o Carbon como Y-m-d H:i:s, sem o fuso, e o banco usaria o fuso da sessão.
            ->where('occurred_at', '>=', $this->from->startOfDay()->format('Y-m-d H:i:sP'))
            ->where('occurred_at', '<', $this->to->addDay()->startOfDay()->format('Y-m-d H:i:sP'))
            ->orderBy('occurred_at')->orderBy('id')
            ->lazy();

        foreach ($movements as $movement) {
            $order = $movement->serviceOrder;
            $delivery = $movement->delivery_snapshot;

            yield [
                $this->dateTime($movement->occurred_at),
                $this->type($movement),
                $order->code,
                $this->owner($order),
                $this->ownerDocument($order),
                $this->firearm($order),
                $this->serial($order),
                $this->registry($order),
                $this->craf($order),
                $this->transitDoc($order),
                $delivery === null ? null : sprintf(
                    '%s, CPF %s, %s',
                    $delivery['delivered_to_name'],
                    $this->doc('delivered_to_document', $delivery['delivered_to_document']),
                    $this->m('delivered_to_id_doc', $delivery['delivered_to_id_doc']),
                ),
                blank($delivery['return_transit_doc_number'] ?? null) ? null : sprintf(
                    '%s (validade %s)',
                    $this->m('return_transit_doc_number', $delivery['return_transit_doc_number']),
                    $delivery['return_transit_doc_valid_until'] === null ? 'sem vencimento' : CarbonImmutable::parse($delivery['return_transit_doc_valid_until'])->format('d/m/Y'),
                ),
            ];
        }
    }

    private function type(FirearmMovement $movement): string
    {
        if (! $movement->is_reversal) {
            return $movement->direction->label();
        }

        // O estorno tem a direção oposta à do movimento estornado.
        return ($movement->direction === MovementDirection::Out ? 'Estorno da entrada' : 'Estorno da saída').': '.$movement->reversal_reason;
    }
}
