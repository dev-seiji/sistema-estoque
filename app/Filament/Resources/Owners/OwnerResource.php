<?php

namespace App\Filament\Resources\Owners;

use App\Enums\OwnerDocumentType;
use App\Filament\Resources\ArchiveActions;
use App\Filament\Resources\Owners\Pages\CreateOwner;
use App\Filament\Resources\Owners\Pages\EditOwner;
use App\Filament\Resources\Owners\Pages\ListOwners;
use App\Filament\Resources\Owners\Pages\ViewOwner;
use App\Models\Owner;
use App\Policies\Roles;
use App\Rules\CpfCnpj;
use App\Support\Documents;
use App\Support\Mask;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Validation\Rules\Unique;

class OwnerResource extends Resource
{
    protected static ?string $model = Owner::class;

    protected static bool $isGloballySearchable = false;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $modelLabel = 'proprietário';

    protected static ?string $pluralModelLabel = 'proprietários';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    public static function form(Schema $schema): Schema
    {
        $isCnpj = fn (Get $get): bool => $get->enum('document_type', OwnerDocumentType::class) === OwnerDocumentType::Cnpj;

        return $schema
            ->components([
                Section::make('Identificação')->columns(2)->schema([
                    Select::make('document_type')->label('Tipo')->options(OwnerDocumentType::class)->required()->live(),
                    // Aceita máscara colada; salva só os dígitos.
                    TextInput::make('document')->label('CPF/CNPJ (só números)')->required()->maxLength(14)
                        ->stripCharacters(['.', '/', '-', ' '])
                        ->rule(new CpfCnpj)
                        ->rule(fn (Get $get) => 'size:'.($isCnpj($get) ? 14 : 11))
                        ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->whereNull('deleted_at')),
                    TextInput::make('name')->label('Nome ou razão social')->required()->maxLength(160)->columnSpanFull(),
                    TextInput::make('responsible_name')->label('Nome do responsável')->maxLength(160)
                        ->visible($isCnpj)->required($isCnpj),
                    TextInput::make('responsible_cpf')->label('CPF do responsável (só números)')->maxLength(11)
                        ->stripCharacters(['.', '-', ' '])->rule(new CpfCnpj)->rule('size:11')
                        ->visible($isCnpj)->required($isCnpj),
                ]),
                Section::make('Contato e endereço')->columns(2)->schema([
                    TextInput::make('phone')->label('Telefone')->tel()->maxLength(30)->stripCharacters(['(', ')', '-', ' ', '.', '+']),
                    TextInput::make('email')->label('E-mail')->email()->maxLength(160),
                    TextInput::make('address_street')->label('Rua')->maxLength(180),
                    TextInput::make('address_number')->label('Número')->maxLength(30),
                    TextInput::make('address_complement')->label('Complemento')->maxLength(100),
                    TextInput::make('address_district')->label('Bairro')->maxLength(100),
                    TextInput::make('address_city')->label('Cidade')->maxLength(100),
                    TextInput::make('address_state')->label('UF')->maxLength(2),
                    TextInput::make('zip_code')->label('CEP (só números)')->maxLength(8)->stripCharacters(['.', '-', ' ']),
                ]),
                Textarea::make('notes')->label('Observações')->maxLength(5000)->columnSpanFull(),
                Toggle::make('is_active')->label('Ativo')->default(true)->visible(fn () => Roles::admin(auth()->user())),
            ]);
    }

    /** CPF não tem responsável (chk_owners_responsible); o campo escondido não volta no formulário. */
    public static function normalize(array $data): array
    {
        if (in_array($data['document_type'] ?? null, [OwnerDocumentType::Cpf, 'cpf'], true)) {
            $data['responsible_name'] = null;
            $data['responsible_cpf'] = null;
        }

        return $data;
    }

    public static function infolist(Schema $schema): Schema
    {
        $masked = fn (string $field, string $label) => TextEntry::make($field)->label($label)->placeholder('-')
            ->state(fn (Owner $record) => Mask::forCurrentUser($field, $record->{$field}));

        return $schema
            ->components([
                Section::make('Identificação')->columns(2)->schema([
                    TextEntry::make('name')->label('Nome ou razão social'),
                    TextEntry::make('document_type')->label('Tipo'),
                    $masked('document', 'CPF/CNPJ'),
                    TextEntry::make('responsible_name')->label('Responsável')->placeholder('-'),
                    $masked('responsible_cpf', 'CPF do responsável'),
                    IconEntry::make('is_active')->label('Ativo')->boolean(),
                ]),
                Section::make('Contato e endereço')->columns(2)->schema([
                    $masked('phone', 'Telefone'),
                    $masked('email', 'E-mail'),
                    $masked('address_street', 'Rua'),
                    $masked('address_number', 'Número'),
                    $masked('address_complement', 'Complemento'),
                    $masked('address_district', 'Bairro'),
                    $masked('address_city', 'Cidade'),
                    $masked('address_state', 'UF'),
                    $masked('zip_code', 'CEP'),
                ]),
                TextEntry::make('notes')->label('Observações')->placeholder('-')->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->splitSearchTerms(false)
            ->columns([
                TextColumn::make('name')->label('Nome')->sortable()
                    ->searchable(query: fn (Builder $query, string $search) => $query->where('name', 'ilike', "%{$search}%")),
                TextColumn::make('document_type')->label('Tipo'),
                TextColumn::make('document')->label('CPF/CNPJ')
                    ->state(fn (Owner $record) => Mask::forCurrentUser('document', $record->document))
                    ->searchable(query: fn (Builder $query, string $search) => self::whereDigits($query, 'document', $search)),
                TextColumn::make('phone')->label('Telefone')->placeholder('-')
                    ->state(fn (Owner $record) => Mask::forCurrentUser('phone', $record->phone))
                    ->searchable(query: fn (Builder $query, string $search) => self::whereDigits($query, 'phone', $search)),
                IconColumn::make('is_active')->label('Ativo')->boolean(),
            ])
            ->filters([
                TrashedFilter::make()->label('Arquivados'),
            ])
            ->recordActions([
                ViewAction::make()->label('Ver'),
                EditAction::make()->label('Editar'),
                ...ArchiveActions::make(),
            ]);
    }

    /** CPF/CNPJ e telefone ficam só com dígitos no banco: a busca ignora a máscara digitada. */
    private static function whereDigits(Builder $query, string $column, string $search): Builder
    {
        $digits = Documents::digits($search);

        return $digits === '' ? $query->whereRaw('false') : $query->where($column, 'like', "%{$digits}%");
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOwners::route('/'),
            'create' => CreateOwner::route('/create'),
            'view' => ViewOwner::route('/{record}'),
            'edit' => EditOwner::route('/{record}/edit'),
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
