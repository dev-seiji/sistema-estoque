<?php

namespace App\Filament\Pages;

use App\Models\Owner;
use App\Policies\Roles;
use App\Support\Documents;
use App\Support\Mask;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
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

        // Erro de validação devolvido pelo ReportExportController (redirect com a sessão): mostra ao usuário (QA D3).
        if ($error = session('errors')?->first()) {
            Notification::make()->title($error)->danger()->send();
        }
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->columns(4)
            ->components([
                // O período só serve ao livro: quem não pode baixá-lo (viewer) não vê os campos.
                DatePicker::make('de')->label('Período: de')->minDate('2000-01-01')->maxDate('2100-12-31')->live()->visible(fn () => auth()->user()->can('export-report', ['livro', 'csv'])),
                DatePicker::make('ate')->label('até')->minDate('2000-01-01')->maxDate('2100-12-31')->live()->visible(fn () => auth()->user()->can('export-report', ['livro', 'csv']))
                    ->helperText('O livro em PDF aceita no máximo 31 dias; em CSV e XLSX não há limite.'),
                // Históricos incluem donos arquivados (4.3).
                Select::make('owner')->label('Proprietário')->searchable()->live()
                    // Nome com o documento (mascarado para o viewer): homônimos ficam distinguíveis (QA C4).
                    ->options(fn () => Owner::withTrashed()->orderBy('name')->get(['id', 'name', 'document'])
                        ->mapWithKeys(fn (Owner $o) => [$o->id => $o->name.' ('.(Mask::active() ? Mask::document($o->document) : Documents::formatDocument($o->document)).')'])),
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
                ->disabled(fn () => collect($filters)->contains(fn ($f) => blank($this->data[$f] ?? null))
                    || ($report === 'livro' && $this->bookProblem($format === 'pdf') !== null))
                ->url(fn () => route('reports.export', ['report' => $report, 'format' => $format]
                    + collect($filters)->mapWithKeys(fn ($f) => [$f => $this->data[$f] ?? null])->all()), shouldOpenInNewTab: true);
        }

        return Section::make($heading)->schema([Actions::make($actions)->key($report)])
            ->description($report === 'livro' ? fn () => $this->bookProblem(true) : null)
            ->visible(fn () => collect(['csv', 'xlsx', 'pdf'])->contains(fn ($f) => auth()->user()->can('export-report', [$report, $f])));
    }

    /** Por que o livro não sai com o período do formulário; o mesmo limite do ReportExportController. */
    private function bookProblem(bool $pdf): ?string
    {
        if (blank($this->data['de'] ?? null) || blank($this->data['ate'] ?? null)) {
            return null;
        }
        // Data adulterada no estado da tela não pode virar erro 500.
        $de = rescue(fn () => CarbonImmutable::parse($this->data['de']), null, false);
        $ate = rescue(fn () => CarbonImmutable::parse($this->data['ate']), null, false);

        return match (true) {
            $de === null || $ate === null => 'Data inválida: corrija o período.',
            $ate->lt($de) => 'A data final (até) é anterior à inicial: corrija o período.',
            $de->year < 2000 || $ate->year > 2100 => 'Use um período entre 2000 e 2100.',
            $pdf && $de->diffInDays($ate) > 30 => 'Período acima de 31 dias: o livro em PDF fica desabilitado; baixe em CSV ou XLSX.',
            default => null,
        };
    }
}
