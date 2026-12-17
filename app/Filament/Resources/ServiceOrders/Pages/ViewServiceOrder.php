<?php

namespace App\Filament\Resources\ServiceOrders\Pages;

use App\Actions\Custody\RegisterFirearmExitAction;
use App\Actions\Custody\ReverseFirearmMovementAction;
use App\DTOs\RegisterFirearmExitData;
use App\Enums\MovementDirection;
use App\Enums\ServiceOrderStatus;
use App\Filament\Resources\ServiceOrders\ServiceOrderResource;
use App\Filament\Support\DomainGuard;
use App\Models\FirearmMovement;
use App\Models\ServiceOrder;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Tela da OS: cada ação aparece só quando a Policy permite (F3-060). */
class ViewServiceOrder extends ViewRecord
{
    protected static string $resource = ServiceOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->registerExitAction(),
            $this->dpaBaseMarkAction('in'),
            $this->dpaBaseMarkAction('out'),
            $this->dpaBaseFixedAction(),
            $this->reverseAction(duplicate: false),
            $this->reverseAction(duplicate: true),
            Action::make('editReferenceNotes')
                ->label('Editar observações')
                ->color('gray')
                ->authorize('update')
                ->fillForm(fn (ServiceOrder $record) => ['reference_notes' => $record->reference_notes])
                ->schema([Textarea::make('reference_notes')->label('Observações')->maxLength(5000)])
                ->action(function (array $data, ServiceOrder $record, Action $action) {
                    DomainGuard::run($action, fn () => $record->update(['reference_notes' => blank($data['reference_notes']) ? null : $data['reference_notes']]));
                    Notification::make()->success()->title('Observações salvas')->send();
                }),
            Action::make('newForSameOwner')
                ->label('Nova OS para o mesmo dono')
                ->color('gray')
                ->visible(fn () => ServiceOrderResource::canCreate())
                ->url(fn (ServiceOrder $record) => ServiceOrderResource::getUrl('create', ['dono' => $record->owner_id])),
            // Termos em PDF (arquitetura 5.1): só quem imprime documentos legais; o de entrega exige uma saída normal (F4-017).
            Action::make('receiptTerm')
                ->label('Termo de recebimento')
                ->color('gray')
                ->visible(fn () => auth()->user()->can('print-documents'))
                ->url(fn (ServiceOrder $record) => route('terms.receipt.pdf', $record), shouldOpenInNewTab: true),
            Action::make('deliveryTerm')
                ->label('Termo de entrega')
                ->color('gray')
                ->visible(fn (ServiceOrder $record) => auth()->user()->can('print-documents')
                    && $record->movements()->where('direction', MovementDirection::Out)->where('is_reversal', false)->exists())
                ->url(fn (ServiceOrder $record) => route('terms.delivery.pdf', $record), shouldOpenInNewTab: true),
        ];
    }

    private function registerExitAction(): Action
    {
        return Action::make('registerExit')
            ->label('Registrar saída')
            ->authorize('registerExit')
            ->schema([
                Textarea::make('service_performed')->label('Serviço realizado')->required()->maxLength(5000),
                TextInput::make('delivered_to_name')->label('Nome de quem retira')->required()->maxLength(160),
                // CPF com máscara cabe em 14; grava só os 11 dígitos.
                TextInput::make('delivered_to_document')->label('CPF de quem retira')->validationAttribute('CPF de quem retira')->required()->maxLength(14),
                TextInput::make('delivered_to_id_doc')->label('Documento de identidade (tipo e número)')->required()->maxLength(60),
                TextInput::make('return_transit_doc_number')->label('Guia de retorno (se houver)')->maxLength(40),
                DatePicker::make('return_transit_doc_valid_until')->label('Validade da guia de retorno'),
            ])
            ->action(function (array $data, ServiceOrder $record, Action $action) {
                DomainGuard::run($action, fn () => app(RegisterFirearmExitAction::class)->execute($record, new RegisterFirearmExitData(
                    servicePerformed: $data['service_performed'],
                    deliveredToName: $data['delivered_to_name'],
                    deliveredToDocument: $data['delivered_to_document'],
                    deliveredToIdDoc: $data['delivered_to_id_doc'],
                    returnTransitDocNumber: $data['return_transit_doc_number'] ?? null,
                    returnTransitDocValidUntil: filled($data['return_transit_doc_valid_until'] ?? null)
                        ? CarbonImmutable::parse($data['return_transit_doc_valid_until']) : null,
                ), auth()->user()));
                $record->refresh();
                Notification::make()->success()->title('Saída registrada')->send();
            });
    }

    /** "Lançado no DPA-BASE": entrada (in) ou saída (out), separadas (arquitetura 5.2). */
    private function dpaBaseMarkAction(string $direction): Action
    {
        $prefix = $direction === 'in' ? 'dpa_base_entry' : 'dpa_base_exit';
        $ability = $direction === 'in' ? 'markDpaBaseEntry' : 'markDpaBaseExit';

        return Action::make($ability)
            ->label($direction === 'in' ? 'Lançado no DPA-BASE (entrada)' : 'Lançado no DPA-BASE (saída)')
            ->color('gray')
            ->authorize($ability)
            ->schema([TextInput::make('protocol')->label('Protocolo (opcional)')->maxLength(60)])
            ->action(function (array $data, ServiceOrder $record, Action $action) use ($prefix, $direction, $ability) {
                DomainGuard::run($action, fn () => DB::transaction(function () use ($data, $record, $prefix, $direction, $ability) {
                    $record = self::lockAndRecheck($record, $ability);
                    $record->update([
                        "{$prefix}_at" => now(),
                        "{$prefix}_by" => auth()->id(),
                        "{$prefix}_protocol" => blank($data['protocol'] ?? null) ? null : trim($data['protocol']),
                    ]);
                    activity()->causedBy(auth()->user())->performedOn($record)->event('custody.dpa_base_marked')
                        ->withProperties(['service_order_id' => $record->id, 'code' => $record->code, 'direction' => $direction])
                        ->log('Lançado no DPA-BASE');
                }));
                $record->refresh();
                Notification::make()->success()->title('Lançamento no DPA-BASE registrado')->send();
            });
    }

    private function dpaBaseFixedAction(): Action
    {
        return Action::make('markDpaBaseFixed')
            ->label('Corrigido no DPA-BASE')
            ->color('gray')
            ->authorize('markDpaBaseFixed')
            ->requiresConfirmation()
            ->action(function (ServiceOrder $record, Action $action) {
                DomainGuard::run($action, fn () => DB::transaction(function () use ($record) {
                    $record = self::lockAndRecheck($record, 'markDpaBaseFixed');
                    $record->update(['dpa_base_fix_pending' => false]);
                    activity()->causedBy(auth()->user())->performedOn($record)->event('custody.dpa_base_fixed')
                        ->withProperties(['service_order_id' => $record->id, 'code' => $record->code])
                        ->log('Corrigido no DPA-BASE');
                }));
                $record->refresh();
                Notification::make()->success()->title('Correção no DPA-BASE registrada')->send();
            });
    }

    /** Trava a OS e repete a regra da Policy: se outra tela mudou a OS (estorno, clique duplo), recusa com aviso. */
    private static function lockAndRecheck(ServiceOrder $record, string $ability): ServiceOrder
    {
        $locked = ServiceOrder::whereKey($record->id)->lockForUpdate()->firstOrFail();

        if (! auth()->user()->can($ability, $locked)) {
            throw ValidationException::withMessages(['record' => 'A OS mudou enquanto a tela estava aberta. Recarregue a página e confira.']);
        }

        return $locked;
    }

    private static function lastMovement(ServiceOrder $record): ?FirearmMovement
    {
        return $record->movements()->where('is_reversal', false)->latest('id')->first();
    }

    /** Estorna o último movimento desta OS; a Action recusa se não for o último da arma (arquitetura 3.4). */
    private function reverseAction(bool $duplicate): Action
    {
        return Action::make($duplicate ? 'reverseAndDuplicate' : 'reverse')
            ->label($duplicate ? 'Estornar e Duplicar' : 'Estornar')
            ->color('danger')
            ->outlined()
            ->authorize('reverse')
            // Só quando o último movimento da arma é desta OS e não é estorno (F3-060); duplicar, só na entrada errada (OS aberta).
            ->visible(fn (ServiceOrder $record) => (! $duplicate || $record->status === ServiceOrderStatus::Open)
                && FirearmMovement::where('firearm_id', $record->firearm_id)->latest('id')->first()?->is(self::lastMovement($record)))
            // Fixa o movimento ao abrir o modal: se outro entrar antes da confirmação, a Action recusa (não é mais o último).
            ->fillForm(fn (ServiceOrder $record) => ['movement_id' => self::lastMovement($record)?->id])
            ->modalDescription(fn (ServiceOrder $record) => self::lastMovement($record)?->direction === MovementDirection::Out
                ? 'Estorno da saída: a arma volta para a oficina e a OS reabre.'
                : 'Estorno da entrada: a OS fica estornada e a arma sai da oficina.')
            ->schema([
                Hidden::make('movement_id'),
                Textarea::make('reason')->label('Motivo do estorno (mínimo 10 caracteres)')->required()->maxLength(5000),
            ])
            ->action(function (array $data, ServiceOrder $record, Action $action) use ($duplicate) {
                DomainGuard::run($action, fn () => app(ReverseFirearmMovementAction::class)->execute(
                    $record->movements()->where('is_reversal', false)->findOrFail((int) $data['movement_id']), $data['reason'], auth()->user(),
                ));
                $record->refresh();
                Notification::make()->success()->title('Movimento estornado')->send();

                if ($duplicate) {
                    $action->redirect(ServiceOrderResource::getUrl('create', ['duplicar' => $record->id]));
                }
            });
    }
}
