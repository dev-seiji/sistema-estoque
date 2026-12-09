<?php

namespace App\Filament\Resources;

use App\Filament\Support\DomainGuard;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Arquivar e Restaurar (D13, D15): um registro por vez, a Policy decide quem vê, erro de negócio vira aviso. */
final class ArchiveActions
{
    /** @return array{DeleteAction, RestoreAction} */
    public static function make(): array
    {
        return [
            DeleteAction::make()
                ->label('Arquivar')
                ->modalHeading('Arquivar cadastro')
                ->modalSubmitActionLabel('Arquivar')
                ->successNotificationTitle('Cadastro arquivado')
                ->using(fn (Model $record, DeleteAction $action) => DomainGuard::run($action, fn () => $record->delete())),
            RestoreAction::make()
                ->label('Restaurar')
                ->modalHeading('Restaurar cadastro')
                ->modalSubmitActionLabel('Restaurar')
                ->successNotificationTitle('Cadastro restaurado')
                ->using(fn (Model $record, RestoreAction $action) => DomainGuard::run($action, function () use ($record) {
                    try {
                        // Transação: no PostgreSQL o erro 23505 não pode abortar a transação de fora.
                        return DB::transaction(fn () => $record->restore());
                    } catch (UniqueConstraintViolationException) {
                        throw ValidationException::withMessages(['record' => 'Já existe um cadastro ativo com os mesmos dados. Arquive ou corrija o outro antes de restaurar.']);
                    }
                })),
        ];
    }
}
