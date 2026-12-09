<?php

namespace App\Filament\Resources\Owners\Pages;

use App\Enums\ServiceOrderStatus;
use App\Filament\Resources\ArchiveActions;
use App\Filament\Resources\Owners\OwnerResource;
use App\Filament\Support\DomainGuard;
use App\Models\Owner;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ViewOwner extends ViewRecord
{
    protected static string $resource = OwnerResource::class;

    /** Os 9 campos que "Apagar contato" zera (docs/lgpd.md). */
    private const CONTACT = ['phone', 'email', 'address_street', 'address_number', 'address_complement',
        'address_district', 'address_city', 'address_state', 'zip_code'];

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->label('Editar'),
            Action::make('eraseContact')
                ->label('Apagar contato')
                ->color('danger')
                ->authorize('eraseContact')
                ->visible(fn (Owner $record) => collect(self::CONTACT)->contains(fn (string $field) => $record->{$field} !== null))
                ->requiresConfirmation()
                ->modalDescription('Apaga telefone, e-mail e endereço a pedido do titular (LGPD). Não dá para desfazer.')
                ->action(function (Owner $record, Action $action) {
                    DomainGuard::run($action, fn () => DB::transaction(function () use ($record) {
                        // Trava o dono e revalida: uma entrada concorrente não pode abrir OS no meio.
                        $locked = Owner::whereKey($record->id)->lockForUpdate()->first();
                        if ($locked === null || $locked->serviceOrders()->where('status', ServiceOrderStatus::Open)->exists()) {
                            throw ValidationException::withMessages(['record' => 'O proprietário foi arquivado ou tem OS aberta: o contato não pode ser apagado agora.']);
                        }

                        // Sem o log "updated": o activity_log guarda só o evento e o id, nunca os valores antigos.
                        activity()->withoutLogging(fn () => $locked->update([
                            ...array_fill_keys(self::CONTACT, null), 'updated_by' => auth()->id(),
                        ]));
                        activity()->causedBy(auth()->user())->performedOn($locked)->event('owner.contact_erased')
                            ->withProperties(['owner_id' => $locked->id])->log('Contato do proprietário apagado');
                    }));
                    $record->refresh();
                })
                ->successNotificationTitle('Contato apagado'),
            ...ArchiveActions::make(),
        ];
    }
}
