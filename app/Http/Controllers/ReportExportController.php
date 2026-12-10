<?php

namespace App\Http\Controllers;

use App\Exports\CustodyBookExport;
use App\Exports\FirearmHistoryExport;
use App\Exports\FirearmsPresentExport;
use App\Exports\OwnerHistoryExport;
use App\Exports\ReportExport;
use App\Filament\Pages\Reports;
use App\Support\Documents;
use App\Support\Mask;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\CSV\Options as CsvOptions;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\Response;

/** Os 4 relatórios (decisoes-arquitetura.md 5.4) em CSV/XLSX (streaming) ou PDF. */
class ReportExportController extends Controller
{
    public function export(Request $request, string $report, string $format): Response
    {
        Gate::authorize('export-report', [$report, $format]);
        $mask = Mask::active();

        try {
            $export = match ($report) {
                'armas-presentes' => new FirearmsPresentExport($mask),
                'livro' => $this->book($request, $mask, $format === 'pdf'),
                'historico-proprietario' => new OwnerHistoryExport(
                    (int) $request->validate(['owner' => ['bail', 'required', 'integer', 'exists:owners,id']])['owner'], $mask),
                'historico-serie' => new FirearmHistoryExport(
                    Documents::normalizeSerial($request->validate(['serie' => ['required', 'string', 'max:60']])['serie']), $mask),
            };
        } catch (ValidationException $e) {
            // Sempre de volta à página Relatórios, que mostra o erro; o "previous" pode ser outra aba ou nada (QA, agy b6).
            throw $e->redirectTo(Reports::getUrl());
        }

        // Quem exportou o quê (LGPD art. 6º, X): só relatório, formato e dono; nunca a série. O livro já grava book.printed.
        if ($report !== 'livro') {
            activity()->causedBy($request->user())->event('report.exported')
                ->withProperties(array_filter(['report' => $report, 'format' => $format, 'owner_id' => $request->integer('owner') ?: null]))
                ->log('Relatório exportado');
        }

        return $format === 'pdf'
            ? $this->pdf($export, $report === 'livro', "{$report}.pdf")
            : $this->sheet($export, $format, "{$report}.{$format}");
    }

    /** O livro grava book.printed em qualquer formato, só com o período (docs/lgpd.md). */
    private function book(Request $request, bool $mask, bool $pdf): CustodyBookExport
    {
        $period = $request->validate([
            // Período entre 2000 e 2100: o PostgreSQL não tem ano 0000, e 9999 vira ano de 5 dígitos no dia seguinte (QA D1, agy b9).
            'de' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'ate' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:de', 'before_or_equal:2100-12-31'],
        ]);
        // O PDF é montado inteiro na memória: período longo estoura memory_limit/max_execution_time (revisão da Fase 4, item 2).
        if ($pdf && CarbonImmutable::parse($period['de'])->diffInDays(CarbonImmutable::parse($period['ate'])) > 30) {
            throw ValidationException::withMessages(['ate' => 'O livro em PDF aceita no máximo 31 dias. Para um período maior, baixe em CSV ou XLSX.']);
        }

        activity()->causedBy($request->user())->event('book.printed')
            ->withProperties(['de' => $period['de'], 'ate' => $period['ate']])
            ->log('Livro impresso');

        $tz = config('app.timezone');

        return new CustodyBookExport(CarbonImmutable::parse($period['de'], $tz), CarbonImmutable::parse($period['ate'], $tz), $mask);
    }

    private function sheet(ReportExport $export, string $format, string $filename): Response
    {
        return response()->streamDownload(function () use ($export, $format) {
            $csv = new CsvOptions;
            $csv->FIELD_DELIMITER = ';'; // Excel pt-BR usa ; como separador de lista
            $writer = $format === 'xlsx' ? new XlsxWriter : new CsvWriter($csv);
            $writer->openToFile('php://output');
            $writer->addRow(Row::fromValues($export->headings()));
            foreach ($export->rows() as $row) {
                // Neutraliza injeção de fórmula: texto começando com = + - @ tab ou CR ganha ' na frente.
                $writer->addRow(Row::fromValues(array_map(
                    fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v,
                    $row,
                )));
            }
            $writer->close();
        }, $filename, ['Content-Type' => $format === 'xlsx'
            ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            : 'text/csv; charset=UTF-8']);
    }

    /** A4 paisagem; "Página X de Y" pelo canvas depois do render, sem enable_php (F4-019). */
    private function pdf(ReportExport $export, bool $book, string $filename): Response
    {
        $pdf = Pdf::loadView('reports.pdf', [
            'title' => $export->title(),
            'headings' => $export->headings(),
            'rows' => $export->rows(),
            'book' => $book,
        ])->setPaper('a4', 'landscape');
        $pdf->render();

        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('helvetica');
        $y = $canvas->get_height() - 28;
        $canvas->page_text($canvas->get_width() - 120, $y, 'Página {PAGE_NUM} de {PAGE_COUNT}', $font, 8);
        if ($book) {
            $canvas->page_text(34, $y, 'Rubrica do armeiro: ________________________________', $font, 8);
        }

        return $pdf->stream($filename);
    }
}
