<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\MovementsChartWidget;
use App\Filament\Widgets\MovementsStatsWidget;
use App\Policies\Roles;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/** Entradas e saídas do livro ao longo do tempo: só números agregados, sem dado pessoal, então os 3 papéis veem. */
class Movements extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?string $navigationLabel = 'Movimentação';

    protected static ?string $title = 'Movimentação';

    protected static ?string $slug = 'movimentacao';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && Roles::any($user);
    }

    protected function getHeaderWidgets(): array
    {
        return [MovementsStatsWidget::class, MovementsChartWidget::class];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }
}
