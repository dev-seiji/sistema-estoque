<?php

namespace App\Filament\Widgets;

use App\Enums\ServiceOrderStatus;
use App\Models\ServiceOrder;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/** Pendências no DPA-BASE (arquitetura 5.2), a mais antiga primeiro: não lançar pode levar ao descredenciamento. */
class DpaBasePendingWidget extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('viewAny', ServiceOrder::class);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Pendente no DPA-BASE')
            ->query(ServiceOrder::query()->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => $q->where('status', '<>', ServiceOrderStatus::Reversed)->whereNull('dpa_base_entry_at'))
                ->orWhere(fn (Builder $q) => $q->where('status', ServiceOrderStatus::Delivered)->whereNull('dpa_base_exit_at'))
                ->orWhere('dpa_base_fix_pending', true)))
            ->defaultSort(fn ($query) => $query->orderBy('received_at')->orderBy('id'))
            ->emptyStateHeading('Nada pendente no DPA-BASE')
            ->columns([
                TextColumn::make('code')->label('OS'),
                TextColumn::make('pendencia')->label('Pendência')->badge()->color('warning')->state(fn (ServiceOrder $record) => self::pendencias($record)),
                TextColumn::make('received_at')->label('Entrada')->dateTime('d/m/Y H:i'),
                TextColumn::make('delivered_at')->label('Saída')->dateTime('d/m/Y H:i'),
                TextColumn::make('dono')->label('Dono')->state(fn (ServiceOrder $record) => $record->owner_snapshot['name'] ?? null),
            ]);
    }

    /** Uma OS pode ter mais de uma pendência (ex.: entregue sem lançar entrada nem saída). */
    public static function pendencias(ServiceOrder $order): array
    {
        return array_keys(array_filter([
            'Entrada' => $order->status !== ServiceOrderStatus::Reversed && $order->dpa_base_entry_at === null,
            'Saída' => $order->status === ServiceOrderStatus::Delivered && $order->dpa_base_exit_at === null,
            'Correção' => $order->dpa_base_fix_pending,
        ]));
    }
}
