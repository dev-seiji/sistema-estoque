<?php

namespace App\Filament\Resources\ActivityLogs;

use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Filament\Resources\ActivityLogs\Pages\ViewActivityLog;
use App\Models\User;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Spatie\Activitylog\Models\Activity;

/** Auditoria: só leitura e só o admin (ActivityPolicy). Os models já tiram do log os campos protegidos. */
class ActivityLogResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static bool $isGloballySearchable = false;

    protected static ?string $modelLabel = 'registro de auditoria';

    protected static ?string $pluralModelLabel = 'auditoria';

    protected static ?string $slug = 'auditoria';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    /** O causador continua aparecendo depois de arquivado (decisoes-arquitetura.md 4.3). */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['causer' => fn (MorphTo $morph) => $morph->constrain([User::class => fn (Builder $q) => $q->withTrashed()])]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $json = fn (string $field, string $label) => TextEntry::make($field)->label($label)->placeholder('-')->columnSpanFull()
            ->state(fn (Activity $record) => $record->{$field}?->isNotEmpty()
                ? json_encode($record->{$field}, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : null);

        return $schema
            ->columns(2)
            ->components([
                TextEntry::make('created_at')->label('Data')->dateTime('d/m/Y H:i:s'),
                TextEntry::make('event')->label('Evento')->placeholder('-'),
                TextEntry::make('description')->label('Descrição'),
                TextEntry::make('causer.name')->label('Quem')->placeholder('-'),
                TextEntry::make('subject_type')->label('Objeto')->placeholder('-')
                    ->state(fn (Activity $record) => self::subject($record)),
                $json('properties', 'Propriedades'),
                $json('attribute_changes', 'Alterações'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Data')->dateTime('d/m/Y H:i:s')->sortable(),
                TextColumn::make('event')->label('Evento')->placeholder('-')->searchable(),
                TextColumn::make('description')->label('Descrição'),
                TextColumn::make('causer.name')->label('Quem')->placeholder('-'),
                TextColumn::make('subject_type')->label('Objeto')->placeholder('-')
                    ->state(fn (Activity $record) => self::subject($record)),
            ])
            ->recordActions([
                ViewAction::make()->label('Ver'),
            ]);
    }

    /** "Owner #12": só o tipo e o id, sem carregar o objeto. */
    private static function subject(Activity $record): ?string
    {
        return $record->subject_type ? class_basename($record->subject_type).' #'.$record->subject_id : null;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListActivityLogs::route('/'),
            'view' => ViewActivityLog::route('/{record}'),
        ];
    }
}
