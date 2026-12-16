<?php

namespace App\Filament\Resources\ServiceOrders;

use App\Enums\FirearmType;
use App\Enums\MovementDirection;
use App\Enums\OwnerDocumentType;
use App\Enums\RegistrySystem;
use App\Enums\ServiceOrderStatus;
use App\Enums\TransitDocType;
use App\Filament\Resources\ServiceOrders\Pages\CreateServiceOrder;
use App\Filament\Resources\ServiceOrders\Pages\ListServiceOrders;
use App\Filament\Resources\ServiceOrders\Pages\ViewServiceOrder;
use App\Models\FirearmMovement;
use App\Models\Owner;
use App\Models\ServiceOrder;
use App\Rules\CpfCnpj;
use App\Support\Documents;
use App\Support\Mask;
use BackedEnum;
use Closure;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ServiceOrderResource extends Resource
{
    protected static ?string $model = ServiceOrder::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $modelLabel = 'ordem de serviço';

    protected static ?string $pluralModelLabel = 'ordens de serviço';

    protected static ?string $recordTitleAttribute = 'code';

    protected static bool $isGloballySearchable = false;

    /** Formulário de entrada (só admin e operator chegam aqui: a Policy barra o viewer). */
    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Proprietário')->schema([
                    Select::make('owner_id')
                        ->label('Proprietário')
                        ->required()
                        ->searchable()
                        ->getSearchResultsUsing(fn (string $search) => self::searchOwners($search))
                        // Valor adulterado (não inteiro) não chega ao banco: sem rótulo, a validação "in" recusa.
                        ->getOptionLabelUsing(fn ($value) => is_int($value) && ($owner = Owner::find($value)) ? self::ownerLabel($owner) : null)
                        ->createOptionForm(self::ownerFields())
                        ->createOptionUsing(function (array $data, Schema $schema) {
                            try {
                                return self::createOwner($data);
                            } catch (UniqueConstraintViolationException) {
                                // Outro cadastro com o mesmo documento entrou entre a validação e o INSERT.
                                throw ValidationException::withMessages([$schema->getStatePath().'.document' => 'Já existe um proprietário com este documento.']);
                            }
                        }),
                ]),
                Section::make('Arma')->columns(2)->schema([
                    Select::make('type')->label('Tipo')->options(FirearmType::class)->required(),
                    TextInput::make('brand')->label('Marca')->required()->maxLength(60),
                    TextInput::make('model')->label('Modelo')->required()->maxLength(60),
                    TextInput::make('caliber')->label('Calibre')->required()->maxLength(30),
                    TextInput::make('serial_number')->label('Número de série')->required()->maxLength(40),
                    Select::make('registry_system')->label('Sistema do registro')->options(RegistrySystem::class)->required(),
                    TextInput::make('registry_number')->label('Nº do registro SINARM/SIGMA')->required()->maxLength(40),
                ]),
                Section::make('Documentos')->columns(2)->schema([
                    TextInput::make('craf_number')->label('Nº do CRAF')->required()->maxLength(40),
                    DatePicker::make('craf_valid_until')->label('Validade do CRAF (vazio = sem vencimento)'),
                    Select::make('transit_doc_type')->label('Guia ou porte')->options(TransitDocType::class)->required(),
                    TextInput::make('transit_doc_number')->label('Nº da guia ou do porte')->required()->maxLength(40),
                    TextInput::make('transit_doc_issuer')->label('Emissor')->required()->maxLength(60),
                    DatePicker::make('transit_doc_valid_until')->label('Validade (vazio = sem vencimento)'),
                    Toggle::make('transit_doc_archived')->label('Guia retida ou cópia do porte arquivada'),
                ]),
                Section::make('Serviço')->schema([
                    Textarea::make('service_requested')->label('Serviço solicitado')->required()->maxLength(5000),
                ]),
            ])
            ->columns(1);
    }

    /** Dono novo cadastrado dentro da entrada (arquitetura 3.2, passo 1). */
    public static function ownerFields(): array
    {
        $isCnpj = fn (Get $get) => $get('document_type') === OwnerDocumentType::Cnpj->value;

        return [
            Radio::make('document_type')->label('Tipo')->required()->inline()->live()
                ->options([OwnerDocumentType::Cpf->value => 'CPF', OwnerDocumentType::Cnpj->value => 'CNPJ'])
                ->default(OwnerDocumentType::Cpf->value),
            // Aceita com máscara (até 18 caracteres); grava só os dígitos, que cabem nos 14 da coluna.
            TextInput::make('document')->label('CPF ou CNPJ')->validationAttribute('CPF ou CNPJ')->required()->maxLength(18)
                ->rules([new CpfCnpj, fn (Get $get) => function (string $attribute, $value, Closure $fail) use ($get) {
                    $digits = Documents::digits($value);
                    if (strlen($digits) !== ($get('document_type') === OwnerDocumentType::Cnpj->value ? 14 : 11)) {
                        $fail('O documento não combina com o tipo escolhido.');
                    } elseif (Owner::where('document', $digits)->exists()) {
                        $fail('Já existe um proprietário com este documento.');
                    }
                }]),
            TextInput::make('name')->label('Nome ou razão social')->required()->maxLength(160),
            TextInput::make('responsible_name')->label('Nome do responsável')->maxLength(160)
                ->visible($isCnpj)->required($isCnpj),
            TextInput::make('responsible_cpf')->label('CPF do responsável')->validationAttribute('CPF do responsável')->maxLength(14)
                ->visible($isCnpj)->required($isCnpj)
                // CpfCnpj recusa letras e símbolos; a closure exige que seja CPF (não CNPJ).
                ->rules([new CpfCnpj, fn () => function (string $attribute, $value, Closure $fail) {
                    if (! Documents::isValidCpf(Documents::digits($value))) {
                        $fail('CPF do responsável inválido.');
                    }
                }]),
            TextInput::make('phone')->label('Telefone')->tel()->maxLength(30),
            TextInput::make('email')->label('E-mail')->email()->maxLength(160),
        ];
    }

    public static function createOwner(array $data): int
    {
        $isCnpj = $data['document_type'] === OwnerDocumentType::Cnpj->value;

        // Transação: o 23505 desfaz só este INSERT (savepoint), sem abortar uma transação externa.
        return DB::transaction(fn () => Owner::create([
            'document_type' => $data['document_type'],
            'document' => Documents::digits($data['document']),
            'name' => trim($data['name']),
            'responsible_name' => $isCnpj ? trim($data['responsible_name']) : null,
            'responsible_cpf' => $isCnpj ? Documents::digits($data['responsible_cpf']) : null,
            'phone' => Documents::digits($data['phone'] ?? null) ?: null, // D15: só dígitos
            'email' => blank($data['email'] ?? null) ? null : trim($data['email']),
            'created_by' => auth()->id(),
            'updated_by' => auth()->id(),
        ]))->getKey();
    }

    private static function searchOwners(string $search): array
    {
        $digits = Documents::digits($search);

        return Owner::where('is_active', true)
            ->where(fn (Builder $q) => $q->where('name', 'ilike', '%'.Documents::escapeLike(trim($search)).'%')
                ->when($digits !== '', fn (Builder $q) => $q->orWhere('document', 'like', "%{$digits}%")))
            ->orderBy('name')
            ->limit(50)
            ->get()
            ->mapWithKeys(fn (Owner $owner) => [$owner->id => self::ownerLabel($owner)])
            ->all();
    }

    private static function ownerLabel(Owner $owner): string
    {
        return "{$owner->name} ({$owner->document})";
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Ordem de serviço')->columns(3)->schema([
                    TextEntry::make('code')->label('Código'),
                    TextEntry::make('status')->label('Situação')->badge(),
                    TextEntry::make('received_at')->label('Entrada')->dateTime('d/m/Y H:i'),
                    TextEntry::make('creator.name')->label('Operador'),
                    TextEntry::make('service_requested')->label('Serviço solicitado')->columnSpanFull(),
                    TextEntry::make('reference_notes')->label('Observações')->placeholder('—')->columnSpanFull(),
                ]),
                Section::make('Proprietário (na entrada)')->columns(3)->schema([
                    self::snapshotEntry('owner_snapshot', 'name', 'Nome'),
                    self::snapshotEntry('owner_snapshot', 'document', 'CPF/CNPJ'),
                    self::snapshotEntry('owner_snapshot', 'responsible_name', 'Responsável'),
                    self::snapshotEntry('owner_snapshot', 'responsible_cpf', 'CPF do responsável'),
                ]),
                Section::make('Arma (na entrada)')->columns(3)->schema([
                    self::snapshotEntry('firearm_snapshot', 'type', 'Tipo', FirearmType::class),
                    self::snapshotEntry('firearm_snapshot', 'brand', 'Marca'),
                    self::snapshotEntry('firearm_snapshot', 'model', 'Modelo'),
                    self::snapshotEntry('firearm_snapshot', 'caliber', 'Calibre'),
                    self::snapshotEntry('firearm_snapshot', 'serial_number', 'Série'),
                    self::snapshotEntry('firearm_snapshot', 'registry_system', 'Sistema', RegistrySystem::class),
                    self::snapshotEntry('firearm_snapshot', 'registry_number', 'Registro'),
                ]),
                Section::make('Documentos')->columns(3)->schema([
                    self::maskedEntry('craf_number', 'Nº do CRAF'),
                    TextEntry::make('craf_valid_until')->label('Validade do CRAF')->date('d/m/Y')->placeholder('Sem vencimento'),
                    TextEntry::make('transit_doc_type')->label('Guia ou porte'),
                    self::maskedEntry('transit_doc_number', 'Nº da guia ou do porte'),
                    TextEntry::make('transit_doc_issuer')->label('Emissor'),
                    TextEntry::make('transit_doc_valid_until')->label('Validade')->date('d/m/Y')->placeholder('Sem vencimento'),
                    TextEntry::make('transit_doc_archived')->label('Guia retida / cópia arquivada')
                        ->formatStateUsing(fn (bool $state) => $state ? 'Sim' : 'Não'),
                ]),
                Section::make('Entrega')->columns(3)
                    ->visible(fn (ServiceOrder $record) => $record->status === ServiceOrderStatus::Delivered)
                    ->schema([
                        TextEntry::make('delivered_at')->label('Saída')->dateTime('d/m/Y H:i'),
                        TextEntry::make('deliveredBy.name')->label('Entregue por'),
                        TextEntry::make('delivered_to_name')->label('Quem retirou'),
                        self::maskedEntry('delivered_to_document', 'CPF de quem retirou'),
                        self::maskedEntry('delivered_to_id_doc', 'Documento de quem retirou'),
                        self::maskedEntry('return_transit_doc_number', 'Guia de retorno'),
                        TextEntry::make('return_transit_doc_valid_until')->label('Validade da guia de retorno')->date('d/m/Y')->placeholder('—'),
                        TextEntry::make('service_performed')->label('Serviço realizado')->columnSpanFull(),
                    ]),
                Section::make('DPA-BASE')->columns(3)->schema([
                    // "Pendente" só nas regras da arquitetura 5.2.
                    TextEntry::make('dpa_base_entry_at')->label('Entrada lançada em')->dateTime('d/m/Y H:i')
                        ->placeholder(fn (ServiceOrder $record) => $record->status === ServiceOrderStatus::Reversed ? '—' : 'Pendente'),
                    TextEntry::make('dpaBaseEntryBy.name')->label('Por')->placeholder('—'),
                    TextEntry::make('dpa_base_entry_protocol')->label('Protocolo')->placeholder('—'),
                    TextEntry::make('dpa_base_exit_at')->label('Saída lançada em')->dateTime('d/m/Y H:i')
                        ->placeholder(fn (ServiceOrder $record) => $record->status === ServiceOrderStatus::Delivered ? 'Pendente' : '—'),
                    TextEntry::make('dpaBaseExitBy.name')->label('Por')->placeholder('—'),
                    TextEntry::make('dpa_base_exit_protocol')->label('Protocolo')->placeholder('—'),
                    TextEntry::make('dpa_base_fix_pending')->label('Correção pendente')
                        ->formatStateUsing(fn (bool $state) => $state ? 'Sim' : 'Não'),
                    // Guarda data e protocolo lançados: só admin e operator (docs/modelo-de-dados.md).
                    TextEntry::make('dpa_base_fix_notes')->label('Notas para a correção')->placeholder('—')->columnSpanFull()
                        ->visible(fn () => ! Mask::active()),
                ]),
                Section::make('Livro (movimentos desta OS)')->schema([
                    RepeatableEntry::make('movements')->hiddenLabel()->columns(4)
                        ->state(fn (ServiceOrder $record) => $record->movements()->with('creator')->orderBy('id')->get())
                        ->schema([
                        TextEntry::make('occurred_at')->label('Data')->dateTime('d/m/Y H:i'),
                        TextEntry::make('direction')->label('Direção')
                            ->formatStateUsing(fn (MovementDirection $state, FirearmMovement $record) => $state->label().($record->is_reversal ? ' (estorno)' : '')),
                        TextEntry::make('creator.name')->label('Por'),
                        TextEntry::make('reversal_reason')->label('Motivo do estorno')->placeholder('—'),
                        self::deliveryEntry('delivered_to_name', 'Quem retirou'),
                        self::deliveryEntry('delivered_to_document', 'CPF'),
                        self::deliveryEntry('delivered_to_id_doc', 'Documento'),
                        self::deliveryEntry('return_transit_doc_number', 'Guia de retorno'),
                    ]),
                ]),
            ])
            ->columns(1);
    }

    /** Coluna da lista única: mascarada antes de virar estado. */
    private static function maskedEntry(string $field, string $label): TextEntry
    {
        return TextEntry::make($field)->label($label)->placeholder('—')
            ->state(fn (ServiceOrder $record) => Mask::forCurrentUser($field, $record->{$field}));
    }

    private static function snapshotEntry(string $column, string $key, string $label, ?string $enum = null): TextEntry
    {
        return TextEntry::make("{$column}_{$key}")->label($label)->placeholder('—')
            ->state(function (ServiceOrder $record) use ($column, $key, $enum) {
                $value = $record->{$column}[$key] ?? null;

                return $enum && $value !== null ? $enum::from($value)->label() : Mask::forCurrentUser($key, $value);
            });
    }

    /** delivery_snapshot do movimento de saída (vazio nos demais). */
    private static function deliveryEntry(string $key, string $label): TextEntry
    {
        return TextEntry::make("delivery_{$key}")->label($label)->placeholder('—')
            ->state(fn (FirearmMovement $record) => Mask::forCurrentUser($key, $record->delivery_snapshot[$key] ?? null));
    }

    public static function table(Table $table): Table
    {
        return $table
            // viewer: avisa que série e documento só são achados pelo valor inteiro (D20; revisão do agy do QA, item a9).
            ->searchPlaceholder(fn () => Mask::active() ? 'Buscar (série: digite inteira)' : null)
            ->defaultSort('received_at', 'desc')
            // Termo inteiro: a série normalizada tira os espaços (busca "abc 123" acha "ABC123"; o viewer só acha a série inteira).
            ->splitSearchTerms(false)
            ->columns([
                TextColumn::make('code')->label('Código')
                    ->searchable(query: fn (Builder $query, string $search) => $query->where('code', 'ilike', '%'.Documents::escapeLike(trim($search)).'%')),
                TextColumn::make('received_at')->label('Entrada')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('status')->label('Situação')->badge(),
                TextColumn::make('owner_name')->label('Proprietário')
                    ->state(fn (ServiceOrder $record) => $record->owner_snapshot['name'] ?? null)
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereRaw("owner_snapshot->>'name' ilike ?", ['%'.Documents::escapeLike(trim($search)).'%'])),
                TextColumn::make('firearm')->label('Arma')
                    ->state(fn (ServiceOrder $record) => trim(($record->firearm_snapshot['brand'] ?? '').' '.($record->firearm_snapshot['model'] ?? ''))),
                TextColumn::make('serial_number')->label('Série')
                    ->state(fn (ServiceOrder $record) => Mask::forCurrentUser('serial_number', $record->firearm_snapshot['serial_number'] ?? null))
                    // Termo normalizado como na gravação (maiúsculas, sem espaços).
                    // viewer: só busca exata, senão a busca parcial reconstrói a série mascarada (QA B1).
                    ->searchable(query: fn (Builder $query, string $search) => Mask::active()
                        ? $query->whereRaw("firearm_snapshot->>'serial_number' = ?", [Documents::normalizeSerial($search)])
                        : $query->whereRaw("firearm_snapshot->>'serial_number' like ?", ['%'.Documents::escapeLike(Documents::normalizeSerial($search)).'%'])),
                TextColumn::make('creator.name')->label('Operador'),
            ])
            ->filters([
                Filter::make('received_at')
                    ->schema([
                        DatePicker::make('from')->label('Entrada de'),
                        DatePicker::make('until')->label('Entrada até'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('received_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDate('received_at', '<=', $date))),
                SelectFilter::make('status')->label('Situação')->options(ServiceOrderStatus::class),
                // Só usuários que criaram ao menos uma OS (evita expor admins, contas sem OS e pedidos de acesso);
                // a relação creator já usa withTrashed(), mantendo ex-operadores arquivados no histórico.
                SelectFilter::make('created_by')
                    ->label('Operador')
                    ->relationship(
                        'creator',
                        'name',
                        modifyQueryUsing: fn (Builder $query) => $query->whereIn('users.id', ServiceOrder::select('created_by')),
                    ),
                // As 3 regras da arquitetura 5.2 (mesmo predicado do idx_service_orders_dpa_pending).
                Filter::make('dpa_base_pending')->label('Pendente no DPA-BASE')->toggle()
                    ->query(fn (Builder $query) => $query->where(fn (Builder $q) => $q
                        ->where(fn (Builder $q) => $q->where('status', '<>', ServiceOrderStatus::Reversed)->whereNull('dpa_base_entry_at'))
                        ->orWhere(fn (Builder $q) => $q->where('status', ServiceOrderStatus::Delivered)->whereNull('dpa_base_exit_at'))
                        ->orWhere('dpa_base_fix_pending', true))),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListServiceOrders::route('/'),
            'create' => CreateServiceOrder::route('/create'),
            'view' => ViewServiceOrder::route('/{record}'),
        ];
    }
}
