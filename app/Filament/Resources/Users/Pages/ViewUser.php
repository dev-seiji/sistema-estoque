<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\ArchiveActions;
use App\Filament\Resources\Users\UserResource;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewUser extends ViewRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->label('Editar'),
            // Quem perdeu o celular volta a cadastrar o app no próximo login; a página é só do admin.
            Action::make('reset2fa')->label('Desligar verificação em dois passos')->color('warning')
                ->visible(fn (): bool => filled($this->getRecord()->app_authentication_secret) && ! $this->getRecord()->is(auth()->user()))
                ->requiresConfirmation()->modalDescription('A pessoa terá de cadastrar o app autenticador de novo no próximo login.')
                ->action(function (): void {
                    // Sem passar pelo log do model: ele guardaria só que a coluna mudou, não quem pediu.
                    $this->getRecord()->forceFill(['app_authentication_secret' => null, 'app_authentication_recovery_codes' => null])->saveQuietly();
                    activity()->causedBy(auth()->user())->performedOn($this->getRecord())->event('user.2fa_reset')
                        ->withProperties(['user_id' => $this->getRecord()->id])->log('Verificação em dois passos desligada');
                }),
            ...ArchiveActions::make(),
        ];
    }
}
