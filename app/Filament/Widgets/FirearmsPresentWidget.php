<?php

namespace App\Filament\Widgets;

use App\Enums\ServiceOrderStatus;
use App\Models\ServiceOrder;
use App\Support\Mask;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** Armas na oficina agora (OS abertas), a mais antiga primeiro. */
class FirearmsPresentWidget extends TableWidget
{
    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('viewAny', ServiceOrder::class);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Armas na oficina')
            ->query(ServiceOrder::query()->with('firearm')->where('status', ServiceOrderStatus::Open))
            ->defaultSort(fn ($query) => $query->orderBy('received_at')->orderBy('id'))
            ->emptyStateHeading('Nenhuma arma na oficina')
            ->columns([
                TextColumn::make('code')->label('OS'),
                TextColumn::make('received_at')->label('Entrada')->dateTime('d/m/Y H:i'),
                TextColumn::make('dias')->label('Dias')->state(fn (ServiceOrder $record) => (int) $record->received_at->diffInDays()),
                TextColumn::make('dono')->label('Dono')->state(fn (ServiceOrder $record) => $record->owner_snapshot['name'] ?? null),
                TextColumn::make('arma')->label('Arma')
                    ->state(fn (ServiceOrder $record) => "{$record->firearm->brand} {$record->firearm->model} ({$record->firearm->caliber})"),
                // Máscara antes de virar estado: o valor cru nunca chega ao HTML do viewer.
                TextColumn::make('serie')->label('Série')
                    ->state(fn (ServiceOrder $record) => Mask::forCurrentUser('serial_number', $record->firearm->serial_number)),
            ]);
    }
}
