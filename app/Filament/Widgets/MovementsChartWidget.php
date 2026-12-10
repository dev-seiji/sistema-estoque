<?php

namespace App\Filament\Widgets;

use App\Policies\Roles;
use App\Support\MovementCounts;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;

/** Gráfico de entradas e saídas do livro (só na página Movimentação). */
class MovementsChartWidget extends ChartWidget
{
    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = null;

    protected ?string $heading = 'Entradas e saídas';

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '320px';

    public ?string $filter = '30d';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && Roles::any($user);
    }

    protected function getFilters(): ?array
    {
        return ['7d' => 'Últimos 7 dias', '30d' => 'Últimos 30 dias', '12m' => 'Últimos 12 meses'];
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $today = CarbonImmutable::today();
        $series = match ($this->filter) {
            '7d' => MovementCounts::series('day', $today->subDays(6), $today->addDay()),
            '12m' => MovementCounts::series('month', $today->startOfMonth()->subMonths(11), $today->startOfMonth()->addMonth()),
            default => MovementCounts::series('day', $today->subDays(29), $today->addDay()),
        };

        return [
            'datasets' => [
                $this->dataset('Entradas', array_column($series, 'in'), '34, 197, 94'),   // verde (success)
                $this->dataset('Saídas', array_column($series, 'out'), '239, 68, 68'),    // vermelho (danger)
            ],
            'labels' => array_map(fn (array $p) => $this->filter === '12m'
                ? ucfirst($p['date']->locale('pt_BR')->translatedFormat('M/y'))
                : $p['date']->format('d/m'), array_values($series)),
        ];
    }

    /** @param list<int> $data */
    private function dataset(string $label, array $data, string $rgb): array
    {
        return [
            'label' => $label,
            'data' => $data,
            'borderColor' => "rgb({$rgb})",
            'backgroundColor' => "rgba({$rgb}, 0.15)",
            'fill' => true,
            'tension' => 0.3,
        ];
    }

    protected function getOptions(): array
    {
        return [
            'interaction' => ['mode' => 'index', 'intersect' => false],
            'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]],
        ];
    }
}
