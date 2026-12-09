<?php

namespace App\Filament\Resources;

use App\Filament\Support\DomainGuard;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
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
                ->using(fn (Model $record, DeleteAction $action) => self::run($action, function () use ($record) {
                    // O soft delete só grava deleted_at e updated_at: o autor vai antes, na mesma transação.
                    $record->newQuery()->whereKey($record->getKey())->update(['updated_by' => auth()->id()]);

                    return $record->delete();
                })),
            RestoreAction::make()
                ->label('Restaurar')
                ->modalHeading('Restaurar cadastro')
                ->modalSubmitActionLabel('Restaurar')
                ->successNotificationTitle('Cadastro restaurado')
                ->using(fn (Model $record, RestoreAction $action) => self::run($action, function () use ($record) {
                    $record->updated_by = auth()->id();

                    return $record->restore();
                })),
        ];
    }

    /** Corrida com outra tela: CHECK (23514) ou UNIQUE (23505) do banco vira aviso, não erro 500. */
    private static function run(Action $action, callable $callback): mixed
    {
        return DomainGuard::run($action, function () use ($callback) {
            try {
                // Transação: no PostgreSQL o erro do banco não pode abortar a transação de fora.
                return DB::transaction($callback);
            } catch (QueryException $e) {
                throw match ($e->getCode()) {
                    '23505' => ValidationException::withMessages(['record' => 'Já existe um cadastro ativo com os mesmos dados. Arquive ou corrija o outro antes de restaurar.']),
                    '23514' => ValidationException::withMessages(['record' => 'O cadastro mudou enquanto você confirmava (por exemplo, a arma entrou na oficina). Atualize a página e confira.']),
                    default => $e,
                };
            }
        });
    }
}
