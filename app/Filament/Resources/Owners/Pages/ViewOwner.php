<?php

namespace App\Filament\Resources\Owners\Pages;

use App\Filament\Resources\ArchiveActions;
use App\Filament\Resources\Owners\OwnerResource;
use App\Models\Owner;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewOwner extends ViewRecord
{
    protected static string $resource = OwnerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->label('Editar'),
            Action::make('eraseContact')
                ->label('Apagar contato')
                ->color('danger')
                ->authorize('eraseContact')
                ->requiresConfirmation()
                ->modalDescription('Apaga telefone, e-mail e endereço a pedido do titular (LGPD). Não dá para desfazer.')
                ->action(function (Owner $record) {
                    // Sem o log "updated": o activity_log guarda só o evento e o id, nunca os valores antigos.
                    activity()->withoutLogging(fn () => $record->update([
                        'phone' => null, 'email' => null, 'address_street' => null, 'address_number' => null,
                        'address_complement' => null, 'address_district' => null, 'address_city' => null,
                        'address_state' => null, 'zip_code' => null, 'updated_by' => auth()->id(),
                    ]));
                    activity()->causedBy(auth()->user())->performedOn($record)->event('owner.contact_erased')
                        ->withProperties(['owner_id' => $record->id])->log('Contato do proprietário apagado');
                })
                ->successNotificationTitle('Contato apagado'),
            ...ArchiveActions::make(),
        ];
    }
}
