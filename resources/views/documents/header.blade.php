{{-- Cabeçalho legal dos termos, do livro e dos relatórios em PDF: só config('company.*'), nunca env() (F4-010). Passe $pdf = true no PDF (logo por caminho local). --}}
@php
    $c = config('company');
    $logoSrc = ($pdf ?? false)
        ? \App\Support\CompanyLogo::absolutePath()
        : (($logoRel = \App\Support\CompanyLogo::publicRelativePath()) !== null ? asset($logoRel) : null);
    $contactParts = array_filter([
        'CNPJ '.($c['cnpj'] ?: '(não configurado)'),
        $c['address'] ?: '(endereço não configurado)',
        filled($c['phone'] ?? null) ? $c['phone'] : null,
    ]);
@endphp
<table class="doc-header" style="width:100%; border-bottom:2px solid {{ $c['primary_color'] ?: '#334155' }}; margin-bottom:12px;">
    <tr>
        @if ($logoSrc !== null)
            <td style="width:90px;"><img src="{{ $logoSrc }}" style="max-height:60px; max-width:80px;"></td>
        @endif
        <td>
            <div style="font-size:14px; font-weight:bold;">{{ $c['name'] ?: config('app.name') }}</div>
            <div style="font-size:10px;">
                {{ implode(' · ', $contactParts) }}<br>
                Armeiro responsável: {{ $c['gunsmith_name'] ?: '(não configurado)' }} · Credenciamento PF: {{ $c['gunsmith_pf_license'] ?: '(não configurado)' }}
            </div>
        </td>
    </tr>
</table>
