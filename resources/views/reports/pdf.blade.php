{{-- Relatórios e livro em PDF (A4 paisagem). A numeração e a rubrica do livro vêm do canvas no ReportExportController. --}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 14mm 12mm 18mm 12mm; }
        body { font-family: Helvetica, sans-serif; font-size: 8px; color: #111; }
        h1 { font-size: 12px; margin: 0 0 8px; }
        table.rows { width: 100%; border-collapse: collapse; }
        table.rows th, table.rows td { border: 1px solid #999; padding: 2px 3px; text-align: left; vertical-align: top; }
        table.rows th { background: #eee; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
    </style>
</head>
<body>
    @include('documents.header', ['pdf' => true])
    <h1>{{ $title }}</h1>
    <table class="rows">
        <thead>
            <tr>
                @foreach ($headings as $heading)
                    <th>{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach ($row as $cell)
                        <td>{{ $cell }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($headings) }}">Nenhum registro.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
