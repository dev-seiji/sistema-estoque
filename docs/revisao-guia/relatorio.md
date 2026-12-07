# Revisão do guia, Fases 1 a 5 e Rotina

Blocos cobertos: **289 de 289** (287 com texto + 2 células vazias da tabela de migrations).

| Seção | Blocos | OK | Ajustar | Conflito |
|---|---|---|---|---|
| Fase 1 | 52 | 46 | 6 | 0 |
| Fase 2 | 40 | 33 | 7 | 0 |
| Fase 3 | 67 | 57 | 10 | 0 |
| Fase 4 | 25 | 20 | 5 | 0 |
| Fase 5 | 66 | 44 | 21 | 1 |
| Rotina | 39 | 34 | 5 | 0 |
| **Total** | **289** | **234** | **54** | **1** |

## Conflitos e decisão recomendada

### F5-025 (Fase 5 / 2. Instalar no PC do cliente)

- **Guia:** Trazer o código (com o Git já instalado no passo 2 da Fase 0): `git clone` em `C:\apps\sistema-estoque`.
- **Problema:** O repositório só existe localmente (branches main e fase-0, nenhum remoto), então não há de onde fazer `git clone` no cliente, nem de onde o `git pull` da Rotina (RT-033) buscaria; além disso, o Git no cliente não foi instalado por nenhuma Fase 0 executada (só a portátil).
- **Conflita com:** handoff.md:33 (repositório local, sem remoto); RT-033 (git pull no cliente)
- **Decisão recomendada:** Usar `git bundle` pelo pendrive (sem conta nem código na nuvem, fácil de trocar depois por um remoto privado); registrar a escolha na arquitetura 6.5 junto do `git pull`.
- **Segunda revisão:** A decisão (git bundle pelo pendrive) é boa e mantém o código fora da nuvem. Para fechar: gerar bundle completo e conferir (`git bundle create sistema-estoque.bundle main` + `git bundle verify`), clonar com `git clone -b main <bundle> C:\apps\sistema-estoque` (sem HEAD no bundle, o clone pode ficar sem checkout) e copiar o bundle para um caminho fixo (ex.: C:\apps\sistema-estoque.bundle) antes de clonar e de cada atualização, para o origin não depender da letra do pendrive. Registrar também na 6.2 item 4 da arquitetura, que fala em git clone, e não só na 6.5.

## Ajustes propostos

| Bloco | Motivo | Ajuste |
|---|---|---|
| F1-008 | O activitylog 5.1.6 publica uma única migration (create_activity_log_table), com properties e attribute_changes em json (não jsonb) e timestamps sem fuso; a pendência de D10 pode ser fechada. O Blueprint do Laravel 13 não gera índice parcial no PostgreSQL, então ele precisa de SQL bruto. | São 12 passos. No passo 05 o activitylog 5 publica 1 migration (`php artisan vendor:publish --provider="Spatie\Activitylog\ActivitylogServiceProvider" --tag="activitylog-migrations"`); nela, trocar `json` por `jsonb` em `properties` e `attribute_changes` e `timestamps()` por `timestampsTz()`. Publicar a do spatie/permission (04) e a do activitylog (05) antes de criar as migrations 06-12, porque o nome publicado leva a data e hora atuais e é isso que define a ordem. Como a tabela `users` padrão já foi migrada na Fase 0, as alterações nela (feitas na própria migration 0001_01_01_000000) exigem `migrate:fresh`: o `->unique()` de `email` sai e entra `DB::statement('CREATE UNIQUE INDEX uq_users_email_active ON users (email) WHERE deleted_at IS NULL')` (o Blueprint não cria índice parcial). Atualizar também a linha 05 de `docs/modelo-de-dados.md` e a 7.3 da arquitetura. |
| F1-014 | A migration padrão de users usa timestamps() (timestamp sem fuso) e email->unique(); o modelo de dados exige TIMESTAMPTZ e só o índice parcial. | `users` ganha `is_active`, `created_by`, `updated_by` (FK `users`, `restrictOnDelete`), `softDeletesTz()` e `timestampsTz()` no lugar de `timestamps()`; o `->unique()` de `email` sai e o índice parcial `uq_users_email_active` entra por `DB::statement` |
| F1-020 | Na v5 é uma migration só, e ela cria as duas colunas como json; sem editar, elas não ficam em JSONB. | 1 migration publicada pelo activitylog 5 (`create_activity_log_table`); editar para `jsonb('attribute_changes')`, `jsonb('properties')` e `timestampsTz()` |
| F1-046 | No activitylog 5, os defaults de LogOptions não registram nenhum atributo: só logExcept não grava mudança nenhuma, e o teste da LGPD passaria sem provar nada. É preciso logAll() + logExcept, e os namespaces mudaram. _(2ª revisão: O logExcept do activitylog 5 compara nomes exatos (array_diff em LogsActivity::attributesToBeLogged), então `address_*` não exclui nada. Listar as colunas uma a uma: address_street, address_number, address_complement, address_district, address_city, address_state e zip_code. Sem isso, a ação de apagar o contato (F3-061) grava o endereço antigo em attribute_changes.old.)_ | Em `Owner`, `Firearm`, `ServiceOrder` e `User`: `use Spatie\Activitylog\Models\Concerns\LogsActivity;` e `getActivitylogOptions(): LogOptions` (`Spatie\Activitylog\Support\LogOptions`) retornando `LogOptions::defaults()->logAll()->logOnlyDirty()->logExcept([...])`, com todos os campos da "Lista única de campos protegidos" (`docs/lgpd.md`) do Model e os textos livres (`notes`, `service_requested`, `service_performed`, `reference_notes`, `dpa_base_fix_notes`); em `User`, também `password` e `remember_token`. Os valores alterados ficam em `activity_log.attribute_changes`. `FirearmMovement`, `DocumentSequence` e `FirearmReconciliation` não usam `LogsActivity`. |
| F1-047 | `tapActivity` não existe no activitylog 5: foi renomeado para `beforeActivityLogged($activity, $event)`. Com o nome antigo, o método nunca é chamado. | `beforeActivityLogged(Activity $activity, string $eventName)` (no Model) registra a mudança de um texto livre só como "alterado": por exemplo `$activity->properties = collect(['free_text_changed' => array_keys(array_intersect_key($this->getChanges(), array_flip([...textos livres])))])`, sem o conteúdo. Trocar `tapActivity` por `beforeActivityLogged` também em `docs/lgpd.md` (Mascaramento). |
| F1-052 | O AdminUserSeeder pede a senha interativamente, então não pode rodar no seed dos testes (php artisan test não é interativo); as Fases 2 e 3 só precisam dos papéis nos testes. _(2ª revisão: A troca do DatabaseSeeder (tirar o User::factory() do Laravel e chamar só RolesAndPermissionsSeeder e AdminUserSeeder) tem de entrar já na Fase 1, não só em F5-027: no desenvolvimento o Faker existe e a quebra só apareceria no cliente. Além disso, o AdminUserSeeder não deve pular em silêncio fora dos testes: sem terminal interativo, ele deve falhar com mensagem, senão o cliente fica sem admin.)_ | **Seeders:** `RolesAndPermissionsSeeder` (papéis `admin`, `operator`, `viewer`) e `AdminUserSeeder` (senha do admin pedida na hora com `$this->command->secret()`, nunca no código; se não houver terminal interativo ou `app()->runningUnitTests()`, não roda). Rodar no desenvolvimento já nesta fase (`migrate:fresh --seed`), porque as Fases 2 e 3 dependem deles. Nos testes, semear só os papéis (`$this->seed(RolesAndPermissionsSeeder::class)` no `beforeEach`) e criar o admin pela factory. |
| F2-006 | No PostgreSQL, depois de um erro a transação fica abortada (25P02) e o Laravel não repete 23505 (o retry é só para deadlock e serialização), então capturar dentro do callback não funciona. Sem dizer onde capturar, a conversão falha. | Erro 23505 (violação de unicidade) vira a exceção de domínio certa, nunca erro 500: capturar `QueryException` com `getCode() === '23505'` **fora** do `DB::transaction` (o PostgreSQL aborta a transação no erro, e o `attempts: 3` só repete deadlock e falha de serialização). |
| F2-007 | Nenhuma Action cadastra dono (D6), então a validação do dígito verificador de CPF e CNPJ precisa de um lugar próprio que a Fase 3 (formulário) e a saída (CPF de quem retira) reutilizem. | Textos normalizados antes de gravar: `trim`; documentos só com dígitos; marca e série em maiúsculas, e a série sem nenhum espaço (só `A-Z`, `0-9`, `.`, `/` e `-`). O dígito verificador de CPF e CNPJ é validado por uma regra única (por exemplo `App\Rules\CpfCnpj`), usada pelo cadastro do dono (formulário, Fase 3) e pela `RegisterFirearmExitAction` (CPF de quem retira). |
| F2-014 | Faltam dois passos da arquitetura 3.2 que mudam o resultado: validar que o dono está ativo e trocar `owner_id` da arma só depois do lock. | `RegisterFirearmEntryAction`: recebe um dono já cadastrado e ativo, acha ou cria a arma por marca e série normalizadas, trava a arma (se já tiver `open_service_order_id`, `FirearmAlreadyPresentException`), atualiza `owner_id` se o dono mudou, abre a OS, grava os snapshots e o movimento de entrada e preenche `open_service_order_id`. |
| F2-018 | "Campos de entrega" é vago: o CHECK `chk_so_not_delivered` exige que `service_performed`, `return_transit_doc_*` e `dpa_base_exit_*` também fiquem nulos quando a OS volta a `open`. Se só limpar `delivered_*`, o estorno quebra no banco. | **estornar saída:** grava um `in` de estorno, a OS volta a `open`, `open_service_order_id` volta a apontar para ela e são limpos `delivered_*`, `service_performed`, `return_transit_doc_*` e `dpa_base_exit_*` (os dados continuam no `delivery_snapshot` do movimento original; antes, data e protocolo da saída vão para `dpa_base_fix_notes`). É bloqueado se a arma ou o dono estiverem arquivados; |
| F2-027 | Com o RefreshDatabase, cada teste roda dentro de uma transação que outra conexão não enxerga, e o Pest roda num processo só. A concorrência real não acontece como está escrito. _(2ª revisão: No mesmo processo, a segunda conexão não pode tocar linhas que a Action já travou: o INSERT em service_orders pede FOR KEY SHARE na arma (FK), que conflita com o FOR UPDATE, e o teste trava para sempre. Fazer a inserção concorrente antes do lock, ou provocar o 23505 direto, e pôr `SET lock_timeout` na segunda conexão.)_ | Bloqueio de arma já presente, inclusive com duas entradas concorrentes (simuladas: inserir a mesma arma/OS por uma segunda conexão entre a busca e o insert, ou provocar o 23505 do índice, e conferir que vira `FirearmAlreadyPresentException`; um teste com duas conexões precisa de `DatabaseTruncation` em vez de `RefreshDatabase`). |
| F2-032 | Com RefreshDatabase, o erro do trigger aborta a transação do teste e qualquer consulta depois dele falha com 25P02. | Movimento imutável, inclusive por SQL direto (trigger): rodar o `UPDATE`/`DELETE` dentro de `DB::transaction(...)` (savepoint) para o teste poder seguir consultando depois do erro. |
| F2-040 | O lgpd.md item 3 pede que nenhum valor apareça; conferir só os nomes de campos deixaria passar um CPF gravado em properties por um evento de negócio. | Depois de entrada, saída, estorno e troca de senha, nenhum campo da lista única, texto livre, `password` ou `remember_token` aparece, nem pelo nome nem pelo valor (CPF, série, CRAF etc. buscados no texto JSON), em `activity_log.properties` nem em `activity_log.attribute_changes`. |
| F3-004 | O ViewRecord do Filament sem infolist preenche o formulário com os valores crus no estado do Livewire (vão no HTML), e a busca global e os filtros também podem expor campos; a verificação precisa cobrir esses caminhos. | Logado como `viewer`, nenhuma tela de lista, tela de detalhe, widget, resultado da busca global ou opção de filtro mostra um campo da lista única sem máscara, nem mesmo no HTML da página (estado do Livewire). |
| F3-057 | O model do activity_log fica em vendor (Spatie\Activitylog\Models\Activity), então a auto-descoberta não acha App\Policies\ActivityPolicy; sem policy, o Filament 5 (modo não estrito) libera o acesso, e operator/viewer veriam a auditoria. Métodos ausentes na policy (ex.: deleteAny) também liberam. _(2ª revisão: Com strictAuthorization, método faltando dá LogicException (erro 500), não acesso negado (vendor/filament/filament/src/helpers.php). A lista não tem `restoreAny`, que o RestoreBulkAction gerado com --soft-deletes consulta para Owner, Firearm e User (Pages/Page.php). Também faltam `replicate` e `reorder` se forem usados, e cada ação própria com ->authorize('x') precisa do método x na Policy.)_ | Policies: `OwnerPolicy`, `FirearmPolicy`, `ServiceOrderPolicy`, `UserPolicy`, `ActivityPolicy`, com todos os métodos que o Filament consulta (viewAny, view, create, update, delete, deleteAny, restore, forceDelete, forceDeleteAny). Registrar a `ActivityPolicy` à mão no `AppServiceProvider::boot()` com `Gate::policy(\Spatie\Activitylog\Models\Activity::class, ActivityPolicy::class)` e ligar `->strictAuthorization()` no `AdminPanelProvider`, para policy ou método faltando virar erro e não acesso liberado. `ServiceOrderPolicy` e `ActivityPolicy` devolvem false em delete/deleteAny/forceDelete. Elas bloqueiam `forceDelete()` quando há histórico (OS para dono e arma; autoria de registro para usuário). |
| F3-058 | O make:filament-resource do Filament 5 gera DeleteBulkAction na tabela; se não for removida e a policy não negar deleteAny, a OS fica apagável em lote. Para ActivityLogResource vale o mesmo, e ele não deve ter páginas de criar e editar. _(2ª revisão: Com o strictAuthorization de F3-057, um relation manager de movimentos chama authorize('viewAny', FirearmMovement) (RelationManager::canViewForRecord) e dá LogicException se não houver policy. É preciso criar uma FirearmMovementPolicy só de leitura (create, update e delete sempre false) ou mostrar os movimentos no infolist da OS.)_ | Resources: `OwnerResource`, `FirearmResource`, `ServiceOrderResource`, `UserResource` e `ActivityLogResource` (só páginas List e View, só `admin`). Sem `DeleteAction` nem `DeleteBulkAction`/`ForceDeleteBulkAction` para OS e auditoria (remover as que o gerador cria em `toolbarActions`), e nenhum Resource para os movimentos (só leitura, por relation manager ou infolist da OS). |
| F3-060 | A ideia bate com docs/modelo-de-dados.md (campos editáveis), mas sem condições de visibilidade o 'Lançado (saída)' numa OS não entregue viola o CHECK chk_so_not_delivered e vira erro 500, contra F3-006. | Acrescentar: cada ação só aparece quando faz sentido e quando a Policy permite: Saída só com `status = open`; Estornar e "Estornar e Duplicar" só para `admin` e só no último movimento da arma; "Lançado no DPA-BASE (entrada)" só com `status <> reversed` e `dpa_base_entry_at` nulo; "Lançado no DPA-BASE (saída)" só com `status = delivered` e `dpa_base_exit_at` nulo; "Corrigido no DPA-BASE" só com `dpa_base_fix_pending = true`. Ocultar para `viewer`. |
| F3-061 | Coerente com docs/lgpd.md, mas 'endereço' precisa incluir zip_code (a lista única cita address_* e zip_code) e 'depois da devolução' precisa de regra verificável. | Ação do `admin` para apagar telefone, e-mail e endereço (`address_*` e `zip_code`) de um dono a pedido, só quando ele não tem OS aberta, registrando só o evento no `activity_log`, sem os valores (`docs/lgpd.md`). |
| F3-062 | Formato bate com docs/lgpd.md, mas a tela de detalhe precisa de infolist: sem ele, o ViewRecord preenche o formulário desabilitado e os valores crus vão para o estado do Livewire no HTML, mesmo com formatStateUsing. Os snapshots JSONB da OS também precisam passar pelo helper. | Helper de máscara para `viewer` em **tabelas, telas de detalhe, widgets e exports**: CPF (inclusive `responsible_cpf` e `delivered_to_document`) como `***.456.789-**`; CNPJ, série e demais documentos só com os 4 últimos caracteres; telefone, e-mail e endereço ocultos. Vale também para os campos dentro de `owner_snapshot`, `firearm_snapshot` e `delivery_snapshot`. Cada Resource define `infolist()` com `TextEntry` mascarado, para o `viewer` nunca abrir o formulário. |
| F3-063 | A matriz dá conciliação só ao admin, mas o texto não restringe o ReconciliationAlertWidget; widgets descobertos aparecem para todos os papéis. O FilamentInfoWidget padrão do painel atual também sobra. | Widgets: `FirearmsPresentWidget`, `DpaBasePendingWidget` (entrada, saída e correção pendentes, a mais antiga primeiro) e `ReconciliationAlertWidget` (com `canView()` só para `admin`). Os dois primeiros usam o helper de máscara para `viewer`. Tirar o `FilamentInfoWidget` de `->widgets()` no `AdminPanelProvider`. |
| F3-064 | A arquitetura 5.3 pede busca de série normalizada e de CPF/CNPJ 'com ou sem máscara'; o guia omite, e sem normalizar o termo a busca por '123.456.789-09' não acha o valor gravado só com dígitos. | Filtros: armas por série (termo normalizado como na gravação: maiúsculas, sem espaços), marca, modelo, dono e "na oficina agora"; donos por nome, telefone e CPF/CNPJ, com ou sem máscara (o termo é reduzido a dígitos antes de buscar); OS por código, série, dono, período, status, operador e "pendente no DPA-BASE". |
| F3-065 | Viável: o Login do Filament dispara Illuminate\Auth\Events\Failed (também para usuário inativo) e o SessionGuard dispara Login. Mas o evento Failed carrega as credenciais digitadas, inclusive a senha, e o texto não proíbe gravá-las. | Eventos de auditoria: `custody.dpa_base_marked` e `custody.dpa_base_fixed` (só ids e o código da OS); `auth.login` e `auth.failed` por listeners de `Illuminate\Auth\Events\Login` e `Illuminate\Auth\Events\Failed`, gravando só o id do usuário (se houver) e o IP, nunca `$event->credentials`. |
| F3-067 | A ideia segue P4, mas: o provider deve ler config('company.*') e não env() (a Fase 5 roda php artisan optimize, que faz config:cache); o painel atual usa Color::Amber, que não é neutro; e o caminho do logo difere entre o ambiente portátil (D11) e o PC do cliente, então precisa ser relativo a public/ (serve para brandLogo com asset() e para o dompdf com public_path()). _(2ª revisão: No .env, um valor sem aspas que começa com `#` vira comentário no phpdotenv (EntryParser, estado INITIAL com '#'). Por isso `COMPANY_PRIMARY_COLOR=#1e293b` fica vazio e cai em Color::Slate sem nenhum aviso. Escrever `COMPANY_PRIMARY_COLOR="#1e293b"` e dizer isso no .env.example.)_ | Tema neutro: no `AdminPanelProvider`, `->colors(['primary' => config('company.primary_color') ?: Color::Slate])` (o Filament 5 aceita hex direto) e `->brandLogo(config('company.logo_path') ? asset(config('company.logo_path')) : null)`, com `COMPANY_LOGO_PATH` relativo a `public/` (ex.: `images/logo.png`), o mesmo usado pelos PDFs via `public_path()`. Nunca `env()` fora de `config/`. **Depende da identidade visual do cliente** para a identidade final. |
| F4-004 | Só cobre a OS com status reversed; o termo de entrega de uma saída estornada (a OS volta a open, D8) também precisa sair marcado, e sem teste esse caso passa despercebido. | OS estornada (entrada estornada) e termo de entrega de saída estornada saem com a marca d'água "DOCUMENTO ESTORNADO" e o motivo do estorno. |
| F4-017 | Depois do estorno de uma saída, a OS volta a open e o CHECK zera delivered_*, service_performed e a guia de retorno; a reimpressão do termo de entrega só funciona se ler o delivery_snapshot imutável do movimento de saída (D8). | **Termo de entrega** (`/os/{order}/termo-entrega[.pdf]`): tudo do recebimento, mais o serviço realizado, a data e hora de saída, quem retirou (nome, CPF e documento), a guia de retorno se houver, e as assinaturas. Os dados da saída vêm do `delivery_snapshot` e do `occurred_at` do último movimento `out` normal da OS (não das colunas `delivered_*`, que o estorno da saída limpa). Sem movimento `out`, a rota responde 404. |
| F4-018 | Falta dizer de onde vem o motivo (fica em firearm_movements.reversal_reason, não na OS) e que a saída estornada também leva a marca, senão a implementação só olha status = reversed. | Sai com a marca d'água "DOCUMENTO ESTORNADO" e o motivo (`reversal_reason` do movimento de estorno): os dois termos quando a OS tem `status = 'reversed'`, e o termo de entrega quando o `out` que ele mostra foi estornado. A marca é um elemento `position: fixed` (repete em todas as páginas no dompdf). Toda impressão e reimpressão grava `term.printed`, só com o id e o código da OS. |
| F4-019 | O critério F4-003 manda conferir "os campos listados no passo 5", mas o passo não lista nenhum; e o número total de páginas no dompdf 3.1 não sai por CSS (não há counter(pages)), só pelo canvas, sem precisar ligar enable_php. | **Livro de entrada e saída por período** em PDF: um movimento por linha, em ordem cronológica (`occurred_at`, `id`), com data e hora, tipo (entrada, saída ou estorno, com o motivo), código da OS, dono (nome e CPF/CNPJ do `owner_snapshot`), arma (tipo, marca, modelo, calibre, série e registro do `firearm_snapshot`), CRAF, guia ou porte e, na saída, quem retirou e a guia de retorno (do `delivery_snapshot`). Páginas numeradas com `$pdf->getDomPDF()->getCanvas()->page_text(..., "Página {PAGE_NUM} de {PAGE_COUNT}", ...)` depois do render (sem ligar `enable_php`) e espaço para rubrica. Grava `book.printed` (só o período). O livro físico e o DPA-BASE continuam até a DELEARM dizer o contrário. |
| F4-025 | No Laravel 13 o middleware auth manda o visitante para route('login'), que não existe (o login é do Filament): quem abrir um termo sem sessão, ou um arquivado cuja sessão vira visitante, cai em erro 500 "Route [login] not defined". | **Segurança das rotas fora do painel** (`TermController` e `ReportExportController`): em `routes/web.php`, um grupo com `auth` e um middleware que exige `is_active && ! trashed()` (403), mais as Policies da matriz. Em `bootstrap/app.php`, `$middleware->redirectGuestsTo(fn () => route('filament.admin.auth.login'))`. O `viewer` só acessa os relatórios 1, 3 e 4 em CSV/XLSX mascarados; termos, livro (em qualquer formato) e PDFs dão 403. |
| F5-011 | O Agendador chama powershell.exe (Windows PowerShell 5.1), mas o desenvolvimento usa pwsh 7; o 5.1 lê .ps1 sem BOM como ANSI e não tem recursos do 7 (&&, ternário), então o script pode passar no teste e quebrar na tarefa. _(2ª revisão: O .editorconfig do projeto tem `[*] charset = utf-8` (sem BOM), e editores que o respeitam salvam o .ps1 sem BOM, desfazendo a exigência deste bloco. Acrescentar `[*.ps1] charset = utf-8-bom` ao .editorconfig, que é versionado.)_ | Escrever e versionar `scripts\backup-db.ps1`, compatível com o Windows PowerShell 5.1 (o `powershell.exe` do Agendador; sem `&&`, `\|\|` nem ternário) e salvo em UTF-8 **com BOM** (sem BOM, o 5.1 lê os acentos como ANSI), que: |
| F5-012 | Com os caminhos do cliente fixos no topo, o script não roda no ambiente portátil (D11: pg_dump em ambiente\pgsql\bin, gpg em ambiente\GnuPG\bin, dados em ambiente\dados, backups em ambiente\backups, código em sistema-estoque\), e F5-022 manda testá-lo lá. | define no topo, como parâmetros (`param(...)`) com o padrão do PC do cliente (6.2), os caminhos de `pg_dump.exe`, `gpg.exe`, da pasta de dados (`C:\ProgramData\SistemaEstoque`: `gnupg\`, `tmp\`, `logs\`, `pgpass.conf`), da pasta de backups (`C:\Backups\SistemaEstoque`) e do código (padrão: a pasta pai de `$PSScriptRoot`), e faz `$env:PGPASSFILE = Join-Path $Dados 'pgpass.conf'`; no desenvolvimento, passar os caminhos de `ambiente\` (D11). Os itens seguintes usam essas variáveis, nunca o caminho escrito; |
| F5-013 | No desenvolvimento o tmp\ equivalente é ambiente\dados\tmp, que o ativar.ps1 também usa como TEMP da sessão (e o restore-test cria a pasta dele em %TEMP%); apagar 'qualquer sobra' ali apaga arquivos de outros processos. | apaga logo no início só as sobras do próprio backup em `tmp\` (`estoque.dump`, `pacote.tar`, `*.tar.gpg`), deixadas por uma queda de energia que pulou o `finally`; |
| F5-014 | Faltam o nome do dump e a estrutura do tar que o restore-test espera (estoque.dump na raiz), e no PowerShell 5.1 a falha de um programa nativo não dispara o catch: sem conferir $LASTEXITCODE, um pg_dump que falhou vira backup 'com sucesso'. _(2ª revisão: No ajuste, `-f tmp\estoque.dump` e `-C tmp` são relativos, mas a tarefa de backup não tem 'Iniciar em' (F5-052), então o diretório atual é System32 e o pg_dump falha por falta de acesso. Usar sempre o caminho completo vindo do parâmetro (por exemplo `"$Dados\tmp\estoque.dump"` e `-C "$Dados\tmp"`).)_ | gera o dump com `pg_dump.exe -Fc -Z 6 -h 127.0.0.1 -U estoque_user -d estoque -f tmp\estoque.dump` e empacota com `tar.exe -cf tmp\pacote.tar -C tmp estoque.dump -C <código> .env storage\app` (o `restore-test.ps1` espera `estoque.dump` na raiz do pacote); depois de `pg_dump`, `tar` e `gpg`, confere `$LASTEXITCODE` e lança erro se não for 0 (sem `2>&1` junto com `$ErrorActionPreference = 'Stop'`, que transforma aviso em erro no 5.1); |
| F5-016 | Move + icacls /reset está certo, mas a cópia para o OneDrive não passa pela retenção (item 7) e cresce sem limite, até lotar o OneDrive; ela precisa vir depois da retenção e espelhar a pasta. | move o `.tar.gpg` para `C:\Backups\SistemaEstoque\diario\` e roda `icacls <arquivo> /reset`; com OneDrive, **depois da retenção (item 7)**, espelha `C:\Backups\SistemaEstoque` numa subpasta do OneDrive da conta do balcão, onde `svc-estoque` tenha Modificar, com `robocopy <origem> <subpasta> /MIR /R:2 /W:5` (código de saída 8 ou mais é erro), para a retenção valer também na nuvem; |
| F5-017 | Além do pacote, o estoque.dump também fica em claro em tmp\ e precisa sair no finally (senão espera até a próxima execução, legível por administradores). | apaga num bloco `finally` tudo que ficou em claro em `tmp\` (`estoque.dump` e `pacote.tar`), e também o `.tar.gpg` se ele não chegou a ser movido; |
| F5-019 | O widget de F5-021 depende do formato do backup.log, que não está definido, e o script precisa registrar também os erros (no catch), não só o sucesso. _(2ª revisão: No PowerShell 5.1, Add-Content grava em ANSI por padrão e `>>`/Out-File em UTF-16LE, e o widget em PHP não leria esta última. Fixar `Add-Content -Encoding UTF8`, que põe BOM na primeira linha, e fazer o widget ignorar o BOM. Ou gravar a mensagem de erro só em ASCII.)_ | registra o resultado, inclusive os erros (no `catch`), em `logs\backup.log` (no cliente, `C:\ProgramData\SistemaEstoque\logs\backup.log`), uma linha por execução no formato `AAAA-MM-DD HH:MM:SS;OK;<arquivo>` ou `AAAA-MM-DD HH:MM:SS;ERRO;<mensagem>`, que é o que o widget lê. |
| F5-020 | O modelo da 6.4/RT-004 fixa C:\Program Files\PostgreSQL\16\bin, C:\Program Files\GnuPG\bin e C:\php84, que não existem no ambiente portátil, e F5-022 manda testá-lo no desenvolvimento. | Escrever e versionar `scripts\restore-test.ps1` (seção Rotina), com `$pg`, `$gpg`, o `php.exe`, o `artisan`, o arquivo `.tar.gpg` e o caminho da chave privada como parâmetros com o padrão do cliente, para rodar também no ambiente portátil (D11). Mesmas regras de 5.1 e BOM do `backup-db.ps1`. |
| F5-021 | O caminho do backup.log difere entre cliente e desenvolvimento (ambiente\dados\logs) e precisa vir de configuração; falta também acender quando o log não existe. _(2ª revisão: O widget lê o caminho por uma chave de config (por exemplo `config/backup.php` => 'log_path' => env('BACKUP_LOG_PATH', ...)), nunca env() direto, porque o cliente roda `php artisan optimize` (config:cache). É a mesma regra de F3-067 e F4-010.)_ | Aviso de falha de backup: widget do `admin` que lê o `backup.log` no caminho de `BACKUP_LOG_PATH` (no `.env` e no `.env.example`, padrão `C:\ProgramData\SistemaEstoque\logs\backup.log`) e acende quando o último `OK` tem mais de 1 dia útil, quando a última linha é `ERRO` ou quando o arquivo não existe. Com teste. |
| F5-022 | O teste precisa reproduzir o Agendador (powershell.exe 5.1) com os caminhos do portátil e exercitar a retenção, que um teste de um dia não alcança; e falta a pendência da D11 (tirar do PATH do sistema a entrada do Gpg4win), marcada para a Fase 5. | Testar os dois scripts no PC de desenvolvimento com `powershell.exe -NoProfile -ExecutionPolicy Bypass -File ...` (igual à tarefa) e os caminhos de `ambiente\` (D11), com um par de chaves de teste: a pública em `ambiente\dados\gnupg`, a privada só no keyring descartável do `restore-test.ps1`. Testar a retenção com arquivos de datas simuladas (semana, mês e ano anteriores). 5. (novo) Pendência da D11: remover do PATH do sistema a entrada que o instalador do Gpg4win pôs, apontando para `ambiente\GnuPG\bin` (pede UAC; os scripts usam caminho completo e o `ativar.ps1` liga o PATH da sessão). |
| F5-024 | A Fase 0 executada foi a portátil (D11), então 'passos 1 e 2 da Fase 0' é ambíguo; no cliente vale o layout da 6.2 (serviços, C:\php84 no PATH do sistema com reinício, Git) e as versões de D10/D11, inclusive o VC++ 14.5x que o Apache VS18 exige (a 6.2 ainda diz VS17). | Fase 0 no PC do cliente, **só os passos 1 e 2** (pastas e instalações), na variante do cliente da arquitetura 6.2 (itens 0 a 4), não a portátil da D11: serviço `postgresql-x64-16`, `C:\php84` no PATH do sistema com reinício, Composer, Gpg4win e **Git**, sem o banco `estoque_test`. Versões de D10/D11: PHP 8.4.28 TS, Apache 2.4.71 VS18 (exige o Visual C++ v14 14.50 ou mais novo), PostgreSQL 16.16, Gpg4win 5.1.2 (gpg em `C:\Program Files\GnuPG\bin`). O Apache e as permissões vêm no item 5, depois que o código existir. |
| F5-026 | O .env.example ainda traz APP_NAME=Laravel (aparece no título e no nome do cookie de sessão) e não terá a chave do caminho do backup.log de que o widget precisa (F5-021). | Criar o `.env` a partir do `.env.example` e preencher: `APP_NAME` (nome da oficina), `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=http://<IP>:8080`, a senha do banco, `SESSION_LIFETIME=120`, `BACKUP_LOG_PATH=C:\ProgramData\SistemaEstoque\logs\backup.log` e as `COMPANY_*` definidas nas Fases 3 e 4. Conferir também `APP_LOCALE=pt_BR`, `DB_PORT=5432`, sessão e cache em `database` e fila `sync`. |
| F5-027 | O DatabaseSeeder ainda é o padrão do Laravel com User::factory(), que usa o Faker (só em require-dev): com --no-dev o `db:seed --force` quebra; e o AdminUserSeeder pede a senha na hora, então precisa de console interativo. | `composer install --no-dev --optimize-autoloader`, `php artisan key:generate`, `php artisan migrate --force`, `php artisan db:seed --force` (num console interativo: o `AdminUserSeeder` pede a senha do admin; o `DatabaseSeeder` chama só `RolesAndPermissionsSeeder` e `AdminUserSeeder`, sem factory, porque o Faker não vem com `--no-dev`) e `php artisan optimize`. |
| F5-028 | Os passos 4 e 5 nunca foram feitos na forma do cliente: os arquivos de deploy/windows têm caminhos do portátil (Define AMB/APPROOT, ErrorLog em ambiente\dados\logs, extension_dir e php-tmp em ambiente\) e o httpd.conf do desenvolvimento usa Listen 127.0.0.1:8080, que bloquearia o acesso da rede (F5-003). | Fase 0, passos 4 e 5 (Apache como serviço `Apache2.4` com logon de `svc-estoque`, conta e permissões da 6.3), adaptando os arquivos de `deploy/windows/` ao cliente: `Listen 8080` (não `127.0.0.1:8080`), `C:/php84`, `C:/apps/sistema-estoque`, `ErrorLog`/`CustomLog` em `C:/Apache24/logs`, `extension_dir`, `sys_temp_dir` e `upload_tmp_dir` em `C:/php84/ext` e `C:/ProgramData/SistemaEstoque/php-tmp`. Conferir `storage\`, `bootstrap\cache\` e `.env`. Valem as verificações da Fase 0, menos o teste com `estoque_test`. |
| F5-031 | O gpg gera chave com validade padrão (anos) se não for dito o contrário; quando ela vence, o `--encrypt` falha e o backup para. Falta dizer onde gerar e o certificado de revogação (lgpd.md prevê revogar a chave se vazar). | Gerar o par de chaves de backup **fora** do PC do cliente, num keyring descartável (`--homedir` numa pasta temporária), **sem data de expiração** (ou com a data anotada na Rotina para renovar antes). Exportar a pública (`--export --armor`), a privada com senha e o certificado de revogação; a privada e o certificado vão para o cofre do dono e para o pendrive offline, e o keyring descartável é apagado. |
| F5-033 | Formato e UTF-8 sem BOM corretos, mas a libpq exige escapar `:` e `\` na senha do pgpass; uma senha forte com esses caracteres faz o pg_dump pedir senha e a tarefa falhar. | Criar `C:\ProgramData\SistemaEstoque\pgpass.conf` (no Bloco de Notas, que salva em UTF-8 sem BOM) com uma linha `127.0.0.1:5432:estoque:estoque_user:<senha>`; se a senha tiver `:` ou `\`, escrever `\:` e `\\`. Ele herda as permissões fechadas da pasta. |
| F5-034 | O OneDrive só roda na sessão da conta do Windows logada; a arquitetura fala em 'OneDrive do dono', mas quem loga todo dia é a conta Padrão do balcão, então a subpasta tem de ser do OneDrive dessa conta (conectada à conta Microsoft do dono). | Sincronizar `C:\Backups\SistemaEstoque` com a nuvem, com histórico de versões ligado: o Google Drive sincroniza a pasta direto; o OneDrive usa a subpasta do passo 1.1.5, que fica no OneDrive da conta Padrão do balcão (entrando com a conta Microsoft do dono). Os dois só enviam com essa conta logada no Windows. |
| F5-053 | O XML exportado no cliente cai num clone que não volta para o desenvolvimento (nenhum remoto, ver F5-025) e fica como arquivo não rastreado em C:\apps; precisa ir para o repositório de desenvolvimento e ser commitado. | Exportar as duas tarefas em XML (sem senha; só o nome da conta), levar para `deploy/windows/` no repositório do desenvolvimento e fazer commit. Depois, **reiniciar o Windows** e conferir que a "Próxima execução" do `schedule` está no máximo 1 minuto à frente. |
| F5-056 | A ideia é a da 6.3, mas falta o comando: desligar a hibernação também desliga a Inicialização rápida, que transforma 'desligar' em hibernar e impede o gatilho 'Ao iniciar o sistema' do schedule de disparar no dia seguinte (o PC pode ficar desligado à noite). | Plano de energia sem suspensão nem hibernação, como administrador: `powercfg /change standby-timeout-ac 0` e `powercfg /hibernate off` (este também desliga a Inicialização rápida, para que todo ligar seja um boot e dispare o gatilho do `schedule`); horário ativo do Windows Update cobrindo o expediente. |
| F5-060 | Falta guardar a chave de recuperação da Criptografia do dispositivo (vai para a conta Microsoft de quem ativou; sem ela, troca de placa-mãe ou de TPM tranca o disco) e registrar o aceite de risco em docs/lgpd.md, como pede a 6.3. | Ligar a Criptografia do dispositivo, se o hardware suportar, e guardar a chave de recuperação (conta Microsoft do dono e cofre); senão, o cliente aceita o risco por escrito e isso fica registrado em `docs/lgpd.md`. |
| F5-063 | Segue a decisão 10, mas essas entradas novas aparecem como pendentes no DPA-BASE (D1); as que a oficina já lançou na PF antes da implantação precisam ser marcadas, senão o operador lança de novo. | Registrar as armas que já estão na bancada como entradas novas, com "em custódia desde DD/MM/AAAA" no serviço solicitado, e marcar "Lançado no DPA-BASE" nas que já foram lançadas na PF antes da implantação. |
| RT-004 | Os caminhos batem com o cliente (Gpg4win 5 põe o GnuPG em C:\Program Files\GnuPG\bin), mas o script precisa ser testado no desenvolvimento (F5-022) e lá os binários ficam em ambiente\ (D11). E o Windows PowerShell não para quando um .exe falha: gpg, createdb ou pg_restore com erro deixam o teste seguir e a conciliação rodar num banco vazio ou velho, dando falso "sem divergências". _(2ª revisão: O ajuste fixa as variáveis no topo e diz que no desenvolvimento se usam os caminhos de ambiente\, o que leva a editar o script. Isso contradiz F5-020 e F5-012, que pedem param() com o padrão do cliente. Unificar: param($Pg, $Gpg, $Php, $App, ...) com o padrão do cliente, e no desenvolvimento passar os caminhos de ambiente\ como argumentos, sem editar o script.)_ | Os programas são chamados pelo caminho completo, definidos uma vez no topo: `$pg = 'C:\Program Files\PostgreSQL\16\bin'`, `$gpg = 'C:\Program Files\GnuPG\bin'` (ou o caminho do 4.x), `$php = 'C:\php84\php.exe'` e `$app = 'C:\apps\sistema-estoque'`; no desenvolvimento (D11), `ambiente\pgsql\bin`, `ambiente\GnuPG\bin`, `ambiente\php84\php.exe` e `sistema-estoque`. Depois de cada programa, `if ($LASTEXITCODE -ne 0) { throw "<passo> falhou" }`. Os comandos do banco usam `-h 127.0.0.1 -U postgres`, e a senha do `postgres` é digitada quando pedida. |
| RT-006 | Com nome aleatório, uma queda de energia no meio do teste pula o finally e deixa em %TEMP% a chave privada e o dump em claro para sempre; o backup-db.ps1 já resolve isso limpando sobras no início, e o restore-test deve fazer o mesmo. | Antes de tudo, apagar sobras de testes anteriores (`Get-ChildItem $env:TEMP -Directory -Filter 'restore-estoque*' \| Remove-Item -Recurse -Force`) e rodar `dropdb --if-exists estoque_teste_restore`. Depois, criar a pasta temporária `$t` (`restore-estoque-<aleatório>`) em `%TEMP%`, fora da pasta sincronizada, e dentro dela o keyring descartável `$g`. |
| RT-024 | Na segunda atualização, C:\php84-anterior já existe e o Rename-Item falha no meio da manutenção. | Apagar o `C:\php84-anterior` da atualização passada, renomear `C:\php84` para `C:\php84-anterior`, extrair o zip TS novo, copiar o `php.ini`, `C:\php84\php.exe -m`. Para voltar atrás, renomear as pastas de novo. |
| RT-028 | O Apache Lounge 2.4.71 já é compilado com VS18 (D11), enquanto a 6.2 fala em VS17: um build novo de Apache ou PHP pode exigir um Visual C++ Redistributable v14 mais recente, e sem ele o httpd -t falha por DLL. | Reaplicar as permissões em `C:\Apache24` e o Modificar em `logs\`. Antes de trocar Apache ou PHP, instalar o Visual C++ Redistributable v14 x64 mais recente (o Apache Lounge 2.4.71 é VS18). |
| RT-033 | Igual à 6.5. O composer install roda filament:upgrade no post-autoload-dump e o optimize do Laravel 13 inclui filament:optimize. _(2ª revisão: O repositório não tem remoto (conflito F5-025), então o `git pull` como escrito não tem de onde buscar, e o bloco não pode ficar OK. Com a decisão do bundle: copiar o bundle novo por cima do caminho fixo (o origin do clone) e rodar `git pull --ff-only`, depois `composer install --no-dev`, `migrate --force` e `optimize`. Nunca commitar no cliente: o que nasce lá, como o XML de F5-053, volta para o repositório de desenvolvimento.)_ |  |

## Segunda revisão (subagente revisor independente; o agy travou e foi parado)

Achados: 14. Blocos com status alterado: 1 (RT-033: OK → ajustar).

| Bloco | Status final | Achado e correção |
|---|---|---|
| F1-046 | mantido | O logExcept do activitylog 5 compara nomes exatos (array_diff em LogsActivity::attributesToBeLogged), então `address_*` não exclui nada. Listar as colunas uma a uma: address_street, address_number, address_complement, address_district, address_city, address_state e zip_code. Sem isso, a ação de apagar o contato (F3-061) grava o endereço antigo em attribute_changes.old. |
| F1-052 | mantido | A troca do DatabaseSeeder (tirar o User::factory() do Laravel e chamar só RolesAndPermissionsSeeder e AdminUserSeeder) tem de entrar já na Fase 1, não só em F5-027: no desenvolvimento o Faker existe e a quebra só apareceria no cliente. Além disso, o AdminUserSeeder não deve pular em silêncio fora dos testes: sem terminal interativo, ele deve falhar com mensagem, senão o cliente fica sem admin. |
| F2-027 | mantido | No mesmo processo, a segunda conexão não pode tocar linhas que a Action já travou: o INSERT em service_orders pede FOR KEY SHARE na arma (FK), que conflita com o FOR UPDATE, e o teste trava para sempre. Fazer a inserção concorrente antes do lock, ou provocar o 23505 direto, e pôr `SET lock_timeout` na segunda conexão. |
| F3-057 | mantido | Com strictAuthorization, método faltando dá LogicException (erro 500), não acesso negado (vendor/filament/filament/src/helpers.php). A lista não tem `restoreAny`, que o RestoreBulkAction gerado com --soft-deletes consulta para Owner, Firearm e User (Pages/Page.php). Também faltam `replicate` e `reorder` se forem usados, e cada ação própria com ->authorize('x') precisa do método x na Policy. |
| F3-058 | mantido | Com o strictAuthorization de F3-057, um relation manager de movimentos chama authorize('viewAny', FirearmMovement) (RelationManager::canViewForRecord) e dá LogicException se não houver policy. É preciso criar uma FirearmMovementPolicy só de leitura (create, update e delete sempre false) ou mostrar os movimentos no infolist da OS. |
| F3-067 | mantido | No .env, um valor sem aspas que começa com `#` vira comentário no phpdotenv (EntryParser, estado INITIAL com '#'). Por isso `COMPANY_PRIMARY_COLOR=#1e293b` fica vazio e cai em Color::Slate sem nenhum aviso. Escrever `COMPANY_PRIMARY_COLOR="#1e293b"` e dizer isso no .env.example. |
| GERAL-1 | mantido | Regras de aspas no .env para F4-010, F5-026 e F5-021: com espaço, o valor vai entre aspas duplas (APP_NAME, COMPANY_NAME, COMPANY_ADDRESS), senão o phpdotenv dá 'unexpected whitespace' e o app não sobe. Já caminhos com `\` (BACKUP_LOG_PATH) vão sem aspas ou com aspas simples, porque entre aspas duplas `\P` e `\l` são escapes inválidos e também derrubam o app. |
| F5-011 | mantido | O .editorconfig do projeto tem `[*] charset = utf-8` (sem BOM), e editores que o respeitam salvam o .ps1 sem BOM, desfazendo a exigência deste bloco. Acrescentar `[*.ps1] charset = utf-8-bom` ao .editorconfig, que é versionado. |
| F5-014 | mantido | No ajuste, `-f tmp\estoque.dump` e `-C tmp` são relativos, mas a tarefa de backup não tem 'Iniciar em' (F5-052), então o diretório atual é System32 e o pg_dump falha por falta de acesso. Usar sempre o caminho completo vindo do parâmetro (por exemplo `"$Dados\tmp\estoque.dump"` e `-C "$Dados\tmp"`). |
| F5-019 | mantido | No PowerShell 5.1, Add-Content grava em ANSI por padrão e `>>`/Out-File em UTF-16LE, e o widget em PHP não leria esta última. Fixar `Add-Content -Encoding UTF8`, que põe BOM na primeira linha, e fazer o widget ignorar o BOM. Ou gravar a mensagem de erro só em ASCII. |
| F5-021 | mantido | O widget lê o caminho por uma chave de config (por exemplo `config/backup.php` => 'log_path' => env('BACKUP_LOG_PATH', ...)), nunca env() direto, porque o cliente roda `php artisan optimize` (config:cache). É a mesma regra de F3-067 e F4-010. |
| F5-025 | mantido | A decisão (git bundle pelo pendrive) é boa e mantém o código fora da nuvem. Para fechar: gerar bundle completo e conferir (`git bundle create sistema-estoque.bundle main` + `git bundle verify`), clonar com `git clone -b main <bundle> C:\apps\sistema-estoque` (sem HEAD no bundle, o clone pode ficar sem checkout) e copiar o bundle para um caminho fixo (ex.: C:\apps\sistema-estoque.bundle) antes de clonar e de cada atualização, para o origin não depender da letra do pendrive. Registrar também na 6.2 item 4 da arquitetura, que fala em git clone, e não só na 6.5. |
| RT-004 | mantido | O ajuste fixa as variáveis no topo e diz que no desenvolvimento se usam os caminhos de ambiente\, o que leva a editar o script. Isso contradiz F5-020 e F5-012, que pedem param() com o padrão do cliente. Unificar: param($Pg, $Gpg, $Php, $App, ...) com o padrão do cliente, e no desenvolvimento passar os caminhos de ambiente\ como argumentos, sem editar o script. |
| RT-033 | ajustar | O repositório não tem remoto (conflito F5-025), então o `git pull` como escrito não tem de onde buscar, e o bloco não pode ficar OK. Com a decisão do bundle: copiar o bundle novo por cima do caminho fixo (o origin do clone) e rodar `git pull --ff-only`, depois `composer install --no-dev`, `migrate --force` e `optimize`. Nunca commitar no cliente: o que nasce lá, como o XML de F5-053, volta para o repositório de desenvolvimento. |

## Todos os blocos

| Bloco | Status | Motivo |
|---|---|---|
| F1-001 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-002 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-003 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-004 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-005 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-006 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-007 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-008 | ajustar | O activitylog 5.1.6 publica uma única migration (create_activity_log_table), com properties e attribute_changes em json (não jsonb) e timestamps sem fuso; a pendência de D10 pode ser fechada. O Blueprint do Laravel 13 não gera índice parcial no PostgreSQL, então ele precisa de SQL bruto. |
| F1-009 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-010 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-011 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-012 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-013 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-014 | ajustar | A migration padrão de users usa timestamps() (timestamp sem fuso) e email->unique(); o modelo de dados exige TIMESTAMPTZ e só o índice parcial. |
| F1-015 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-016 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-017 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-018 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-019 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-020 | ajustar | Na v5 é uma migration só, e ela cria as duas colunas como json; sem editar, elas não ficam em JSONB. |
| F1-021 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-022 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-023 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-024 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-025 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-026 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-027 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-028 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-029 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-030 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-031 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-032 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-033 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-034 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-035 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-036 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-037 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-038 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-039 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-040 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-041 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-042 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-043 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-044 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-045 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-046 | ajustar | No activitylog 5, os defaults de LogOptions não registram nenhum atributo: só logExcept não grava mudança nenhuma, e o teste da LGPD passaria sem provar nada. É preciso logAll() + logExcept, e os namespaces mudaram. |
| F1-047 | ajustar | `tapActivity` não existe no activitylog 5: foi renomeado para `beforeActivityLogged($activity, $event)`. Com o nome antigo, o método nunca é chamado. |
| F1-048 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-049 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-050 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-051 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F1-052 | ajustar | O AdminUserSeeder pede a senha interativamente, então não pode rodar no seed dos testes (php artisan test não é interativo); as Fases 2 e 3 só precisam dos papéis nos testes. |
| F2-001 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-002 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-003 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-004 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-005 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-006 | ajustar | No PostgreSQL, depois de um erro a transação fica abortada (25P02) e o Laravel não repete 23505 (o retry é só para deadlock e serialização), então capturar dentro do callback não funciona. Sem dizer onde capturar, a conversão falha. |
| F2-007 | ajustar | Nenhuma Action cadastra dono (D6), então a validação do dígito verificador de CPF e CNPJ precisa de um lugar próprio que a Fase 3 (formulário) e a saída (CPF de quem retira) reutilizem. |
| F2-008 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-009 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-010 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-011 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-012 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-013 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-014 | ajustar | Faltam dois passos da arquitetura 3.2 que mudam o resultado: validar que o dono está ativo e trocar `owner_id` da arma só depois do lock. |
| F2-015 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-016 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-017 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-018 | ajustar | "Campos de entrega" é vago: o CHECK `chk_so_not_delivered` exige que `service_performed`, `return_transit_doc_*` e `dpa_base_exit_*` também fiquem nulos quando a OS volta a `open`. Se só limpar `delivered_*`, o estorno quebra no banco. |
| F2-019 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-020 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-021 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-022 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-023 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-024 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-025 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-026 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-027 | ajustar | Com o RefreshDatabase, cada teste roda dentro de uma transação que outra conexão não enxerga, e o Pest roda num processo só. A concorrência real não acontece como está escrito. |
| F2-028 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-029 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-030 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-031 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-032 | ajustar | Com RefreshDatabase, o erro do trigger aborta a transação do teste e qualquer consulta depois dele falha com 25P02. |
| F2-033 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-034 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-035 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-036 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-037 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-038 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-039 | OK | Correto e coerente com DECISOES.md, decisoes-arquitetura.md e docs/modelo-de-dados.md. |
| F2-040 | ajustar | O lgpd.md item 3 pede que nenhum valor apareça; conferir só os nomes de campos deixaria passar um CPF gravado em properties por um evento de negócio. |
| F3-001 | OK | Título. |
| F3-002 | OK | Coerente com a Fase 4, que confere termos, livro e exportações (F4-003 a F4-008). |
| F3-003 | OK | Cobre a matriz 4.1 da arquitetura para os 3 papéis. |
| F3-004 | ajustar | O ViewRecord do Filament sem infolist preenche o formulário com os valores crus no estado do Livewire (vão no HTML), e a busca global e os filtros também podem expor campos; a verificação precisa cobrir esses caminhos. |
| F3-005 | OK | Viável: o Login do Filament 5 chama canAccessPanel() antes de autenticar e o middleware Authenticate repete a checagem a cada requisição (403); usuário com SoftDeletes já não é achado pelo provider. |
| F3-006 | OK | Coerente com a arquitetura: exceções de domínio viram Notification::make()->danger(). |
| F3-007 | OK | Título. |
| F3-008 | OK | Cabeçalho da tabela. |
| F3-009 | OK | Cabeçalho da tabela. |
| F3-010 | OK | Cabeçalho da tabela. |
| F3-011 | OK | Cabeçalho da tabela. |
| F3-012 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-013 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-014 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-015 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-016 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-017 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-018 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-019 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-020 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-021 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-022 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-023 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-024 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-025 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-026 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-027 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-028 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-029 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-030 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-031 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-032 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-033 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-034 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-035 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-036 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-037 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-038 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-039 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-040 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-041 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-042 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-043 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-044 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-045 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-046 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-047 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-048 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-049 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-050 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-051 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-052 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-053 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-054 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-055 | OK | Igual à matriz 4.1 da arquitetura e a docs/lgpd.md (Quem acessa). |
| F3-056 | OK | Título. |
| F3-057 | ajustar | O model do activity_log fica em vendor (Spatie\Activitylog\Models\Activity), então a auto-descoberta não acha App\Policies\ActivityPolicy; sem policy, o Filament 5 (modo não estrito) libera o acesso, e operator/viewer veriam a auditoria. Métodos ausentes na policy (ex.: deleteAny) também liberam. |
| F3-058 | ajustar | O make:filament-resource do Filament 5 gera DeleteBulkAction na tabela; se não for removida e a policy não negar deleteAny, a OS fica apagável em lote. Para ActivityLogResource vale o mesmo, e ele não deve ter páginas de criar e editar. |
| F3-059 | OK | Coerente com a decisão 1 (uma arma por OS, 'nova OS para o mesmo dono') e D6 (o formulário cria o dono antes; a Action recebe dono existente). |
| F3-060 | ajustar | A ideia bate com docs/modelo-de-dados.md (campos editáveis), mas sem condições de visibilidade o 'Lançado (saída)' numa OS não entregue viola o CHECK chk_so_not_delivered e vira erro 500, contra F3-006. |
| F3-061 | ajustar | Coerente com docs/lgpd.md, mas 'endereço' precisa incluir zip_code (a lista única cita address_* e zip_code) e 'depois da devolução' precisa de regra verificável. |
| F3-062 | ajustar | Formato bate com docs/lgpd.md, mas a tela de detalhe precisa de infolist: sem ele, o ViewRecord preenche o formulário desabilitado e os valores crus vão para o estado do Livewire no HTML, mesmo com formatStateUsing. Os snapshots JSONB da OS também precisam passar pelo helper. |
| F3-063 | ajustar | A matriz dá conciliação só ao admin, mas o texto não restringe o ReconciliationAlertWidget; widgets descobertos aparecem para todos os papéis. O FilamentInfoWidget padrão do painel atual também sobra. |
| F3-064 | ajustar | A arquitetura 5.3 pede busca de série normalizada e de CPF/CNPJ 'com ou sem máscara'; o guia omite, e sem normalizar o termo a busca por '123.456.789-09' não acha o valor gravado só com dígitos. |
| F3-065 | ajustar | Viável: o Login do Filament dispara Illuminate\Auth\Events\Failed (também para usuário inativo) e o SessionGuard dispara Login. Mas o evento Failed carrega as credenciais digitadas, inclusive a senha, e o texto não proíbe gravá-las. |
| F3-066 | OK | Já vem pronto: o Login do Filament 5 faz rateLimit(5) por IP com janela de 60 s, e o Authenticate barra com 403 na próxima requisição quem perdeu canAccessPanel(); basta testar, sem limitador extra. |
| F3-067 | ajustar | A ideia segue P4, mas: o provider deve ler config('company.*') e não env() (a Fase 5 roda php artisan optimize, que faz config:cache); o painel atual usa Color::Amber, que não é neutro; e o caminho do logo difere entre o ambiente portátil (D11) e o PC do cliente, então precisa ser relativo a public/ (serve para brandLogo com asset() e para o dompdf com public_path()). |
| F4-001 | OK | Título da fase, igual à arquitetura 8 (Fase 4). |
| F4-002 | OK | Introdução dos critérios de saída. |
| F4-003 | OK | Viável: o config do barryvdh/laravel-dompdf 3.1 já vem com default_paper_size a4 e retrato. |
| F4-004 | ajustar | Só cobre a OS com status reversed; o termo de entrega de uma saída estornada (a OS volta a open, D8) também precisa sair marcado, e sem teste esse caso passa despercebido. |
| F4-005 | OK | Eventos term.printed e book.printed estão na lista de auditoria da arquitetura 4.2. |
| F4-006 | OK | Coerente com a matriz 4.1 e com docs/lgpd.md (viewer: só relatórios 1, 3 e 4 em CSV/XLSX mascarados; o livro em qualquer formato dá 403, como F4-025 detalha). |
| F4-007 | OK | Coerente com 4.4. No navegador, o arquivado nem chega ao middleware: o EloquentUserProvider não carrega usuário com soft delete e ele vira visitante (vai para o login); o 403 aparece no teste com actingAs e para o desativado. O redirecionamento do visitante é tratado em F4-025. |
| F4-008 | OK | Coerente com 4.3 (relatórios históricos com withTrashed()). |
| F4-009 | OK | Título. |
| F4-010 | OK | As 7 chaves existem no .env.example e em config/company.php (as de logo e cor são da Fase 3); F5-026 leva os valores para o cliente. Como produção roda php artisan optimize, as views devem ler config('company.*'), nunca env(). |
| F4-011 | OK | Igual à arquitetura 5.1; "[.pdf]" é notação para duas rotas (HTML A4 e PDF). |
| F4-012 | OK | Igual à arquitetura 5.1. |
| F4-013 | OK | Os campos existem em owner_snapshot e firearm_snapshot (inclui registry_system e registry_number). |
| F4-014 | OK | Campos craf_*, transit_doc_* e transit_doc_archived existem; validade nula = sem vencimento. |
| F4-015 | OK | Igual à arquitetura 5.1. |
| F4-016 | OK | Igual a docs/lgpd.md (aviso em 2 linhas com COMPANY_PRIVACY_CONTACT). |
| F4-017 | ajustar | Depois do estorno de uma saída, a OS volta a open e o CHECK zera delivered_*, service_performed e a guia de retorno; a reimpressão do termo de entrega só funciona se ler o delivery_snapshot imutável do movimento de saída (D8). |
| F4-018 | ajustar | Falta dizer de onde vem o motivo (fica em firearm_movements.reversal_reason, não na OS) e que a saída estornada também leva a marca, senão a implementação só olha status = reversed. |
| F4-019 | ajustar | O critério F4-003 manda conferir "os campos listados no passo 5", mas o passo não lista nenhum; e o número total de páginas no dompdf 3.1 não sai por CSS (não há counter(pages)), só pelo canvas, sem precisar ligar enable_php. |
| F4-020 | OK | Viável: openspout 4.33 tem openToFile/openToBrowser para gravar em php://output dentro de response()->streamDownload, lendo com lazyById(); coerente com 5.4 e 4.3. |
| F4-021 | OK | Igual ao relatório 1 da arquitetura 5.4. |
| F4-022 | OK | Relatório 2 da 5.4; o PDF é o mesmo livro do passo 5 (sem acesso para viewer). |
| F4-023 | OK | Relatório 3 da 5.4 (todas as OS do dono, withTrashed). |
| F4-024 | OK | Relatório 4 da 5.4; a busca pela série normalizada pega também armas arquivadas e recadastradas. |
| F4-025 | ajustar | No Laravel 13 o middleware auth manda o visitante para route('login'), que não existe (o login é do Filament): quem abrir um termo sem sessão, ou um arquivado cuja sessão vira visitante, cai em erro 500 "Route [login] not defined". |
| F5-001 | OK | Título da fase, igual à arquitetura 8 (Fase 5 — Backup e implantação). |
| F5-002 | OK | Introduz as verificações de pronto, que de fato só fazem sentido no PC do cliente (serviços, svc-estoque). |
| F5-003 | OK | Serviços Automáticos sobem sem login e a regra de firewall libera a 8080 na sub-rede; verificação viável no Windows 11 Home. |
| F5-004 | OK | Coerente com listen_addresses = 'localhost' e pg_hba só em 127.0.0.1/::1; Test-NetConnection falha como esperado. |
| F5-005 | OK | Horários, pasta e cifragem batem com 6.3/6.4; a chegada na nuvem depende de login, o que a seção 3 já registra. |
| F5-006 | OK | Caminho do Gpg4win 5.1.2 no cliente (C:\Program Files\GnuPG\bin) e o --kill all logo depois seguem a 6.4; os acentos graves duplicados são artefato da extração dos blocos. |
| F5-007 | OK | O reconcile das 12:00 grava em firearm_reconciliations a cada execução (só com ids), então o registro novo é uma prova válida do schedule. |
| F5-008 | OK | Primeiro ensaio de restauração com o dono (que tem a chave privada) é coerente com a 6.4 e a Rotina (RT-003 a RT-013). |
| F5-009 | OK | Verifica o aviso exigido pela arquitetura 8 (Fase 5). |
| F5-010 | OK | Título da parte que roda na máquina de desenvolvimento (ambiente portátil, D11). |
| F5-011 | ajustar | O Agendador chama powershell.exe (Windows PowerShell 5.1), mas o desenvolvimento usa pwsh 7; o 5.1 lê .ps1 sem BOM como ANSI e não tem recursos do 7 (&&, ternário), então o script pode passar no teste e quebrar na tarefa. |
| F5-012 | ajustar | Com os caminhos do cliente fixos no topo, o script não roda no ambiente portátil (D11: pg_dump em ambiente\pgsql\bin, gpg em ambiente\GnuPG\bin, dados em ambiente\dados, backups em ambiente\backups, código em sistema-estoque\), e F5-022 manda testá-lo lá. |
| F5-013 | ajustar | No desenvolvimento o tmp\ equivalente é ambiente\dados\tmp, que o ativar.ps1 também usa como TEMP da sessão (e o restore-test cria a pasta dele em %TEMP%); apagar 'qualquer sobra' ali apaga arquivos de outros processos. |
| F5-014 | ajustar | Faltam o nome do dump e a estrutura do tar que o restore-test espera (estoque.dump na raiz), e no PowerShell 5.1 a falha de um programa nativo não dispara o catch: sem conferir $LASTEXITCODE, um pg_dump que falhou vira backup 'com sucesso'. |
| F5-015 | OK | Comando igual ao da 6.4 e viável com só a chave pública (--trust-model always); o homedir vem da variável do topo (F5-012). |
| F5-016 | ajustar | Move + icacls /reset está certo, mas a cópia para o OneDrive não passa pela retenção (item 7) e cresce sem limite, até lotar o OneDrive; ela precisa vir depois da retenção e espelhar a pasta. |
| F5-017 | ajustar | Além do pacote, o estoque.dump também fica em claro em tmp\ e precisa sair no finally (senão espera até a próxima execução, legível por administradores). |
| F5-018 | OK | Retenção 7/4/3 + anual sem expiração com promoção na primeira execução do período, igual à 6.4 e à D3. |
| F5-019 | ajustar | O widget de F5-021 depende do formato do backup.log, que não está definido, e o script precisa registrar também os erros (no catch), não só o sucesso. |
| F5-020 | ajustar | O modelo da 6.4/RT-004 fixa C:\Program Files\PostgreSQL\16\bin, C:\Program Files\GnuPG\bin e C:\php84, que não existem no ambiente portátil, e F5-022 manda testá-lo no desenvolvimento. |
| F5-021 | ajustar | O caminho do backup.log difere entre cliente e desenvolvimento (ambiente\dados\logs) e precisa vir de configuração; falta também acender quando o log não existe. |
| F5-022 | ajustar | O teste precisa reproduzir o Agendador (powershell.exe 5.1) com os caminhos do portátil e exercitar a retenção, que um teste de um dia não alcança; e falta a pendência da D11 (tirar do PATH do sistema a entrada do Gpg4win), marcada para a Fase 5. |
| F5-023 | OK | Título; a partir daqui tudo roda no PC do cliente, no layout da 6.2. |
| F5-024 | ajustar | A Fase 0 executada foi a portátil (D11), então 'passos 1 e 2 da Fase 0' é ambíguo; no cliente vale o layout da 6.2 (serviços, C:\php84 no PATH do sistema com reinício, Git) e as versões de D10/D11, inclusive o VC++ 14.5x que o Apache VS18 exige (a 6.2 ainda diz VS17). |
| F5-025 | conflito | O repositório só existe localmente (branches main e fase-0, nenhum remoto), então não há de onde fazer `git clone` no cliente, nem de onde o `git pull` da Rotina (RT-033) buscaria; além disso, o Git no cliente não foi instalado por nenhuma Fase 0 executada (só a portátil). |
| F5-026 | ajustar | O .env.example ainda traz APP_NAME=Laravel (aparece no título e no nome do cookie de sessão) e não terá a chave do caminho do backup.log de que o widget precisa (F5-021). |
| F5-027 | ajustar | O DatabaseSeeder ainda é o padrão do Laravel com User::factory(), que usa o Faker (só em require-dev): com --no-dev o `db:seed --force` quebra; e o AdminUserSeeder pede a senha na hora, então precisa de console interativo. |
| F5-028 | ajustar | Os passos 4 e 5 nunca foram feitos na forma do cliente: os arquivos de deploy/windows têm caminhos do portátil (Define AMB/APPROOT, ErrorLog em ambiente\dados\logs, extension_dir e php-tmp em ambiente\) e o httpd.conf do desenvolvimento usa Listen 127.0.0.1:8080, que bloquearia o acesso da rede (F5-003). |
| F5-029 | OK | Login individual por pessoa, coerente com a matriz de papéis e a auditoria. |
| F5-030 | OK | Título. |
| F5-031 | ajustar | O gpg gera chave com validade padrão (anos) se não for dito o contrário; quando ela vence, o `--encrypt` falha e o backup para. Falta dizer onde gerar e o certificado de revogação (lgpd.md prevê revogar a chave se vazar). |
| F5-032 | OK | Só a pública no keyring do servidor e --kill all depois, como a 6.4; o Gpg4win põe C:\Program Files\GnuPG\bin no PATH do sistema do cliente, então gpgconf resolve no console do administrador. |
| F5-033 | ajustar | Formato e UTF-8 sem BOM corretos, mas a libpq exige escapar `:` e `\` na senha do pgpass; uma senha forte com esses caracteres faz o pg_dump pedir senha e a tarefa falhar. |
| F5-034 | ajustar | O OneDrive só roda na sessão da conta do Windows logada; a arquitetura fala em 'OneDrive do dono', mas quem loga todo dia é a conta Padrão do balcão, então a subpasta tem de ser do OneDrive dessa conta (conectada à conta Microsoft do dono). |
| F5-035 | OK | Cópia 3 offline como na regra 3-2-1 da 6.4. |
| F5-036 | OK | Título. |
| F5-037 | OK | Igual à 6.3 item 4; senha armazenada uma vez dá à conta 'logon como lote' no Windows 11 Home sem secpol. |
| F5-038 | OK | Cabeçalho de tabela. |
| F5-039 | OK | Cabeçalho de tabela. |
| F5-040 | OK | Cabeçalho de tabela. |
| F5-041 | OK | Cabeçalho de tabela. |
| F5-042 | OK | Cabeçalho de tabela. |
| F5-043 | OK | Nome da tarefa igual à 6.3 (D4). |
| F5-044 | OK | Gatilho igual à 6.3. |
| F5-045 | OK | 5 minutos, como a 6.3. |
| F5-046 | OK | Comando com caminho completo, como a 6.3; os acentos graves em 'php8``4' são artefato da extração. |
| F5-047 | OK | Iniciar em igual à 6.3. |
| F5-048 | OK | Nome da tarefa igual à 6.3. |
| F5-049 | OK | Horários e 'executar o mais cedo possível' iguais à 6.3. |
| F5-050 | OK | 30 minutos, como a 6.3. |
| F5-051 | OK | Comando igual à 6.3; a compatibilidade do script com o PowerShell 5.1 está tratada em F5-011. |
| F5-052 | OK | Sem pasta inicial: o script usa só caminhos completos e $PSScriptRoot. |
| F5-053 | ajustar | O XML exportado no cliente cai num clone que não volta para o desenvolvimento (nenhum remoto, ver F5-025) e fica como arquivo não rastreado em C:\apps; precisa ir para o repositório de desenvolvimento e ser commitado. |
| F5-054 | OK | Título. |
| F5-055 | OK | Igual à 6.3 item 5. |
| F5-056 | ajustar | A ideia é a da 6.3, mas falta o comando: desligar a hibernação também desliga a Inicialização rápida, que transforma 'desligar' em hibernar e impede o gatilho 'Ao iniciar o sistema' do schedule de disparar no dia seguinte (o PC pode ficar desligado à noite). |
| F5-057 | OK | Igual à 6.3 item 8. |
| F5-058 | OK | Regra idêntica à 6.3 (Privado, LocalSubnet, presa ao httpd.exe) e conferência do perfil de rede. |
| F5-059 | OK | Conta Padrão no balcão, como a 6.3 item 3. |
| F5-060 | ajustar | Falta guardar a chave de recuperação da Criptografia do dispositivo (vai para a conta Microsoft de quem ativou; sem ela, troca de placa-mãe ou de TPM tranca o disco) e registrar o aceite de risco em docs/lgpd.md, como pede a 6.3. |
| F5-061 | OK | Condição do risco aceito D7. |
| F5-062 | OK | Título. |
| F5-063 | ajustar | Segue a decisão 10, mas essas entradas novas aparecem como pendentes no DPA-BASE (D1); as que a oficina já lançou na PF antes da implantação precisam ser marcadas, senão o operador lança de novo. |
| F5-064 | OK | Cartaz previsto em docs/lgpd.md. |
| F5-065 | OK | Treinamento igual à arquitetura 8 (Fase 5). |
| F5-066 | OK | Fecha a fase com as verificações do início. |
| RT-001 | OK | Título. |
| RT-002 | OK | Igual à arquitetura 6.5 (conferência mensal junto com o teste de restauração). |
| RT-003 | OK | Título; script previsto em 7.1 e F5-020. |
| RT-004 | ajustar | Os caminhos batem com o cliente (Gpg4win 5 põe o GnuPG em C:\Program Files\GnuPG\bin), mas o script precisa ser testado no desenvolvimento (F5-022) e lá os binários ficam em ambiente\ (D11). E o Windows PowerShell não para quando um .exe falha: gpg, createdb ou pg_restore com erro deixam o teste seguir e a conciliação rodar num banco vazio ou velho, dando falso "sem divergências". |
| RT-005 | OK | Igual a 6.4 (chave privada fora do PC, D3). |
| RT-006 | ajustar | Com nome aleatório, uma queda de energia no meio do teste pula o finally e deixa em %TEMP% a chave privada e o dump em claro para sempre; o backup-db.ps1 já resolve isso limpando sobras no início, e o restore-test deve fazer o mesmo. |
| RT-007 | OK | Comando válido no GnuPG 2.5 com --homedir descartável; pede a senha da chave. |
| RT-008 | OK | Comandos válidos (gpg --decrypt e o tar.exe do Windows); o script escolhe o .tar.gpg mais novo de C:\Backups\SistemaEstoque\diario. |
| RT-009 | OK | createdb como postgres com dono estoque_user, que não tem CREATEDB (6.2); o -O faz o estoque_user herdar o schema public no PG 16. |
| RT-010 | OK | Correto para o PostgreSQL 16: --no-owner --role=estoque_user deixa os objetos com o estoque_user; os triggers de imutabilidade são pós-dados e não disparam na carga. Depende de o backup-db.ps1 (F5-014) empacotar estoque.dump na raiz do tar. |
| RT-011 | OK | Igual à 6.4 e à 3.5 (--dry-run devolve código diferente de zero na divergência; --database vale com config:cache). No desenvolvimento, usar $php e $app de RT-004. |
| RT-012 | OK | Igual à 6.4. |
| RT-013 | OK | Igual à 6.4; gpgconf --kill all também derruba o keyboxd do GnuPG 2.5. A limpeza no início (RT-006) cobre o caso em que o finally não roda. |
| RT-014 | OK | Título; a 6.5 também trata do Laravel. |
| RT-015 | OK | Rótulo. |
| RT-016 | OK | Igual à 6.5 (backup pelo Agendador como svc-estoque, esperar "Pronto"/0x0 e conferir o backup.log). Só vale no PC do cliente: no desenvolvimento não há Agendador (D11). |
| RT-017 | OK | Igual à 6.5. |
| RT-018 | OK | Igual à 6.5; só no cliente (no desenvolvimento, ambiente\parar.ps1). |
| RT-019 | OK | Rótulo. |
| RT-020 | OK | Cabeçalho. |
| RT-021 | OK | Cabeçalho. |
| RT-022 | OK | Cabeçalho. |
| RT-023 | OK | D10. |
| RT-024 | ajustar | Na segunda atualização, C:\php84-anterior já existe e o Rename-Item falha no meio da manutenção. |
| RT-025 | OK | Igual à 6.5; o suporte de segurança do PHP 8.4 vai até 31/12/2028 (D10). |
| RT-026 | OK | D9/D10. |
| RT-027 | OK | Igual à 6.5. |
| RT-028 | ajustar | O Apache Lounge 2.4.71 já é compilado com VS18 (D11), enquanto a 6.2 fala em VS17: um build novo de Apache ou PHP pode exigir um Visual C++ Redistributable v14 mais recente, e sem ele o httpd -t falha por DLL. |
| RT-029 | OK | D9/D10. |
| RT-030 | OK | Igual à 6.5 (o instalador EDB mantém os dados e reinicia o serviço). No desenvolvimento o PostgreSQL é portátil (D11): troca-se a pasta ambiente\pgsql com o banco parado. |
| RT-031 | OK | Igual à 6.5; o PostgreSQL 16 tem suporte até novembro de 2028. |
| RT-032 | OK | Rótulo. |
| RT-033 | ajustar | Igual à 6.5. O composer install roda filament:upgrade no post-autoload-dump e o optimize do Laravel 13 inclui filament:optimize. |
| RT-034 | OK | Igual à 6.5 e à tabela da 6.3. |
| RT-035 | OK | Rótulo. |
| RT-036 | OK | Igual à 6.5. |
| RT-037 | OK | Igual à 6.5 e 6.3 (o gatilho "Ao iniciar" só volta depois de reiniciar); o reinício também sobe o Apache parado em RT-018. |
| RT-038 | OK | Igual à 6.5. |
| RT-039 | OK | Igual à 6.5; docs/atualizacoes.md está previsto em 7.1 e ainda não existe (criar na primeira atualização). |
