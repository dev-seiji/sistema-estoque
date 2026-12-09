@extends('terms.layout')

@section('title', 'Termo de entrega')

@section('client-sign', 'Quem retirou: '.$delivery['delivered_to_name'])

{{-- Dados da saída: delivery_snapshot e occurred_at do movimento out (F4-017). --}}
@section('extra')
    <h2>Entrega</h2>
    <table class="fields">
        <tr><td class="l">Saída</td><td>{{ $exit->occurred_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</td></tr>
        <tr><td class="l">Quem retirou</td><td>{{ $delivery['delivered_to_name'] }}</td></tr>
        <tr><td class="l">CPF</td><td>{{ \App\Support\Documents::formatDocument($delivery['delivered_to_document']) }}</td></tr>
        <tr><td class="l">Documento de identidade</td><td>{{ $delivery['delivered_to_id_doc'] }}</td></tr>
        @if ($delivery['return_transit_doc_number'])
            <tr><td class="l">Guia de retorno</td><td>{{ $delivery['return_transit_doc_number'] }} (validade: {{ $delivery['return_transit_doc_valid_until'] ? \Carbon\CarbonImmutable::parse($delivery['return_transit_doc_valid_until'])->format('d/m/Y') : 'sem vencimento' }})</td></tr>
        @endif
    </table>
    <h2>Serviço realizado</h2>
    <p style="white-space: pre-line;">{{ $delivery['service_performed'] }}</p>
@endsection
