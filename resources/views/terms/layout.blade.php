{{-- Base dos dois termos: dados da entrada (só snapshots e colunas imutáveis da OS), assinaturas e rodapé de privacidade. Documento legal: sem máscara. --}}
@php
    $tz = config('app.timezone');
    $date = fn ($d) => $d ? $d->format('d/m/Y') : 'sem vencimento';
    $owner = $order->owner_snapshot;
    $arm = $order->firearm_snapshot;
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>@yield('title') {{ $order->code }}</title>
    <style>
        @page { size: A4; margin: 15mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111; }
        h1 { font-size: 15px; text-align: center; margin: 4px 0 10px; }
        h2 { font-size: 12px; margin: 12px 0 4px; border-bottom: 1px solid #999; }
        table.fields { width: 100%; border-collapse: collapse; }
        table.fields td { padding: 2px 4px; vertical-align: top; }
        table.fields td.l { width: 32%; color: #444; }
        .sign { width: 100%; margin-top: 40px; }
        .sign td { width: 50%; text-align: center; padding: 0 12px; }
        .sign .line { border-top: 1px solid #000; padding-top: 3px; }
        .privacy { margin-top: 24px; font-size: 9px; color: #444; border-top: 1px solid #ccc; padding-top: 4px; }
        /* position: fixed repete a marca em todas as páginas no dompdf (F4-018). */
        .watermark { position: fixed; top: 35%; left: 0; right: 0; text-align: center; color: #c00; opacity: .3; transform: rotate(-30deg); }
        .watermark .t { font-size: 48px; font-weight: bold; }
        .watermark .r { font-size: 14px; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
@if ($reversalReason !== null)
    <div class="watermark"><div class="t">DOCUMENTO ESTORNADO</div><div class="r">Motivo: {{ $reversalReason }}</div></div>
@endif
@unless ($pdf)
    <p class="no-print"><button onclick="window.print()">Imprimir</button></p>
@endunless

@include('documents.header', ['pdf' => $pdf])

<h1>@yield('title')</h1>

<table class="fields">
    <tr><td class="l">Ordem de serviço</td><td>{{ $order->code }}</td></tr>
    <tr><td class="l">Entrada</td><td>{{ $order->received_at->timezone($tz)->format('d/m/Y H:i') }}</td></tr>
</table>

<h2>Proprietário</h2>
<table class="fields">
    <tr><td class="l">Nome</td><td>{{ $owner['name'] }}</td></tr>
    <tr><td class="l">{{ strtoupper($owner['document_type']) }}</td><td>{{ \App\Support\Documents::formatDocument($owner['document']) }}</td></tr>
    @if (! empty($owner['responsible_name']))
        <tr><td class="l">Responsável</td><td>{{ $owner['responsible_name'] }} (CPF {{ \App\Support\Documents::formatDocument($owner['responsible_cpf']) }})</td></tr>
    @endif
</table>

<h2>Arma</h2>
<table class="fields">
    <tr><td class="l">Tipo</td><td>{{ \App\Enums\FirearmType::tryFrom($arm['type'])?->label() ?? $arm['type'] }}</td></tr>
    <tr><td class="l">Marca / modelo</td><td>{{ $arm['brand'] }} {{ $arm['model'] }}</td></tr>
    <tr><td class="l">Calibre</td><td>{{ $arm['caliber'] }}</td></tr>
    <tr><td class="l">Número de série</td><td>{{ $arm['serial_number'] }}</td></tr>
    <tr><td class="l">Registro</td><td>{{ \App\Enums\RegistrySystem::tryFrom($arm['registry_system'])?->label() ?? $arm['registry_system'] }} {{ $arm['registry_number'] }}</td></tr>
    <tr><td class="l">CRAF</td><td>{{ $order->craf_number }} (validade: {{ $date($order->craf_valid_until) }})</td></tr>
</table>

<h2>Guia de tráfego ou porte</h2>
<table class="fields">
    <tr><td class="l">Tipo</td><td>{{ $order->transit_doc_type->label() }}</td></tr>
    <tr><td class="l">Número / emissor</td><td>{{ $order->transit_doc_number }} / {{ $order->transit_doc_issuer }}</td></tr>
    <tr><td class="l">Validade</td><td>{{ $date($order->transit_doc_valid_until) }}</td></tr>
    <tr><td class="l">Guia retida / cópia do porte arquivada</td><td>{{ $order->transit_doc_archived ? 'sim' : 'não' }}</td></tr>
</table>

<h2>Serviço solicitado</h2>
<p style="white-space: pre-line;">{{ $order->service_requested }}</p>

@yield('extra')

<table class="sign">
    <tr>
        <td><div class="line">@yield('client-sign')</div></td>
        <td><div class="line">Operador: {{ $operatorName }}</div></td>
    </tr>
</table>

<div class="privacy">
    Seus dados são usados para esta ordem de serviço e para o registro obrigatório na Polícia Federal (DPA-BASE), e guardados pelo prazo legal (no mínimo 5 anos após a devolução).<br>
    Pedidos sobre os seus dados: {{ config('company.privacy_contact') ?: '(canal não configurado)' }}.
</div>
</body>
</html>
