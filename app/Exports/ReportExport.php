<?php

namespace App\Exports;

use App\Enums\FirearmType;
use App\Enums\RegistrySystem;
use App\Models\ServiceOrder;
use App\Support\Documents;
use App\Support\Mask;
use DateTimeInterface;

/**
 * Base dos 4 relatórios (decisoes-arquitetura.md 5.4): título, cabeçalhos e linhas (gerador).
 * Dados dos snapshots; com $mask, todo campo da lista única passa pela Mask (docs/lgpd.md).
 */
abstract class ReportExport
{
    public function __construct(protected bool $mask) {}

    abstract public function title(): string;

    /** @return list<string> */
    abstract public function headings(): array;

    /** @return iterable<list<string|int|null>> */
    abstract public function rows(): iterable;

    protected function m(string $field, mixed $value): mixed
    {
        return $this->mask ? Mask::field($field, $value) : $value;
    }

    /** CPF/CNPJ: mascarado para o viewer; completo e formatado para staff. */
    protected function doc(string $field, ?string $value): ?string
    {
        return $this->mask ? Mask::field($field, $value) : Documents::formatDocument($value);
    }

    protected function dateTime(?DateTimeInterface $value): ?string
    {
        return $value === null ? null : $value->setTimezone(new \DateTimeZone(config('app.timezone')))->format('d/m/Y H:i');
    }

    protected function date(?DateTimeInterface $value): ?string
    {
        return $value?->format('d/m/Y');
    }

    protected function owner(ServiceOrder $order): ?string
    {
        return $order->owner_snapshot['name'] ?? null;
    }

    protected function ownerDocument(ServiceOrder $order): ?string
    {
        return $this->doc('document', $order->owner_snapshot['document'] ?? null);
    }

    /** Tipo, marca, modelo e calibre do firearm_snapshot. */
    protected function firearm(ServiceOrder $order): string
    {
        $s = $order->firearm_snapshot;

        return trim((FirearmType::tryFrom($s['type'] ?? '')?->label() ?? '')." {$s['brand']} {$s['model']} ({$s['caliber']})");
    }

    protected function serial(ServiceOrder $order): ?string
    {
        return $this->m('serial_number', $order->firearm_snapshot['serial_number'] ?? null);
    }

    protected function registry(ServiceOrder $order): string
    {
        $s = $order->firearm_snapshot;

        return trim((RegistrySystem::tryFrom($s['registry_system'] ?? '')?->label() ?? '').' '.$this->m('registry_number', $s['registry_number'] ?? null));
    }

    protected function craf(ServiceOrder $order): string
    {
        return $this->m('craf_number', $order->craf_number).' (validade '.($this->date($order->craf_valid_until) ?? 'sem vencimento').')';
    }

    protected function transitDoc(ServiceOrder $order): string
    {
        return sprintf(
            '%s nº %s, emissor %s, validade %s, %s',
            $order->transit_doc_type->label(),
            $this->m('transit_doc_number', $order->transit_doc_number),
            $order->transit_doc_issuer,
            $this->date($order->transit_doc_valid_until) ?? 'sem vencimento',
            $order->transit_doc_archived ? 'retida/arquivada' : 'não retida',
        );
    }
}
