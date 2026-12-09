<?php

namespace App\Filament\Pages;

use App\Models\Owner;
use App\Policies\Roles;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/** Os 4 relatórios (decisoes-arquitetura.md 5.4): filtros e um link por formato que o usuário pode baixar. */
class Reports extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static ?string $navigationLabel = 'Relatórios';

    protected static ?string $title = 'Relatórios';

    protected static ?string $slug = 'relatorios';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && Roles::any($user);
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->columns(4)
            ->components([
                DatePicker::make('de')->label('Período: de')->live(),
                DatePicker::make('ate')->label('até')->live()
                    ->helperText('O livro em PDF aceita no máximo 31 dias; em CSV e XLSX não há limite.'),
                // Históricos incluem donos arquivados (4.3).
                Select::make('owner')->label('Proprietário')->searchable()->live()
                    ->options(fn () => Owner::withTrashed()->orderBy('name')->pluck('name', 'id')),
                TextInput::make('serie')->label('Número de série')->maxLength(60)->live(onBlur: true),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('form'),
            $this->report('armas-presentes', '1. Armas presentes agora', []),
            $this->report('livro', '2. Livro de entrada e saída (use o período)', ['de', 'ate']),
            $this->report('historico-proprietario', '3. Histórico por proprietário', ['owner']),
            $this->report('historico-serie', '4. Histórico por número de série', ['serie']),
        ]);
    }

    /** @param list<string> $filters campos obrigatórios do relatório, que viram a query string */
    private function report(string $report, string $heading, array $filters): Section
    {
        $actions = [];
        foreach (['csv', 'xlsx', 'pdf'] as $format) {
            $actions[] = Action::make("{$report}-{$format}")
                ->label(strtoupper($format))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->visible(fn () => auth()->user()->can('export-report', [$report, $format]))
                ->disabled(fn () => collect($filters)->contains(fn ($f) => blank($this->data[$f] ?? null)))
                ->url(fn () => route('reports.export', ['report' => $report, 'format' => $format]
                    + collect($filters)->mapWithKeys(fn ($f) => [$f => $this->data[$f] ?? null])->all()), shouldOpenInNewTab: true);
        }

        return Section::make($heading)->schema([Actions::make($actions)->key($report)]);
    }
}
