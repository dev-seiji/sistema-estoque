<?php

namespace App\Filament\Resources\Users;

use App\Enums\UserRole;
use App\Filament\Resources\ArchiveActions;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Validation\Rules\Unique;

/** Só o admin (UserPolicy). O papel é um dos 3 da matriz 4.1, gravado com syncRoles. */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static bool $isGloballySearchable = false;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $modelLabel = 'usuário';

    protected static ?string $pluralModelLabel = 'usuários';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    public static function form(Schema $schema): Schema
    {
        // O admin não muda o próprio papel nem se desativa: nunca fica sem admin (EditUser confere no servidor).
        $isSelf = fn (?User $record): bool => $record?->is(auth()->user()) ?? false;
        // Normaliza antes da validação e da gravação: o índice único do PostgreSQL diferencia maiúsculas.
        $normalizeEmail = fn (?string $state): ?string => $state === null ? null : mb_strtolower(trim($state));

        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')->label('Nome')->trim()->required()->maxLength(255),
                TextInput::make('email')->label('E-mail')->trim()->email()->required()->maxLength(255)
                    ->mutateStateForValidationUsing($normalizeEmail)
                    ->dehydrateStateUsing($normalizeEmail)
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->whereNull('deleted_at')),
                // Só ao criar ou quando preenchida; o cast 'hashed' do model faz o hash.
                TextInput::make('password')->label('Senha')->password()->maxLength(255)->minLength(12)
                    ->required(fn ($livewire) => $livewire instanceof CreateRecord)
                    ->dehydrated(fn (?string $state) => filled($state)),
                Select::make('role')->label('Papel')->options(UserRole::class)->required()->disabled($isSelf),
                Toggle::make('is_active')->label('Ativo')->default(true)->disabled($isSelf),
            ]);
    }

    /** syncRoles não passa pelo LogsActivity: o log guarda só o id e os dois papéis. */
    public static function logRoleChange(User $user, ?string $oldRole, string $newRole): void
    {
        activity()->causedBy(auth()->user())->performedOn($user)->event('user.role_changed')
            ->withProperties(['user_id' => $user->id, 'old_role' => $oldRole, 'new_role' => $newRole])
            ->log('Papel do usuário alterado');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextEntry::make('name')->label('Nome'),
                TextEntry::make('email')->label('E-mail'),
                TextEntry::make('roles.name')->label('Papel')
                    ->formatStateUsing(fn (string $state) => UserRole::tryFrom($state)?->label() ?? $state),
                IconEntry::make('is_active')->label('Ativo')->boolean(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nome')->searchable()->sortable(),
                TextColumn::make('email')->label('E-mail')->searchable(),
                TextColumn::make('roles.name')->label('Papel')
                    ->formatStateUsing(fn (string $state) => UserRole::tryFrom($state)?->label() ?? $state),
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

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'view' => ViewUser::route('/{record}'),
            'edit' => EditUser::route('/{record}/edit'),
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
