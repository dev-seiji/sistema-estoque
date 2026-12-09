# Fase 3: contrato entre os subagentes

Data: 09/12/2026, branch `fase-3`. Plano: `docs/fase-3-plano.md`. Fonte da verdade: `decisoes-arquitetura.md` (3.4, 4.1 a 4.4, 5.2, 5.3), `docs/lgpd.md`, `docs/modelo-de-dados.md`, `DECISOES.md` (D13, D14, D15) e os ajustes F3 de `docs/revisao-guia/relatorio.md`.

## Já pronto (fundação, não mudar sem avisar o coordenador)

| Peça | Onde | Uso |
|---|---|---|
| Papéis | `App\Policies\Roles::admin($u)`, `::staff($u)` (admin ou operator), `::any($u)` | Policies e `visible()` das telas |
| Policies | `app/Policies/`: `OwnerPolicy`, `FirearmPolicy`, `ServiceOrderPolicy`, `UserPolicy`, `ActivityPolicy` (registrada no `AppServiceProvider`), `FirearmMovementPolicy` | `strictAuthorization()` ligado: método faltando = erro 500 |
| Métodos extras | `OwnerPolicy::eraseContact`; `ServiceOrderPolicy::registerExit`, `markDpaBaseEntry`, `markDpaBaseExit`, `markDpaBaseFixed`, `reverse` | `->authorize('nome')` ou `->visible(fn ($record) => auth()->user()->can('nome', $record))` |
| Máscara | `App\Support\Mask`: `active()`, `cpf()`, `tail()`, `hidden()`, `document()`, `field($coluna, $valor)`, `snapshot($array)`, `forCurrentUser($coluna, $valor)` | Toda coluna, entrada de infolist, widget e opção de filtro com campo da lista única |
| Erro de negócio | `App\Filament\Support\DomainGuard::run($action, fn () => ...)` | Toda ação que chama Action de custódia, `delete()`, `restore()` ou grava algo que pode violar regra: vira aviso, nunca 500 |
| Tema e login | `AdminPanelProvider` (tema neutro, `strictAuthorization`, sem `FilamentInfoWidget`); `auth.login`/`auth.failed` no `AppServiceProvider` | Não mexer; o agente C testa |
| Testes em paralelo | `config/database.php` lê `DB_SEARCH_PATH` | Cada agente roda `$env:DB_SEARCH_PATH='agente_X'; php artisan test` no seu schema |

## Regras comuns
- **Filament 5** (ver `vendor/filament`): `Filament\Schemas\Schema`, `Filament\Actions\*`, `Filament\Infolists\Components\TextEntry`, `Filament\Tables\*`. Conferir a API no vendor, não de memória.
- **Viewer nunca abre formulário.** Cada Resource tem página `View` com `infolist()`; a tabela usa `ViewAction` e `EditAction` só quando a Policy permite. Valores protegidos passam pela `Mask` **antes** de virar estado (use `->state(fn ($record) => Mask::forCurrentUser('coluna', $record->coluna))` ou `formatStateUsing`), e o teste prova com `assertDontSee` o valor cru no HTML da lista e da tela de detalhe logado como `viewer`.
- **Sem busca global** (D15): nenhum Resource define `$recordTitleAttribute` com campo protegido; desligar com `protected static bool $isGloballySearchable = false;`.
- **Busca e filtros (arquitetura 5.3, F3-064):** série normalizada com `Documents::normalizeSerial`; CPF/CNPJ e telefone reduzidos a dígitos com `Documents::digits` antes de buscar. Use `->searchable(query: fn (Builder $q, string $search) => ...)`.
- **Sem `DeleteBulkAction`, `ForceDeleteAction`, `ForceDeleteBulkAction`, `RestoreBulkAction`** em nenhuma tabela (D15). Arquivar = `DeleteAction` (rótulo "Arquivar") e `RestoreAction` ("Restaurar", D13), só Owner, Firearm e User, só admin (a Policy já decide), envoltas no `DomainGuard`.
- **`maxLength` igual à coluna** em todo campo de texto (tamanhos em `database/migrations/`; `text` sem limite: usar 5000).
- **`created_by`/`updated_by`** preenchidos com o usuário logado ao criar e editar (`mutateFormDataUsing` / `mutateDataBeforeCreate`).
- **Campos de ativar/desativar** (`is_active`) só aparecem para o admin.
- Textos da tela em português.
- Testes Pest em `tests/Feature/Fase3/<Agente>/`, com `uses(RefreshDatabase::class)`, `$this->seed(RolesAndPermissionsSeeder::class)` e `Livewire::test(...)` / `$this->actingAs($u)->get(...)`. Cobrir os 3 papéis em cada tela.
- Não instalar pacote. Não mexer em arquivo de outro agente; se precisar, avisar no relatório final.

## Divisão

### Agente A: cadastros
`OwnerResource`, `FirearmResource`, `UserResource`, `ActivityLogResource` em `app/Filament/Resources/`.
- **Owner:** formulário com tipo (CPF/CNPJ), documento validado por `App\Rules\CpfCnpj` e salvo só com dígitos; responsável (nome e CPF) só quando CNPJ; contato e endereço; `notes`. Busca por nome, telefone e CPF/CNPJ com ou sem máscara. Ação "Apagar contato" (`eraseContact`): zera `phone`, `email`, `address_*`, `zip_code` e grava `activity()->event('owner.contact_erased')` só com o id do dono (os valores antigos não podem ir para `attribute_changes`: salvar com `Owner::withoutLogs`, ou conferir que o `logExcept` já cobre, e testar).
- **Firearm:** edição de tipo, marca, modelo, calibre, série, registro (D13: a ficha se corrige aqui). Marca e série normalizadas ao salvar e série validada com `Documents::isValidSerial`. Busca por série normalizada, marca, modelo e nome do dono; filtro "na oficina agora" (`open_service_order_id` não nulo); filtro de arquivados (`TrashedFilter`). Erro de índice único (23505, marca + série) vira aviso no formulário, não 500. A criação de arma é feita pela entrada da OS; aqui só lista, vê e edita (sem `CreateAction`).
- **User:** só admin. Nome, e-mail, senha (só ao criar ou quando preenchida), papel (um dos 3, via `syncRoles`), ativo. O admin não arquiva a si mesmo.
- **ActivityLog:** só List e View, só admin. Colunas: data, evento, descrição, quem, objeto. Mostra `properties` (já sem dado protegido).

### Agente B: ordens de serviço
`ServiceOrderResource` em `app/Filament/Resources/`.
- **Entrada** (`CreateAction` / página Create): escolhe dono existente ou cadastra o novo no próprio formulário (`createOptionForm` no select), dados da arma, CRAF, guia/porte, serviço solicitado; chama `RegisterFirearmEntryAction` dentro do `DomainGuard`. Depois de criar, oferece "Nova OS para o mesmo dono" (ação que abre a criação com o dono preenchido via query string).
- **Ações na tela da OS** (visibilidade = Policy, F3-060): "Registrar saída" (`registerExit`, chama `RegisterFirearmExitAction`); "Estornar" e "Estornar e Duplicar" (`reverse`, motivo com no mínimo 10 caracteres, estorna o **último** movimento da arma; o duplicar abre a entrada preenchida com os dados da OS estornada); "Lançado no DPA-BASE (entrada)" e "(saída)" com protocolo opcional, preenchendo `dpa_base_*_at = now()`, `dpa_base_*_by` e o protocolo, e gravando `custody.dpa_base_marked`; "Corrigido no DPA-BASE" (zera `dpa_base_fix_pending`, grava `custody.dpa_base_fixed`). Eventos só com `service_order_id`, `code` e a direção. Editar `reference_notes`: só admin (`update`).
- **Infolist da OS:** dados da OS com os snapshots mascarados pela `Mask::snapshot`, e os movimentos (o livro) da OS em `RepeatableEntry` (sem relation manager), com `delivery_snapshot` mascarado.
- **Tabela:** busca por código, série (normalizada) e nome do dono; filtros por período (`received_at`), status, operador (`created_by`) e "pendente no DPA-BASE" (as 3 regras da arquitetura 5.2). Sem nenhuma ação de apagar.

### Agente C: painel, permissões e login
- **Widgets** em `app/Filament/Widgets/`: `FirearmsPresentWidget` (armas na oficina: OS, entrada, dias, dono, arma, série mascarada para viewer), `DpaBasePendingWidget` (entrada, saída e correção pendentes, a mais antiga primeiro, com o tipo de pendência), `ReconciliationAlertWidget` (só admin via `canView()`: última conciliação com divergência ou nenhuma nas últimas 48 h).
- **Testes da matriz 4.1** chamando as Policies (`$user->can(...)`) para os 3 papéis e todos os métodos, inclusive os extras e `ActivityPolicy` registrada.
- **Testes de login:** usuário desativado ou arquivado não entra (tela de login do Filament e acesso com sessão já aberta); limite de 5 tentativas por minuto; `auth.login` e `auth.failed` gravados sem a senha nem o e-mail digitado; tema lê `config('company.*')` (cor vazia = Slate).
