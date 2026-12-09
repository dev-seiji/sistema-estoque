<?php

namespace App\Http\Controllers;

use App\Exports\CustodyBookExport;
use App\Exports\FirearmHistoryExport;
use App\Exports\FirearmsPresentExport;
use App\Exports\OwnerHistoryExport;
use App\Exports\ReportExport;
use App\Support\Documents;
use App\Support\Mask;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use OpenSpout\Common\Entity\Row;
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

        $export = match ($report) {
            'armas-presentes' => new FirearmsPresentExport($mask),
            'livro' => $this->book($request, $mask),
            'historico-proprietario' => new OwnerHistoryExport(
                (int) $request->validate(['owner' => ['bail', 'required', 'integer', 'exists:owners,id']])['owner'], $mask),
            'historico-serie' => new FirearmHistoryExport(
                Documents::normalizeSerial($request->validate(['serie' => ['required', 'string', 'max:60']])['serie']), $mask),
        };

        return $format === 'pdf'
            ? $this->pdf($export, $report === 'livro', "{$report}.pdf")
            : $this->sheet($export, $format, "{$report}.{$format}");
    }

    /** O livro grava book.printed em qualquer formato, só com o período (docs/lgpd.md). */
    private function book(Request $request, bool $mask): CustodyBookExport
    {
        $period = $request->validate([
            'de' => ['bail', 'required', 'date_format:Y-m-d'],
            'ate' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:de'],
        ]);

        activity()->causedBy($request->user())->event('book.printed')
            ->withProperties(['de' => $period['de'], 'ate' => $period['ate']])
            ->log('Livro impresso');

        $tz = config('app.timezone');

        return new CustodyBookExport(CarbonImmutable::parse($period['de'], $tz), CarbonImmutable::parse($period['ate'], $tz), $mask);
    }

    private function sheet(ReportExport $export, string $format, string $filename): Response
    {
        return response()->streamDownload(function () use ($export, $format) {
            $writer = $format === 'xlsx' ? new XlsxWriter : new CsvWriter;
            $writer->openToFile('php://output');
            $writer->addRow(Row::fromValues($export->headings()));
            foreach ($export->rows() as $row) {
                $writer->addRow(Row::fromValues($row));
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
