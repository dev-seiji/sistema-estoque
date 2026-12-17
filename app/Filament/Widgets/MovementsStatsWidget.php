<?php

namespace App\Filament\Widgets;

use App\Policies\Roles;
use App\Support\MovementCounts;
use Carbon\CarbonImmutable;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Cartões dos últimos 30 dias, comparados com os 30 dias anteriores (só na página Movimentação). */
class MovementsStatsWidget extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = null;

    protected ?string $description = 'Últimos 30 dias';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && Roles::any($user);
    }

    protected function getStats(): array
    {
        $start = CarbonImmutable::today()->subDays(29);
        $current = MovementCounts::series('day', $start, $start->addDays(30));
        $previous = MovementCounts::series('day', $start->subDays(30), $start);

        $top = collect($current)->sortByDesc(fn (array $d) => $d['in'] + $d['out'])->first();
        $topTotal = $top['in'] + $top['out'];

        return [
            $this->compare('Entradas no período', array_sum(array_column($current, 'in')), array_sum(array_column($previous, 'in'))),
            $this->compare('Saídas no período', array_sum(array_column($current, 'out')), array_sum(array_column($previous, 'out'))),
            $topTotal === 0
                ? Stat::make('Dia com mais movimento', '—')->description('Nenhum movimento no período')
                : Stat::make('Dia com mais movimento', $top['date']->format('d/m/Y'))
                    ->description("{$topTotal} movimento(s): {$top['in']} entrada(s), {$top['out']} saída(s)"),
        ];
    }

    private function compare(string $label, int $now, int $before): Stat
    {
        $stat = Stat::make($label, $now);

        if ($now === $before) {
            return $stat->description('Igual aos 30 dias anteriores')->descriptionIcon(Heroicon::Minus)->color('gray');
        }
        $pct = $before === 0 ? 0 : (int) round(($now - $before) / $before * 100);
        $text = match (true) {
            $before === 0 => "+{$now}",
            $pct === 0 => $now > $before ? '+<1%' : '-<1%', // round daria "+0%" com seta para baixo
            default => sprintf('%+d%%', $pct),
        };

        return $stat->description("{$text} vs 30 dias anteriores")
            ->descriptionIcon($now > $before ? Heroicon::ArrowTrendingUp : Heroicon::ArrowTrendingDown)
            ->color($now > $before ? 'success' : 'danger');
    }
}
