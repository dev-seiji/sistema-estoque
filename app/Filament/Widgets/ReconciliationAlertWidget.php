<?php

namespace App\Filament\Widgets;

use App\Models\FirearmReconciliation;
use App\Policies\Roles;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Alerta da conciliação diária (arquitetura 3.5): só o admin (matriz 4.1, F3-063). */
class ReconciliationAlertWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 0;

    // A conciliação roda uma vez por dia: não precisa consultar o banco a cada 5 s.
    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && Roles::admin($user);
    }

    protected function getStats(): array
    {
        $last = FirearmReconciliation::query()->latest('ran_at')->latest('id')->first();

        [$value, $color] = match (true) {
            // Divergência primeiro: a da sexta não pode sumir atrás do aviso de 48 h na segunda.
            $last?->status === 'mismatch_detected' => ["{$last->discrepancies_found} divergência(s) na última conciliação", 'danger'],
            $last === null || $last->ran_at->lt(now()->subHours(48)) => ['Sem conciliação nas últimas 48 h', 'danger'],
            default => ['Custódia conferida, sem divergência', 'success'],
        };

        return [
            Stat::make('Conciliação diária', $value)
                ->color($color)
                ->description($last ? 'Última: '.$last->ran_at->timezone(config('app.timezone'))->format('d/m/Y H:i') : 'Nenhuma conciliação registrada'),
        ];
    }
}
