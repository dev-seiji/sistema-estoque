<?php

namespace App\Http\Controllers;

use App\Enums\MovementDirection;
use App\Enums\ServiceOrderStatus;
use App\Models\ServiceOrder;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Gate;

/** Termos de recebimento e de entrega: HTML A4 para imprimir no navegador ou PDF (decisoes-arquitetura.md 5.1). */
class TermController extends Controller
{
    public function receipt(ServiceOrder $order, bool $pdf = false)
    {
        Gate::authorize('print-documents');

        // OS reversed tem um só estorno: o da entrada.
        $reason = $order->status === ServiceOrderStatus::Reversed
            ? $order->movements()->where('is_reversal', true)->value('reversal_reason')
            : null;

        return $this->output('receipt-term', $order, $pdf, 'Termo de recebimento impresso', [
            'reversalReason' => $reason,
            'operatorName' => $order->creator?->name,
        ]);
    }

    public function delivery(ServiceOrder $order, bool $pdf = false)
    {
        Gate::authorize('print-documents');

        // F4-017: o estorno da saída limpa delivered_* na OS; os dados vêm do movimento out normal, que é imutável.
        $exit = $order->movements()->where('direction', MovementDirection::Out)->where('is_reversal', false)->latest('id')->first();
        abort_if($exit === null, 404);

        // F4-018: OS com saída nunca chega a reversed (depois do estorno da saída a entrada não é mais o último movimento),
        // então basta ver se a saída mostrada foi estornada.
        return $this->output('delivery-term', $order, $pdf, 'Termo de entrega impresso', [
            'reversalReason' => $exit->reversal?->reversal_reason,
            'exit' => $exit,
            'delivery' => $exit->delivery_snapshot,
            'operatorName' => User::withTrashed()->find($exit->delivery_snapshot['delivered_by'] ?? null)?->name,
        ]);
    }

    private function output(string $view, ServiceOrder $order, bool $pdf, string $description, array $data)
    {
        // Toda impressão e reimpressão; só id e código (docs/lgpd.md).
        activity()->causedBy(auth()->user())->performedOn($order)->event('term.printed')
            ->withProperties(['service_order_id' => $order->id, 'code' => $order->code])
            ->log($description);

        $data += ['order' => $order, 'pdf' => $pdf];

        if (! $pdf) {
            return view("terms.{$view}", $data);
        }

        return Pdf::loadView("terms.{$view}", $data)->setPaper('a4')->stream("{$view}-{$order->code}.pdf");
    }
}
