<?php

namespace App\Filament\Resources\Firearms;

use App\Enums\FirearmType;
use App\Enums\RegistrySystem;
use App\Filament\Resources\ArchiveActions;
use App\Filament\Resources\Firearms\Pages\EditFirearm;
use App\Filament\Resources\Firearms\Pages\ListFirearms;
use App\Filament\Resources\Firearms\Pages\ViewFirearm;
use App\Models\Firearm;
use App\Support\Documents;
use App\Support\Mask;
use BackedEnum;
use Closure;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/** A arma nasce na entrada da OS; aqui só lista, vê, corrige a ficha (D13), arquiva e restaura. */
class FirearmResource extends Resource
{
    protected static ?string $model = Firearm::class;

    protected static bool $isGloballySearchable = false;

    protected static ?string $modelLabel = 'arma';

    protected static ?string $pluralModelLabel = 'armas';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Select::make('type')->label('Tipo')->options(FirearmType::class)->required(),
                TextInput::make('brand')->label('Marca')->trim()->required()->maxLength(60),
                TextInput::make('model')->label('Modelo')->trim()->required()->maxLength(60),
                TextInput::make('caliber')->label('Calibre')->trim()->required()->maxLength(30),
                TextInput::make('serial_number')->label('Número de série')->required()->maxLength(40)
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail) {
                        if (! Documents::isValidSerial(Documents::normalizeSerial((string) $value))) {
                            $fail('A série aceita só letras, números, ponto, barra e hífen, com ao menos uma letra ou número.');
                        }
                    }),
                Select::make('registry_system')->label('Sistema do registro')->options(RegistrySystem::class)->required(),
                TextInput::make('registry_number')->label('Número do registro')->trim()->required()->maxLength(40),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $masked = fn (string $field, string $label) => TextEntry::make($field)->label($label)
            ->state(fn (Firearm $record) => Mask::forCurrentUser($field, $record->{$field}));

        return $schema
            ->columns(2)
            ->components([
                TextEntry::make('owner.name')->label('Proprietário')->placeholder('-'),
                TextEntry::make('type')->label('Tipo'),
                TextEntry::make('brand')->label('Marca'),
                TextEntry::make('model')->label('Modelo'),
                TextEntry::make('caliber')->label('Calibre'),
                $masked('serial_number', 'Número de série'),
                TextEntry::make('registry_system')->label('Sistema do registro'),
                $masked('registry_number', 'Número do registro'),
                TextEntry::make('open_service_order_id')->label('Na oficina')
                    ->state(fn (Firearm $record) => $record->open_service_order_id ? 'Sim' : 'Não'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            // viewer: avisa que série e documento só são achados pelo valor inteiro (D20; revisão do agy do QA, item a9).
            ->searchPlaceholder(fn () => Mask::active() ? 'Buscar (série e CPF/CNPJ: digite inteiros)' : null)
            ->splitSearchTerms(false)
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['owner' => fn ($q) => $q->withTrashed()]))
            ->columns([
                TextColumn::make('type')->label('Tipo'),
                TextColumn::make('brand')->label('Marca')->sortable()
                    ->searchable(query: fn (Builder $query, string $search) => $query->where('brand', 'ilike', '%'.Documents::escapeLike(trim($search)).'%')),
                TextColumn::make('model')->label('Modelo')
                    ->searchable(query: fn (Builder $query, string $search) => $query->where('model', 'ilike', '%'.Documents::escapeLike(trim($search)).'%')),
                TextColumn::make('caliber')->label('Calibre'),
                TextColumn::make('serial_number')->label('Série')
                    ->state(fn (Firearm $record) => Mask::forCurrentUser('serial_number', $record->serial_number))
                    // viewer: só busca exata, senão a busca parcial reconstrói a série mascarada (QA B1).
                    ->searchable(query: fn (Builder $query, string $search) => Mask::active()
                        ? $query->where('serial_number', Documents::normalizeSerial($search))
                        : $query->where('serial_number', 'like', '%'.Documents::escapeLike(Documents::normalizeSerial($search)).'%')),
                TextColumn::make('owner.name')->label('Proprietário')
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('owner', fn (Builder $q) => $q->withTrashed()->where('name', 'ilike', '%'.Documents::escapeLike(trim($search)).'%'))),
                IconColumn::make('open_service_order_id')->label('Na oficina')->boolean()
                    ->state(fn (Firearm $record) => $record->open_service_order_id !== null),
            ])
            ->filters([
                Filter::make('present')->label('Na oficina agora')->toggle()
                    ->query(fn (Builder $query) => $query->whereNotNull('open_service_order_id')),
                TrashedFilter::make()->label('Arquivadas'),
            ])
            ->recordActions([
                ViewAction::make()->label('Ver'),
                EditAction::make()->label('Editar'),
                ...ArchiveActions::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFirearms::route('/'),
            'view' => ViewFirearm::route('/{record}'),
            'edit' => EditFirearm::route('/{record}/edit'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }
}
