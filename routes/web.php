<?php

use App\Http\Controllers\ReportExportController;
use App\Http\Controllers\TermController;
use Illuminate\Support\Facades\Route;

// O sistema é só o painel: o endereço puro (http://<IP>:8080) leva direto a ele.
Route::redirect('/', '/admin');

// Documentos fora do painel (decisoes-arquitetura.md 5.1 e 5.4). Permissão: Gates em AppServiceProvider.
Route::middleware(['auth', 'auth.session', 'active'])->group(function () {
    Route::get('os/{order}/termo-recebimento', [TermController::class, 'receipt'])->where('order', '[1-9][0-9]{0,17}')->name('terms.receipt');
    Route::get('os/{order}/termo-recebimento.pdf', [TermController::class, 'receipt'])->defaults('pdf', true)->where('order', '[1-9][0-9]{0,17}')->name('terms.receipt.pdf');
    Route::get('os/{order}/termo-entrega', [TermController::class, 'delivery'])->where('order', '[1-9][0-9]{0,17}')->name('terms.delivery');
    Route::get('os/{order}/termo-entrega.pdf', [TermController::class, 'delivery'])->defaults('pdf', true)->where('order', '[1-9][0-9]{0,17}')->name('terms.delivery.pdf');

    // {report}: armas-presentes | livro | historico-proprietario | historico-serie; {format}: csv | xlsx | pdf.
    Route::get('relatorios/{report}.{format}', [ReportExportController::class, 'export'])
        ->whereIn('report', ['armas-presentes', 'livro', 'historico-proprietario', 'historico-serie'])
        ->whereIn('format', ['csv', 'xlsx', 'pdf'])
        ->name('reports.export');
});
