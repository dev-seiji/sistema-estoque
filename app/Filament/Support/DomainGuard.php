<?php

namespace App\Filament\Support;

use App\Exceptions\DomainException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/** Erro de negócio vira aviso na tela e interrompe a ação, nunca erro 500 (decisoes-arquitetura.md 7.4). */
final class DomainGuard
{
    public static function run(Action $action, callable $callback): mixed
    {
        try {
            return $callback();
        } catch (DomainException $e) {
            self::notify($e->getMessage());
        } catch (ValidationException $e) {
            self::notify(implode("\n", Arr::flatten($e->errors())));
        }

        // Desfaz a transação externa do painel, se um dia ela for ligada.
        $action->halt(shouldRollBackDatabaseTransaction: true);

        return null;
    }

    private static function notify(string $message): void
    {
        Notification::make()->danger()->title('Não foi possível concluir')->body($message)->persistent()->send();
    }
}
