# Decisões de Arquitetura — Sistema Estoque: Controle de Armas em Custódia para Manutenção

**Data:** 04/12/2026 (v2)
**Contexto do Projeto:** Sistema web para uma **oficina de armeiro** registrar as **armas de clientes que entram para manutenção e saem de volta ao dono**, com termo de recebimento, termo de entrega, livro de entrada e saída exigido pela Polícia Federal e relatórios para vistoria. Roda **nativo no Windows** (serviços do Windows, sem Linux, WSL ou Docker) no PC da oficina (Windows 11 Home, 16 GB de RAM), com acesso pela rede local.
**Status:** Arquitetura v2. Substitui a v1 (estoque de produtos por quantidade).
**Stack Fechada:** PHP 8.4 + Laravel 13 + Filament 5 + PostgreSQL 16 + Apache 2.4 (Apache Lounge), nativo no Windows (`DECISOES.md` D9 e D10)
**Documentos irmãos:** `DECISOES.md` (decisões de negócio e premissas), `docs/modelo-de-dados.md` (tabelas e migrations), `docs/lgpd.md` (dados pessoais).

### O que mudou da v1 para a v2
- **Fica igual:** stack de aplicação, camadas, backup (com ajustes), RBAC, auditoria, ledger imutável com estorno, `document_sequences`, PDF e exportações, testes com Pest em PostgreSQL real.
- **Muda:** `customers` vira `owners`, `items` vira `firearms`, `stock_operations` vira `service_orders` (OS), `stock_movements` vira `firearm_movements` (o livro). O "saldo" deixa de ser quantidade e passa a ser **presente/ausente**. Os recibos viram termos e os relatórios mudam.
- **Sai:** `categories`, `item_balances`, unidades, `NUMERIC(14,3)`, quantidade fracionada, estoque mínimo, preços, ajuste de inventário, Repeater de itens e a FK circular `item_balances.last_movement_id`. A v2 tem outra FK circular, `firearms` <-> `service_orders`, resolvida do mesmo jeito: a FK é adicionada numa migration separada.
- **Ambiente (05/12/2026):** Docker e WSL2 saem; o sistema roda nativo no Windows (seção 6).
- **Termos:** "v1" e "v2" se referem a **versões deste documento**. Já "v1 do sistema" é a primeira entrega à oficina.

---

## Sumário Executivo das Decisões

| Ponto | Tema | Decisão Principal |
| :--- | :--- | :--- |
| **1** | Base do Backend | **Laravel 13 (PHP 8.4)** monolítico com **Filament 5** e **Blade** para termos e PDFs. API futura com Sanctum; automações em Python como serviço separado. |
| **2** | Modelagem | **PostgreSQL 16**. Ficha permanente da arma (`firearms`), ordem de serviço por passagem (`service_orders`) e livro imutável (`firearm_movements`). Estado materializado em `firearms.open_service_order_id`, com conciliação diária. |
| **3** | Integridade | Actions transacionais com hierarquia única de locks, índice único "uma OS aberta por arma" e estorno compensatório no lugar de exclusão. |
| **4** | Segurança, Auditoria e LGPD | RBAC (`admin`, `operator`, `viewer`) + Policies, `activity_log` sem dados sensíveis, mascaramento para `viewer`, nada apagado automaticamente. |
| **5** | Dia a Dia | Termo de recebimento e termo de entrega (A4 + PDF), livro de entrada e saída em PDF, controle manual do lançamento no DPA-BASE e 4 relatórios. |
| **6** | Windows Nativo e Backups | Apache 2.4 + PHP 8.4 Thread Safe (módulo) + PostgreSQL 16 como serviços do Windows, em HTTPS na porta `8443` (a `8080` só redireciona). Agendador de Tarefas para o `schedule:run` e o backup `pg_dump` em horário comercial, GFS 7/4/3 + 1 anual sem expiração. |

---

## 1. Ponto 1: Base do Backend e Arquitetura

- **Decisão:** igual à v1, com as versões atualizadas em 05/12/2026 (`DECISOES.md` D10): **PHP 8.4 + Laravel 13** monolítico, **Filament 5** para o painel (proprietários, armas, OS, usuários) e **Blade** para termos, livro e PDFs. Sem API na v1; Sanctum no futuro. Automações futuras (ex.: leitura de documentos) como **serviço Python separado** no mesmo PC, falando com o Laravel por HTTP local.
**Motivo:** painel pronto, PHP previsível em execução contínua, pacotes maduros de permissão, auditoria, PDF e planilha.

### 1.1. Camadas

| Diretório | Responsabilidade | Exemplos |
| :--- | :--- | :--- |
| `app/Models/` | Entidades Eloquent | `User`, `Owner`, `Firearm`, `ServiceOrder`, `FirearmMovement`, `DocumentSequence`, `FirearmReconciliation` |
| `app/Enums/` | Estados e tipos fechados | `FirearmType`, `RegistrySystem`, `TransitDocType`, `OwnerDocumentType`, `ServiceOrderStatus`, `MovementDirection`, `UserRole` |
| `app/DTOs/` | Entrada e retorno das Actions | `RegisterFirearmEntryData`, `RegisterFirearmExitData`, `FirearmReconciliationResult` |
| `app/Exceptions/` | Exceções de domínio | `FirearmAlreadyPresentException`, `FirearmNotPresentException`, `WithdrawerNotOwnerException`, `ReversalNotAllowedException`, `ImmutableRecordException` |
| `app/Actions/Custody/` | Casos de uso atômicos | `ApplyFirearmMovement`, `SequenceGenerator`, `RegisterFirearmEntryAction`, `RegisterFirearmExitAction`, `ReverseFirearmMovementAction`, `ReconcileFirearmsAction` |
| `app/Observers/` | Imutabilidade | `FirearmMovementObserver` |
| `app/Policies/` | Autorização | `OwnerPolicy`, `FirearmPolicy`, `ServiceOrderPolicy`, `UserPolicy`, `ActivityPolicy` |
| `app/Filament/Resources/` | Telas | `OwnerResource`, `FirearmResource`, `ServiceOrderResource`, `UserResource`, `ActivityLogResource` |
| `app/Filament/Widgets/` | Painel inicial | `FirearmsPresentWidget`, `DpaBasePendingWidget`, `ReconciliationAlertWidget` |
| `app/Exports/` | CSV/XLSX em streaming | `FirearmsPresentExport`, `CustodyBookExport`, `OwnerHistoryExport`, `FirearmHistoryExport` |
| `app/Http/Controllers/` | Fora do Filament | `TermController`, `ReportExportController` |
| `resources/views/terms/` | Termos | `receipt-term.blade.php`, `delivery-term.blade.php` |
| `resources/views/reports/` | Relatórios PDF | `firearms-present`, `custody-book`, `owner-history`, `firearm-history` |

---

## 2. Ponto 2: Modelagem do Banco de Dados

- **Decisão:** **PostgreSQL 16** com três peças: **`firearms`** (ficha permanente; a mesma arma pode voltar várias vezes), **`service_orders`** (uma passagem pela oficina: abre na entrada, fecha na entrega) e **`firearm_movements`** (o **livro de entrada e saída**, imutável). O estado "presente/ausente" fica materializado em `firearms.open_service_order_id` e é conferido diariamente contra o livro.
**Motivo:** os campos exigidos pela PF (dono, CPF, série, calibre, serviço, datas de entrada e saída, CRAF, guia) ficam em um só lugar. O livro imutável garante rastreabilidade, e o índice único impede a mesma arma "entrar" duas vezes.

**Especificação completa** (colunas, CHECKs, índices e ordem das migrations): `docs/modelo-de-dados.md`.

Princípios mantidos da v1:
- `occurred_at`, `received_at` e `delivered_at` sempre `NOW()` do servidor, sem data retroativa.
- Snapshots em `JSONB` (`owner_snapshot`, `firearm_snapshot`, `delivery_snapshot`): os termos antigos nunca mudam quando o cadastro muda. O `owner_snapshot` não leva telefone, e-mail nem endereço (LGPD).
- Toda FK usa `ON DELETE RESTRICT`.
- Índices únicos parciais `WHERE deleted_at IS NULL` nos cadastros (`owners.document`, `firearms (brand, serial_number)`).
- `SESSION_DRIVER=database`, `CACHE_STORE=database`, `QUEUE_CONNECTION=sync` (sem Redis nem worker).
- `document_sequences` com prefixo `OS` (`OS-2026-000042`). O livro usa o `id` do movimento como número sequencial de linha.

---

## 3. Ponto 3: Integridade da Custódia

- **Decisão:** toda entrada, saída e estorno passa por Actions em `DB::transaction(..., attempts: 3)` que usam o executor único `ApplyFirearmMovement`.
**Motivo:** dois operadores não conseguem registrar a mesma arma duas vezes nem entregar uma arma que já saiu, e o livro nunca é editado.

### 3.1. Hierarquia de locks (a mesma ordem em todas as Actions)
1. `firearms`: `lockForUpdate()` na linha da arma (uma por operação).
2. `service_orders`: `lockForUpdate()` na OS envolvida (saída e estorno).
3. `document_sequences`, por último: upsert atômico do `SequenceGenerator` (SQL em `docs/modelo-de-dados.md`), só depois de todas as validações.

Como toda Action trava a arma antes da OS, duas operações não conseguem travar na ordem inversa e gerar deadlock.

### 3.2. Entrada (`RegisterFirearmEntryAction`)
1. **O dono já precisa existir.** Se for novo, o formulário do Filament cadastra antes, com CPF/CNPJ validado. A Action valida que o dono está ativo.
2. Valida fora do lock: série no formato aceito (**série ausente, ilegível ou raspada: o sistema não permite cadastro**, ver `DECISOES.md` #8), CRAF, guia ou porte e serviço solicitado.
3. Acha a arma por `(brand, serial_number)` normalizados. Se não existir, cria com o dono informado. Se duas entradas da mesma arma nova chegarem juntas, uma delas viola o índice único (`23505`), e a Action captura o erro e devolve `FirearmAlreadyPresentException`, sem erro 500.
4. Trava a arma. Se `open_service_order_id` não for nulo, lança `FirearmAlreadyPresentException`.
5. **Só depois do lock e da validação**, se o dono for outro, atualiza `firearms.owner_id` (fica registrado no `activity_log`).
6. Gera o código, cria a OS (`status = open`, snapshots), grava o movimento `in` e aponta `open_service_order_id` para a OS. Se `uq_service_orders_one_open_per_firearm` disparar (`23505`), a resposta é a mesma do passo 3.

### 3.3. Saída (`RegisterFirearmExitAction`)
1. Exige `service_performed` e o nome, o CPF e o documento de identidade de quem retira. A guia de retorno é opcional.
2. **v1: só o dono retira.** O CPF de quem retira é comparado com o **`owner_snapshot`** da OS: com o `document` se o dono tem CPF, ou com o `responsible_cpf` se tem CNPJ. Se for diferente, lança `WithdrawerNotOwnerException`.
3. Trava a arma e depois a OS. Se `open_service_order_id` não for esta OS, lança `FirearmNotPresentException`.
4. Grava o movimento `out` com o **`delivery_snapshot`** (cópia imutável dos dados da entrega), fecha a OS (`status = delivered`, `delivered_*`) e limpa `open_service_order_id`.

### 3.4. Imutabilidade e estorno (`ReverseFirearmMovementAction`)
- O livro é imutável em duas camadas: o `FirearmMovementObserver` (`ImmutableRecordException`) e os triggers `BEFORE UPDATE OR DELETE` e `BEFORE TRUNCATE` no PostgreSQL, que barram até SQL direto. Outro trigger impede estornar um estorno. Não existe `DeleteAction` para OS nem para movimentos.
- O estorno é feito só pelo `admin`, com motivo de no mínimo 10 caracteres. Cada movimento só pode ser estornado uma vez (`uq_firearm_movements_single_reversal`).
- **Só se estorna o último movimento da arma** (o de maior `id`). Assim nunca se reabre uma passagem antiga depois que a arma já voltou e saiu de novo.
- **Estornar entrada** (registrada por engano): exige que a OS ainda seja a OS aberta da arma. Grava um `out` de estorno, a OS passa a `status = reversed` e `open_service_order_id` é limpo.
- **Estornar saída** (marcada no sistema, mas a arma continua na oficina): grava um `in` de estorno, a OS volta a `open`, os campos `delivered_*`, `service_performed`, `return_transit_doc_*` e `dpa_base_exit_*` são limpos na OS e `open_service_order_id` volta a apontar para ela. **Nada se perde:** os dados da entrega estornada continuam no `delivery_snapshot` do movimento `out` original, que é imutável.
- **Estornar saída é bloqueado** quando a arma ou o dono estão arquivados (soft delete). Primeiro restaura o cadastro, depois estorna.
- **DPA-BASE:** `dpa_base_fix_pending = true` **só se a direção estornada já foi lançada**: um `in` com `dpa_base_entry_at` preenchido ou um `out` com `dpa_base_exit_at` preenchido. Antes de limpar `dpa_base_exit_*`, a Action copia data e protocolo para `dpa_base_fix_notes`. O widget avisa até alguém corrigir no portal da PF e marcar "Corrigido no DPA-BASE".
- **"Estornar e Duplicar"** (igual à v1): estorna a entrada errada e abre o formulário de nova entrada já preenchido.
- **Edição depois de criada a OS:** a lista fechada está em `docs/modelo-de-dados.md` (`service_orders`, "Campos editáveis"). Pela tela: `dpa_base_entry_*` e `dpa_base_exit_*`, o "Corrigido no DPA-BASE" (zera `dpa_base_fix_pending`) e `reference_notes` (`admin`). Só as Actions de saída e estorno mudam status, entrega e guia de retorno, ligam `dpa_base_fix_pending` e gravam `dpa_base_fix_notes`.

### 3.5. Conciliação diária (`php artisan firearms:reconcile`)
- Percorre `Firearm::withTrashed()`. Para cada arma, o **último movimento** (maior `id`) define o esperado:
  - se for `in`, `open_service_order_id` tem que ser igual ao `service_order_id` desse movimento;
  - se for `out`, ou se a arma não tiver movimento, tem que ser nulo.
- No caminho inverso, a OS apontada por `open_service_order_id` precisa ter `status = 'open'` e `firearm_id` igual ao da própria arma. E toda OS `open` precisa ser a `open_service_order_id` da sua arma.
- Grava em `firearm_reconciliations` só com ids. Se houver divergência, **nunca corrige sozinho**: acende um alerta para o `admin`.
- O `--dry-run` não grava nada e devolve código diferente de zero quando acha divergência.
- `--database=<nome>` aponta para outro banco (usado no teste de restauração e funciona mesmo com `config:cache`).

---

## 4. Ponto 4: Segurança, Auditoria e LGPD

- **Decisão:** RBAC com `spatie/laravel-permission` + Policies, auditoria em duas camadas (`created_by`/`updated_by` + `spatie/laravel-activitylog`) e regras de LGPD de `docs/lgpd.md`.

### 4.1. Matriz de permissões

| Ação | `admin` | `operator` | `viewer` |
| :--- | :---: | :---: | :---: |
| Gerenciar usuários | Sim | Não | Não |
| Ver proprietários, armas e OS | Sim | Sim | Sim, com os campos da "Lista única de campos protegidos" (`docs/lgpd.md`) mascarados |
| Criar e editar proprietários e armas | Sim | Sim | Não |
| Desativar ou arquivar cadastros | Sim | Não | Não |
| Registrar entrada e saída | Sim | Sim | Não |
| Marcar "lançado no DPA-BASE" / "corrigido no DPA-BASE" | Sim | Sim | Não |
| Estornar e "Estornar e Duplicar" | Sim | Não | Não |
| Editar `reference_notes` | Sim | Não | Não |
| Imprimir termos e o livro em PDF (documentos legais, dados completos) | Sim | Sim | Não |
| Relatórios e exportações CSV/XLSX | Sim | Sim | Só os relatórios 1, 3 e 4, só em CSV/XLSX (sem PDF), com dados mascarados (o livro não) |
| Auditoria (`activity_log`) e conciliação | Sim | Não | Não |

### 4.2. Auditoria
- Eventos: `custody.entry`, `custody.exit`, `custody.reversal`, `custody.dpa_base_marked`, `custody.dpa_base_fixed`, `term.printed`, `book.printed`, `auth.login`, `auth.failed`.
- **Sem dados sensíveis no log:** os campos da "Lista única de campos protegidos" de `docs/lgpd.md` e os textos livres são excluídos com `logExcept`, inclusive os snapshots JSONB. Nos eventos de negócio o log guarda só ids e o código da OS. Um teste Pest garante isso.
- `ActivityLogResource` é somente leitura e só o `admin` acessa.

### 4.3. SoftDeletes
- **Com SoftDeletes:** `users`, `owners`, `firearms`.
  - `forceDelete()` fica bloqueado quando há histórico: OS para dono e arma; autoria de qualquer registro para usuário.
  - **Soft delete também fica bloqueado** para arma presente (`open_service_order_id` preenchido) e para dono com OS aberta.
  - Relatórios históricos e a conciliação usam `withTrashed()`.
- **Sem exclusão:** `service_orders` (editada só pelas ações da seção 3.4: saída, estorno, DPA-BASE e `reference_notes`). **Imutáveis e sem exclusão:** `firearm_movements`, `firearm_reconciliations` e o `activity_log`, este imutável pela aplicação (sem trigger no banco).
- **Nada é apagado automaticamente na v1** (prazo mínimo de 5 anos após a devolução; ver `docs/lgpd.md`).

### 4.4. Endurecimento
Igual à v1: `canAccessPanel()` com `is_active && ! trashed()`, `HASH_DRIVER=bcrypt`, `SESSION_LIFETIME=120`, limite de 5 tentativas de login por minuto, CSRF, consultas parametrizadas e `APP_DEBUG=false`.

**HTTPS na rede local:** originalmente aceito em HTTP sem TLS na v1 (D7), o acesso na LAN passou a usar **HTTPS no Apache (`mod_ssl`, porta `8443`) com autoridade certificadora (CA) própria da oficina** instalada como raiz confiável nos PCs da rede, mantendo a `8080` apenas como redirecionamento e o isolamento do Wi-Fi de visitantes (`docs/implantacao.md`, passo 8.2).

---

## 5. Ponto 5: Rotina da Oficina

### 5.1. Termos (`TermController`, A4 + PDF via `barryvdh/laravel-dompdf`)
- **Cabeçalho legal (`config/company.php` lido do `.env`):** `COMPANY_NAME`, `COMPANY_CNPJ`, `COMPANY_ADDRESS`, `COMPANY_PHONE`, `COMPANY_GUNSMITH_NAME` (armeiro responsável), `COMPANY_GUNSMITH_PF_LICENSE` (nº do credenciamento/licença na PF), `COMPANY_PRIVACY_CONTACT` (canal do titular), `COMPANY_LOGO_PATH` e `COMPANY_PRIMARY_COLOR`.
- `GET /os/{order}/termo-recebimento[.pdf]`: cabeçalho legal, código da OS, data e hora de entrada, dono (snapshot), arma (tipo, marca, modelo, calibre, série, nº do registro SINARM/SIGMA), nº e validade do CRAF, guia ou porte (tipo, número, emissor, validade, **"guia retida / cópia do porte arquivada: sim/não"**), serviço solicitado e assinaturas do cliente e do operador. **No rodapé, o aviso curto de privacidade e o canal do titular** (`docs/lgpd.md`).
- `GET /os/{order}/termo-entrega[.pdf]`: tudo o que está acima mais o serviço realizado, a data e hora de saída, quem retirou (nome, CPF e documento), a guia de retorno se houver, e as assinaturas.
- Uma OS estornada recebe a marca d'água **"DOCUMENTO ESTORNADO"** com o motivo. Toda reimpressão grava `term.printed`.
- **Identidade visual neutra:** logo, nome e cores vêm de `.env` e `config/company.php` (`COMPANY_LOGO_PATH`, `COMPANY_PRIMARY_COLOR`) e do tema do Filament. Trocar a identidade não exige mexer em código (`DECISOES.md` P4).

### 5.2. DPA-BASE (lançamento manual)
- Na v1 o operador lança no site da PF e depois clica em "Lançado no DPA-BASE", separadamente para entrada e saída. Isso preenche `dpa_base_*_at`, `dpa_base_*_by` e o protocolo, se houver.
- O `DpaBasePendingWidget` lista, com a mais antiga primeiro, porque não lançar pode levar ao descredenciamento:
  - **entrada pendente:** OS com `status <> 'reversed'` e `dpa_base_entry_at` nulo;
  - **saída pendente:** OS com `status = 'delivered'` e `dpa_base_exit_at` nulo;
  - **correção pendente:** OS com `dpa_base_fix_pending = true` (estorno de algo já lançado). Some quando alguém marca "Corrigido no DPA-BASE".

### 5.3. Filtros no Filament
- **Armas:** busca por série (normalizada), marca, modelo e dono. Filtro "na oficina agora".
- **Proprietários:** busca por nome, telefone e CPF/CNPJ, com ou sem máscara.
- **viewer (D15, D20):** série e CPF/CNPJ só pelo valor inteiro; telefone, nunca. O termo buscado não vai para a URL.
- **OS:** busca por código, série e dono. Filtros por período, status, operador e "pendente no DPA-BASE".

### 5.4. Os 4 relatórios (CSV/XLSX com `openspout/openspout` em streaming + PDF)
1. **Armas presentes agora** (para a vistoria da PF): OS, data de entrada, dias na oficina, dono, arma, série, CRAF e guia.
2. **Livro de entrada e saída por período**: uma linha por movimento, em ordem cronológica, com os campos da PF. PDF com **páginas numeradas e espaço para rubrica**. O livro físico e o DPA-BASE continuam (`DECISOES.md` #9).
3. **Histórico por proprietário**: todas as OS de um dono.
4. **Histórico por número de série**: todas as passagens de uma arma.

---

## 6. Ponto 6: Windows Nativo e Estratégia de Backup

> **Mudou em 05/12/2026** (`DECISOES.md` D9): o sistema roda **nativo no Windows**, sem Linux, WSL ou Docker, por exigência do cliente (a abordagem inicial com Docker e WSL2 foi descartada). Os nomes técnicos `sistema-estoque` e `estoque*` continuam (D4).

- **Decisão:** **Apache 2.4 (Apache Lounge) + PHP 8.4 Thread Safe como módulo do Apache + PostgreSQL 16**, todos como **serviços do Windows** no PC da oficina (Windows 11 Home, 16 GB de RAM), em HTTPS na porta **`8443`** (a `8080` só redireciona, D36). O `schedule:run` do Laravel e o backup `pg_dump` rodam pelo **Agendador de Tarefas**, sem depender de login. O backup segue a retenção 7/4/3 + 1 anual sem expiração, cifrado antes de ir para a nuvem, com teste mensal de restauração.
- **Motivo:** exigência do cliente. **Ganhos:**
  - os serviços sobem com o Windows, sem ninguém entrar na conta (com Docker Desktop, só depois do login);
  - não há reserva de 4 GB de RAM para uma VM Linux;
  - o backup chama `pg_dump.exe` direto, sem passar por container.
- **Custo:** PHP, Apache e PostgreSQL passam a ser **atualizados à mão** (seção 6.5), e o ambiente de desenvolvimento também fica no Windows, igual ao do cliente.

### 6.1. Justificativa: PostgreSQL 16 vs. MySQL 8

| Critério | PostgreSQL 16 (Escolhido) | MySQL 8 |
| :--- | :--- | :--- |
| Índices únicos parciais (`WHERE deleted_at IS NULL`) | **Nativo e simples** (permite recadastrar CPF/CNPJ ou `(brand, serial_number)` após soft delete mantendo unicidade dos ativos). | Não suporta índices parciais; exige colunas geradas ou gambiarras de schema. |
| Constraints `CHECK` e integridade transacional | Suporte maduro e estrito (CHECKs cruzados de status, entrega e estorno, triggers de imutabilidade). | Suportado a partir do 8.0.16, porém com histórico mais permissivo em coerções implícitas. |
| `JSONB` e fuso horário (`TIMESTAMPTZ`) | `JSONB` binário indexável e `TIMESTAMPTZ` robusto para `owner_snapshot`, `firearm_snapshot`, `delivery_snapshot` e `activity_log`. | `JSON` sem paridade de operadores e `DATETIME` sem timezone nativo. |
| Backup lógico consistente online | `pg_dump -Fc` gera snapshot consistente sem travar leituras/escritas. | `mysqldump --single-transaction` funciona para InnoDB, mas é mais sensível a locks de metadados. |
| Instalação no Windows | Instalador oficial (EDB) registra o serviço e traz `pg_dump`/`pg_restore`. | Também tem instalador; sem vantagem aqui. |

### 6.2. Componentes e instalação (todos em PowerShell como administrador)

**Ordem:** criar as pastas; instalar VC++, PostgreSQL, PHP, Composer e Gpg4win; extrair o Apache sem configurar; criar o projeto Laravel; só então configurar o Apache, porque o `DocumentRoot` aponta para `public\`, que ainda não existe antes do projeto; por fim, conta e permissões (6.3).

Pastas fixas, iguais no PC do cliente e no de desenvolvimento:

| Pasta | Conteúdo |
|---|---|
| `C:\php84` | PHP 8.4 x64 **Thread Safe** (zip de windows.php.net) |
| `C:\Apache24` | Apache 2.4 x64 (Apache Lounge) |
| `C:\apps\sistema-estoque` | Código do Laravel (repositório Git). **Fora** de `Documentos`, da Área de Trabalho e de qualquer pasta sincronizada com OneDrive ou Google Drive |
| `C:\ProgramData\SistemaEstoque` | `gnupg\` (só a chave pública de backup), `tmp\` (pacote do backup antes de cifrar), `php-tmp\`, `logs\` e `pgpass.conf`. **Sem herança de permissões**: acesso só para `svc-estoque` e administradores |
| `C:\Backups\SistemaEstoque` | Backups **já cifrados** (`diario\`, `semanal\`, `mensal\`, `anual\`), sincronizados com a nuvem |

**Regra para os scripts e as tarefas:** chamar os programas pelo **caminho completo** (`C:\php84\php.exe`, `C:\Program Files\PostgreSQL\16\bin\pg_dump.exe`, `C:\Program Files\GnuPG\bin\gpg.exe`). O caminho do gpg é `Program Files` no Gpg4win 5 (64 bits) e `Program Files (x86)` no 4.x. Por isso os scripts definem esses caminhos **uma vez, no topo**, conferidos na instalação. O instalador do PostgreSQL não põe o `bin` no PATH, e serviços só enxergam mudanças no PATH depois de reiniciar o Windows.

0. **Criar as pastas** da tabela acima antes de instalar qualquer coisa (`C:\apps`, `C:\ProgramData\SistemaEstoque` com `gnupg\`, `tmp\`, `php-tmp\` e `logs\`, e `C:\Backups\SistemaEstoque` com `diario\`, `semanal\`, `mensal\` e `anual\`). O `php.ini` aponta para `php-tmp\`.
1. **Pré-requisito:** a versão mais recente do Microsoft Visual C++ Redistributable 2015–2022 (VS17), x64. O Apache Lounge e o PHP 8.4 são compilados com VS17 e precisam do redistributable mais recente; um de 2019 antigo não serve. Tudo em x64.
2. **PostgreSQL 16** (instalador EDB, serviço `postgresql-x64-16`, início **Automático**):
   - `postgresql.conf`: `listen_addresses = 'localhost'`, `port = 5432`, `timezone = 'America/Sao_Paulo'`;
   - `pg_hba.conf`: só `127.0.0.1/32` e `::1/128` com `scram-sha-256`. **O banco não fica exposto na rede**, e o firewall não libera a 5432;
   - depois de editar os dois arquivos, `Restart-Service postgresql-x64-16`;
   - criar o usuário `estoque_user`, sem superusuário e **sem `CREATEDB`**, e o banco `estoque`, com dono `estoque_user`;
   - a senha é definida no `psql` como `postgres`, com `\password estoque_user` (sem o nome, o comando troca a senha do `postgres`), **nunca na linha de comando**, e fica em dois lugares: no `.env` e no `C:\ProgramData\SistemaEstoque\pgpass.conf` (seção 6.4);
   - no desenvolvimento, criar também o banco `estoque_test` para o Pest, também com dono `estoque_user` (sem isso, as migrations dos testes falham por permissão no schema `public`).
3. **PHP 8.4 Thread Safe** em `C:\php84`:
   - **Thread Safe é obrigatório**, porque o Apache carrega o PHP como módulo (`php8apache2_4.dll`). O build NTS não traz essa DLL.
   - `php.ini` a partir do `php.ini-production`, com:
     - `extension_dir = "C:/php84/ext"`. No modelo essa linha vem comentada, e sem ela nenhuma extensão carrega no Apache;
     - extensões `curl`, `fileinfo`, `gd`, `intl`, `mbstring`, `openssl`, `pdo_pgsql`, `pgsql`, `zip` e `exif`. No Windows o `mbstring` é DLL e precisa ser ligado; o `bcmath` já vem embutido;
     - `zend_extension=opcache` e `opcache.enable=1`;
     - `date.timezone = America/Sao_Paulo`;
     - `upload_max_filesize = 16M` e `post_max_size = 20M`;
     - `realpath_cache_size = 4096K`;
     - `sys_temp_dir` e `upload_tmp_dir` em `C:/ProgramData/SistemaEstoque/php-tmp`, onde `svc-estoque` pode gravar.
   - **Colocar `C:\php84` no PATH do sistema** (não no do usuário) e **reiniciar o Windows** depois. O Apache precisa achar ali a `libpq.dll` e as DLLs do ICU; sem isso, `pdo_pgsql` e `intl` falham só no Apache. Se houver conflito de DLL (por exemplo, `libssl-3-x64.dll` e `libcrypto-3-x64.dll` do Apache e do PHP), usar `LoadFile "C:/php84/libpq.dll"` (e as DLLs em conflito) no `httpd.conf`.
   - Conferir com `php -m` e `php -i | findstr "Thread"` (deve mostrar `Thread Safety => enabled`).
   - Depois de subir o Apache, conferir também por uma página temporária com `phpinfo()`, que mostra as extensões **carregadas no Apache**. Apagar essa página logo depois.
4. **Composer** (instalador oficial, apontando para `C:\php84\php.exe`) e **Gpg4win**. O Git já está instalado nesta máquina de desenvolvimento; no PC do cliente, instalar também o **Git** (instalador oficial), usado no `git clone` da Fase 5 e no `git pull` das atualizações. Extrair o Apache em `C:\Apache24`, mas **configurar só no item 6**.
5. **Laravel 13 e os pacotes da 7.2** em `C:\apps\sistema-estoque`, antes de configurar o Apache:
   - criar com `composer --% create-project "laravel/laravel:^13.0" C:\apps\sistema-estoque`. No PowerShell, todo `composer` com versão usa `--%` e aspas (`composer --% require "filament/filament:^5.4"`), senão o `composer.bat` apaga o `^`;
   - antes do Pest, `composer remove phpunit/phpunit --dev`, e então instalar o Pest com `--dev --with-all-dependencies`;
   - inicializar: `php artisan filament:install --panels` e `.\vendor\bin\pest --init`;
   - o `.env`: `DB_CONNECTION=pgsql`, `DB_HOST=127.0.0.1`, `DB_PORT=5432`, `DB_DATABASE=estoque`, `DB_USERNAME=estoque_user` e a senha; `APP_LOCALE=pt_BR`; sessão e cache em `database`; fila `sync`; `BCRYPT_ROUNDS=12`; `SESSION_LIFETIME=120`; as chaves `COMPANY_*`;
   - os mesmos valores, **sem a senha**, vão para o `.env.example`, que vai para o Git e serve de base para o `.env` de produção (Fase 5). Sem isso, o `.env.example` padrão traz `APP_LOCALE=en` e `DB_PORT=3306`;
   - o `phpunit.xml` usa `DB_CONNECTION=pgsql` e `DB_DATABASE=estoque_test`, para os testes rodarem no PostgreSQL real;
   - o `config/app.php` usa `timezone` = `America/Sao_Paulo`;
   - **em produção, `APP_ENV=production`, `APP_DEBUG=false` e `php artisan optimize`**. No desenvolvimento, **não** rodar `optimize`: o cache de configuração faz o Laravel ignorar mudanças no `.env`.
6. **Apache 2.4** em `C:\Apache24`, configurado só agora, com o projeto já criado. Em `conf\httpd.conf`:
   - `Listen 8080` e `ServerName localhost:8080`;
   - `LoadModule rewrite_module modules/mod_rewrite.so`;
   - `LoadModule php_module "C:/php84/php8apache2_4.dll"` e `PHPIniDir "C:/php84"`;
   - `<FilesMatch "\.php$"> SetHandler application/x-httpd-php </FilesMatch>`. **Não usar `AddHandler`**, que também executaria arquivos com extensão dupla, como `x.php.jpg`;
   - `DocumentRoot "C:/apps/sistema-estoque/public"`, `<Directory>` com `AllowOverride All` e `Require all granted`, e `DirectoryIndex index.php`;
   - `ServerTokens Prod` e `ServerSignature Off`;
   - `LimitRequestBody 20971520` (20 MB, igual ao `post_max_size`);
   - **só a pasta `public/` é exposta.** `.env`, `storage/` e `vendor/` ficam fora do `DocumentRoot`;
   - para registrar o serviço: `C:\Apache24\bin\httpd.exe -k install -n "Apache2.4"`, com início **Automático**;
   - conferir com `C:\Apache24\bin\httpd.exe -t` antes de iniciar.

### 6.3. Serviços, conta, permissões e rede

1. **Conta de serviço `svc-estoque`:**
   - usuário local **sem** privilégio de administrador, criado com `New-LocalUser` e as opções `-PasswordNeverExpires` e `-UserMayNotChangePassword`. Sem isso, a senha expira em 42 dias e o Apache e as tarefas param;
   - adicionada ao grupo `Usuários` (`Add-LocalGroupMember -Group "Usuários" -Member svc-estoque`). O `New-LocalUser` não faz isso, e sem o grupo a conta não consegue executar nada de `C:\Windows` nem de `C:\Program Files`;
   - a senha é forte e fica no cofre do dono da oficina;
   - o serviço **Apache2.4** roda com essa conta, e não como `LocalSystem`: assim, se o PHP for invadido, o invasor não ganha o PC inteiro;
   - o Windows 11 Home não tem o `secpol.msc`. Configurar o logon pela tela: em `services.msc` (Apache2.4 > Logon) e em `taskschd.msc` ao criar cada tarefa. Essas telas dão à conta os direitos "Fazer logon como serviço" e "Fazer logon como trabalho em lotes".
2. **Permissões NTFS** (com `icacls`, conferidas depois):
   - Pastas criadas na raiz do `C:\` herdam **Modificar para "Usuários autenticados"**, ou seja, qualquer conta do PC grava ali. Por isso, as pastas abaixo levam `icacls <pasta> /inheritance:r`, assim como as pastas-pai `C:\apps` e `C:\Backups`. `C:\Apache24\logs\` também leva `/inheritance:r` (o `access.log` tem a série do relatório 4, D16), para não herdar a leitura de `Usuários` de `C:\Apache24`. `C:\Backups` dá a `Usuários` só Leitura e execução **nesta pasta** (sem `(OI)(CI)`), para o seletor de pastas do Google Drive chegar até `SistemaEstoque`. Depois, cada pasta recebe só as permissões da tabela, sempre com `Administradores` e `SYSTEM` em Controle total.
   - Nunca usar "Negar" para `Usuários`, porque `svc-estoque` também está nesse grupo.

   | Pasta | `svc-estoque` | Outras contas (`Usuários`) |
   |---|---|---|
   | `C:\apps\sistema-estoque` | Leitura e execução `(OI)(CI)` | nenhum acesso |
   | `storage\` | Modificar `(OI)(CI)` | nenhum acesso |
   | `bootstrap\cache\` | só Leitura e execução (herdada; o administrador gera os caches com `composer install` e `artisan optimize`, e quem escrevesse ali executaria código como administrador) | nenhum acesso |
   | `.env` | Leitura | nenhum acesso |
   | `C:\php84` e `C:\Apache24` | Leitura e execução `(OI)(CI)` (via `Usuários`) | Leitura e execução `(OI)(CI)` (ninguém altera o PHP nem o Apache) |
   | `C:\Apache24\logs\` | Modificar `(OI)(CI)` (sem isso, o Apache não inicia nem grava `error.log`, `access.log` e `httpd.pid`) | nenhum acesso (`/inheritance:r`) |
   | `C:\ProgramData\SistemaEstoque\` | Modificar `(OI)(CI)` | nenhum acesso (sem herança, porque `C:\ProgramData` dá Leitura a `Usuários`) |
   | `C:\Backups\SistemaEstoque\` | Modificar `(OI)(CI)` | Leitura `(OI)(CI)`, para o Google Drive ou o OneDrive da conta do balcão enviar os arquivos, que estão cifrados |

   Quem roda `composer`, `artisan migrate` ou faz deploy é o administrador. Depois, conferir que os arquivos novos em `storage\` herdaram as permissões e que `bootstrap\cache\` segue sem Modificar para a `svc-estoque`.
3. **Contas de uso diário:**
   - quem usa o PC no balcão entra com uma **conta Padrão**, não Administrador. No Windows Home, o primeiro usuário é administrador por padrão, e um administrador lê o `.env`, o `pgpass.conf` e o `tmp\` mesmo com as permissões acima;
   - ligar a **Criptografia do dispositivo** (Configurações > Privacidade e segurança), se o hardware suportar. Se não suportar, o risco de "PC roubado" fica registrado em `docs/lgpd.md`.
4. **Agendador de Tarefas.** As duas tarefas rodam como `svc-estoque`, com **"Executar estando o usuário conectado ou não"** (sem "Não armazenar senha"; ela é pedida uma vez na criação). Também têm:
   - "Se a tarefa já estiver em execução: não iniciar nova instância";
   - "Parar a tarefa se ela for executada por mais de": **5 minutos** no `schedule` e **30 minutos** no backup (o padrão de 3 dias trava a tarefa seguinte);
   - em Condições, **desmarcadas** as opções "Iniciar somente se estiver na energia CA" e "Parar se passar para bateria". Um nobreak USB faz o Windows achar que está na bateria;
   - histórico ligado.

   A conta de serviço é preferível ao `SYSTEM`: escreve em `storage\` com as mesmas permissões do Apache e não tem poder total sobre o PC.
   - **`SistemaEstoque - schedule`**: gatilho **"Ao iniciar o sistema"**, repetindo **a cada 1 minuto, por tempo indeterminado**. Esse gatilho só volta a valer depois de um reinício do Windows. Por isso, quem cria a tarefa (Fase 5) ou a desabilita numa atualização (seção 6.5) **termina reiniciando o Windows** e confere que a coluna "Próxima execução" mostra no máximo 1 minuto à frente. Executa `C:\php84\php.exe C:\apps\sistema-estoque\artisan schedule:run`, iniciando em `C:\apps\sistema-estoque`. O Laravel dispara o `firearms:reconcile` todo dia às **12:00**, em horário comercial, porque o PC pode ficar desligado à noite.
   - **`SistemaEstoque - backup`**: às **12:30** e às **17:45**, com "Executar o mais cedo possível após uma inicialização agendada ser perdida". Executa `powershell.exe -NoProfile -ExecutionPolicy Bypass -File C:\apps\sistema-estoque\scripts\backup-db.ps1` (seção 6.4).
5. **Ligar e desligar:**
   - `Apache2.4` e `postgresql-x64-16` são **Automáticos** e sobem no boot, **sem login**;
   - em Recuperação, colocar "Reiniciar o serviço" nas falhas;
   - para manutenção, ver a seção 6.5.
6. **Energia e Windows Update:**
   - plano de energia **sem suspensão nem hibernação** com o PC na tomada; o Windows suspenso derruba o acesso dos outros PCs;
   - horário ativo do Windows Update cobrindo o expediente.
7. **Antivírus:** o Defender pode deixar o PHP lento ao varrer `vendor\` a cada requisição. Só criar exclusão se a lentidão aparecer, e no máximo para `C:\apps\sistema-estoque\vendor` e `C:\php84`. Nunca excluir `storage\` nem `C:\Backups`.
8. **Acesso pelos outros PCs da rede:**
   - reserva de DHCP (IP fixo) no roteador para o PC servidor;
   - regra de firewall **só no perfil Privado, só para a sub-rede local**, presa ao executável do Apache:
     `New-NetFirewallRule -DisplayName "Sistema Estoque 8080" -Direction Inbound -Protocol TCP -LocalPort 8080 -RemoteAddress LocalSubnet -Program "C:\Apache24\bin\httpd.exe" -Profile Private -Action Allow`;
   - conferir que a rede da oficina está marcada como **Privada** no Windows. Se estiver como Pública, os outros PCs não acessam;
   - acesso por `https://<IP-FIXO-SERVIDOR>:8443` (com `http://<IP-FIXO-SERVIDOR>:8080` redirecionando para HTTPS, e regra de firewall equivalente para a porta `8443`);
   - **HTTPS na rede local** com CA própria da oficina e `mod_ssl`, seguindo `docs/implantacao.md`, passo 8.2 (substitui o antigo risco aceito de HTTP sem TLS da seção 4.4).

### 6.4. Estratégia de Backup e Teste de Restauração (3-2-1 Adaptada)

- **O que salvar:**
  1. Dump lógico `pg_dump.exe -Fc -Z 6 -h 127.0.0.1 -U estoque_user -d estoque`. Nunca copiar a pasta `data\` do PostgreSQL com o serviço ligado, porque o backup sai corrompido.
  2. Cópia do `.env` (contém `APP_KEY` e credenciais) e de `storage\app`.
- **Senha do banco sem aparecer em comando:**
  - fica em `C:\ProgramData\SistemaEstoque\pgpass.conf`, protegido pelas permissões da pasta (seção 6.3). A `libpq` no Windows não confere permissões, então quem protege é o NTFS;
  - o `backup-db.ps1` define `$env:PGPASSFILE` apontando para esse arquivo. A conta de serviço não tem perfil carregado, então `%APPDATA%` não serve;
  - a senha nunca é argumento nem fica escrita no script.
- **Script `scripts\backup-db.ps1`**, disparado pelo Agendador às 12:30 e às 17:45 (seção 6.3):
  1. **No início**, apaga qualquer sobra em `C:\ProgramData\SistemaEstoque\tmp\`. Uma queda de energia no meio do backup pula o `finally` e deixa arquivos em claro.
  2. Gera o dump e empacota `estoque.dump`, `.env` e `storage\app` com o `tar.exe` do Windows em `tmp\`.
  3. Cifra **também em `tmp\`**: `gpg.exe --homedir C:\ProgramData\SistemaEstoque\gnupg --batch --yes --trust-model always --encrypt --recipient <chave-backup> --output tmp\estoque_AAAA-MM-DD_HHMM.tar.gpg tmp\pacote.tar`.
  4. Move o `.tar.gpg` pronto para `C:\Backups\SistemaEstoque\diario\` com `Move-Item`, para o sincronizador da nuvem nunca pegar arquivo pela metade. Em seguida roda `icacls <arquivo> /reset`: no mesmo disco, o `Move-Item` leva junto a permissão restrita de `tmp\`, e o sincronizador da conta do balcão levaria "Acesso negado".
  5. **Apaga o pacote em claro** de `tmp\`, mesmo se der erro (bloco `finally`).
  6. Aplica a retenção e registra o resultado em `C:\ProgramData\SistemaEstoque\logs\backup.log`. A forma de avisar o `admin` quando um backup falha é definida na Fase 5.
- **Retenção (GFS).** Toda promoção acontece na **primeira execução** do novo período, o que funciona mesmo com o PC desligado na data:
  - **diários:** todos os backups dos **últimos 7 dias úteis**, os dois de cada dia (até 14 arquivos);
  - **4** semanais: na primeira execução de cada semana ISO, o último backup da semana anterior é promovido;
  - **3** mensais: na primeira execução de cada mês, o último backup do mês anterior é promovido;
  - **anuais acumulados:** na primeira execução de janeiro, o último backup do ano anterior é promovido a anual e **nunca é apagado** (`DECISOES.md` D2/D3).
- **Criptografia assimétrica antes da nuvem (LGPD):**
  - o PC guarda **só a chave pública**, no keyring de `C:\ProgramData\SistemaEstoque\gnupg`;
  - depois que o administrador importa a chave, rodar `gpgconf --homedir C:\ProgramData\SistemaEstoque\gnupg --kill all`, para não deixar processos e travas do gpg que impeçam o `svc-estoque` de usar o keyring;
  - a **chave privada**, com senha, fica fora do PC: no cofre do dono da oficina e numa cópia offline. Sem ela não há restauração, por isso o ensaio mensal a usa.
- **Regra 3-2-1:**
  - **Cópia 1 (local ativa):** o banco do PostgreSQL no SSD do PC.
  - **Cópia 2 (disco e nuvem automática):** `C:\Backups\SistemaEstoque` sincronizada com a nuvem, com histórico de versões ligado. Só contém arquivos cifrados.
    - **Google Drive para computador:** sincroniza essa pasta direto.
    - **OneDrive:** só sincroniza a própria pasta. Nesse caso, o `backup-db.ps1` copia o `.tar.gpg` também para uma subpasta do OneDrive do dono, onde `svc-estoque` tenha Modificar.
    - **Limite conhecido:** os dois só enviam com alguém logado no Windows. O backup é gerado sem login, mas sobe para a nuvem quando o expediente abre a sessão. Se o cliente quiser envio sem login, a saída é o `rclone`, rodando dentro do `backup-db.ps1`.
  - **Cópia 3 (offline periódica):** cópia semanal ou mensal para HD externo.
- **Teste mensal obrigatório de restauração** (`scripts\restore-test.ps1`), feito pelo administrador:
  - roda num diretório temporário **fora** da pasta sincronizada, com keyring descartável;
  - usa o usuário `postgres` para criar e apagar o banco de teste, e a senha dele é digitada quando pedida;
  - restaura com os objetos pertencendo a `estoque_user`, que é quem a conciliação usa.
  ```powershell
  $pg = 'C:\Program Files\PostgreSQL\16\bin'; $gpg = 'C:\Program Files\GnuPG\bin'   # conferir na instalação (6.2)
  $t = New-Item -ItemType Directory (Join-Path $env:TEMP "restore-$(Get-Random)"); $g = New-Item -ItemType Directory "$t\gnupg"
  try {
    & "$gpg\gpg.exe" --homedir $g --import E:\chave-backup-privada.asc     # pendrive; pede a senha da chave
    & "$gpg\gpg.exe" --homedir $g --output "$t\pacote.tar" --decrypt C:\Backups\SistemaEstoque\diario\estoque_2026-12-04_1745.tar.gpg
    tar -xf "$t\pacote.tar" -C $t
    & "$pg\createdb.exe" -h 127.0.0.1 -U postgres -O estoque_user estoque_teste_restore
    & "$pg\pg_restore.exe" -h 127.0.0.1 -U postgres --no-owner --role=estoque_user -d estoque_teste_restore "$t\estoque.dump"
    C:\php84\php.exe C:\apps\sistema-estoque\artisan firearms:reconcile --dry-run --database=estoque_teste_restore
  } finally {
    & "$pg\dropdb.exe" -h 127.0.0.1 -U postgres --if-exists estoque_teste_restore
    & "$gpg\gpgconf.exe" --homedir $g --kill all
    Remove-Item -Recurse -Force $t     # chave privada e dump em claro nunca ficam no disco
  }
  ```
  Conferir a contagem de registros em `owners`, `firearms`, `service_orders` e `firearm_movements` e confirmar que a conciliação não aponta divergências.

### 6.5. Atualização manual (PHP, Apache, PostgreSQL)

Conferir uma vez por mês, junto com o teste de restauração, se há versão nova de correção.

**Antes de qualquer atualização ou deploy:**
1. Fazer backup **pelo Agendador** (botão direito em `SistemaEstoque - backup` > Executar), para rodar como `svc-estoque`. Rodar o `backup-db.ps1` como administrador deixa processos e travas do gpg no keyring. O "Executar" volta na hora e o backup roda em segundo plano: **esperar** antes de continuar. Apertar **F5** no Agendador, porque a tela não se atualiza sozinha, até aparecer "Pronto" com resultado `0x0`. Conferir também que o "Último horário de execução" e a nova linha de sucesso no `backup.log` são **desta** execução, e não de uma anterior.
2. **Desabilitar** as tarefas `SistemaEstoque - schedule` e `SistemaEstoque - backup`, para o `schedule` não rodar no meio da troca nem travar arquivos de `C:\php84`.
3. `Stop-Service Apache2.4`.

**Depois:**
1. Reabilitar as tarefas.
2. **Reiniciar o Windows.** Isso reativa o gatilho "Ao iniciar" do `schedule` e carrega qualquer mudança no PATH.
3. Conferir que a "Próxima execução" do `schedule` está no máximo 1 minuto à frente e testar o login.

- **PHP 8.4.x:**
  1. Baixar o zip **Thread Safe** novo.
  2. Renomear `C:\php84` para `C:\php84-anterior` e extrair o novo em `C:\php84`.
  3. Copiar de volta o `php.ini`.
  4. **Reaplicar as permissões da tabela da 6.3** em `C:\php84` (`/inheritance:r` e Leitura e execução `(OI)(CI)` para `Usuários`). A pasta nova, extraída na raiz do `C:\`, volta a herdar Modificar para "Usuários autenticados".
  5. `php -m` e `Start-Service Apache2.4`.
  6. Para voltar atrás, renomear as pastas de novo.
  - O suporte de segurança do PHP 8.4 termina em 31/12/2028; planejar a troca para a versão seguinte antes disso (pasta nova, mesmo rito).
- **Apache 2.4.x:**
  - o mesmo rito de pastas, preservando `conf\httpd.conf` e os arquivos incluídos por ele;
  - **reaplicar as permissões da tabela da 6.3** em `C:\Apache24`: `/inheritance:r`, Leitura e execução `(OI)(CI)` e Modificar `(OI)(CI)` de `svc-estoque` em `logs\`;
  - `C:\Apache24\bin\httpd.exe -t` antes de iniciar.
- **PostgreSQL 16.x** (versão menor): rodar o instalador EDB novo por cima. Ele mantém os dados e para e sobe o serviço.
  - **Mudar de versão principal** (16 para 17) não é atualização simples: exige `pg_dump` e `pg_restore`, ou `pg_upgrade`, e fica fora da v1.
  - O suporte do 16 vai até novembro de 2028.
- **Laravel e pacotes:**
  - `composer update` só no ambiente de desenvolvimento, com os testes passando;
  - no PC do cliente: `git pull`, `composer install --no-dev`, `php artisan migrate --force` e `php artisan optimize`;
  - depois, conferir as permissões de `storage\` (Modificar) e `bootstrap\cache\` (só leitura para a `svc-estoque`).
- Registrar cada atualização (data, de qual versão para qual) em `docs/atualizacoes.md` do repositório.

---

## 7. Estrutura Inicial do Projeto

### 7.1. Diretórios (o que muda em relação à v1)
```text
sistema-estoque/
├── app/
│   ├── Actions/Custody/      ApplyFirearmMovement, SequenceGenerator, RegisterFirearmEntryAction,
│   │                         RegisterFirearmExitAction, ReverseFirearmMovementAction, ReconcileFirearmsAction
│   ├── Console/Commands/     ReconcileFirearmsCommand
│   ├── DTOs/                 RegisterFirearmEntryData, RegisterFirearmExitData, FirearmReconciliationResult
│   ├── Enums/                FirearmType, RegistrySystem, TransitDocType, OwnerDocumentType,
│   │                         ServiceOrderStatus, MovementDirection, UserRole
│   ├── Exceptions/           FirearmAlreadyPresentException, FirearmNotPresentException,
│   │                         WithdrawerNotOwnerException, ReversalNotAllowedException, ImmutableRecordException
│   ├── Exports/              FirearmsPresentExport, CustodyBookExport, OwnerHistoryExport, FirearmHistoryExport
│   ├── Filament/Resources/   OwnerResource, FirearmResource, ServiceOrderResource, UserResource, ActivityLogResource
│   ├── Filament/Widgets/     FirearmsPresentWidget, DpaBasePendingWidget, ReconciliationAlertWidget
│   ├── Http/Controllers/     TermController, ReportExportController
│   ├── Models/               User, Owner, Firearm, ServiceOrder, FirearmMovement, DocumentSequence, FirearmReconciliation
│   ├── Observers/            FirearmMovementObserver
│   └── Policies/             OwnerPolicy, FirearmPolicy, ServiceOrderPolicy, UserPolicy, ActivityPolicy
├── config/company.php
├── database/seeders/         RolesAndPermissionsSeeder, AdminUserSeeder
├── deploy/windows/           apache-sistema-estoque.{cliente,portatil}.conf (trecho do httpd.conf), php.ini-ajustes.{cliente,portatil}.ini (diferenças do
│                             php.ini-production), tarefas do Agendador exportadas em XML
├── docs/                     modelo-de-dados.md, lgpd.md, implantacao.md, treinamento.md, cartaz-privacidade.md, img/
├── decisoes-arquitetura.md
├── DECISOES.md
├── resources/views/terms/    receipt-term, delivery-term
├── resources/views/reports/  firearms-present, custody-book, owner-history, firearm-history
├── scripts/                  backup-db.ps1, restore-test.ps1
└── tests/Feature/Custody/    EntryExitTest, ReversalTest, ReconcileTest, SecurityAndLgpdTest
```

### 7.2. Pacotes Composer
Os mesmos da v1, nas versões para Laravel 13 e PHP 8.4 (`DECISOES.md` D10, conferidas pelo agy em 05/12/2026): `laravel/framework ^13.0`, `filament/filament ^5.4` (traz `livewire/livewire ^4.2`), `spatie/laravel-permission ^8.0`, `spatie/laravel-activitylog ^5.1`, `barryvdh/laravel-dompdf ^3.1.2`, `openspout/openspout ^4.26`, `pestphp/pest ^4.0` (dev) e `pestphp/pest-plugin-laravel ^4.1` (dev).

- O OpenSpout fica no 4.x porque o `filament/actions` 5 exige `^4.23`.
- O Pest 4 usa o PHPUnit 12, o mesmo do esqueleto do Laravel 13. O Pest 5 exige `laravel/framework >=13.23` e PHPUnit 13; fica para uma atualização futura.
- O activitylog 5 mudou a API (conferido na Fase 1, 07/12/2026): `Spatie\Activitylog\Models\Concerns\LogsActivity`, `LogOptions::defaults()->logAll()->logExcept([...])` (o `logExcept` compara nomes exatos), o hook `beforeActivityLogged` no lugar de `tapActivity`, 1 migration publicada no passo 05, e os valores alterados ficam em `attribute_changes`.
- O Filament 5 traz o CSS pronto, e as cores do tema vêm do PHP (`->colors()`); não precisa de Node/npm, a não ser que se crie um tema CSS próprio.

### 7.3. Migrations
12 passos, na ordem de `docs/modelo-de-dados.md` (substitui as 14 da v1). O `activity_log` do spatie publica 1 migration no passo 05 (conferido na Fase 1).

### 7.4. Assinaturas das Actions
```php
final readonly class ApplyFirearmMovement      // só dentro de DB::transaction
{
    public function handle(Firearm $firearm, ServiceOrder $order, MovementDirection $direction,
        User $actor, ?FirearmMovement $reverses = null, ?string $reason = null,
        ?array $deliverySnapshot = null): FirearmMovement;   // obrigatório em 'out' normal
}
final readonly class RegisterFirearmEntryAction
{   /** @throws FirearmAlreadyPresentException */
    public function execute(RegisterFirearmEntryData $data, User $actor): ServiceOrder; }
final readonly class RegisterFirearmExitAction
{   /** @throws FirearmNotPresentException|WithdrawerNotOwnerException */
    public function execute(ServiceOrder $order, RegisterFirearmExitData $data, User $actor): ServiceOrder; }
final readonly class ReverseFirearmMovementAction
{   /** @throws ReversalNotAllowedException|FirearmAlreadyPresentException */
    public function execute(FirearmMovement $movement, string $reason, User $actor): FirearmMovement; }
final readonly class ReconcileFirearmsAction
{   public function execute(?User $triggeredBy = null, bool $dryRun = false, ?string $connection = null): FirearmReconciliationResult; }
```
As exceções de domínio viram `Notification::make()->danger()` no Filament, sem tela de erro 500.

---

## 8. Próximos Passos

### Pré-requisitos da Fase 0 (precisam de autorização do usuário)
- [ ] Criar as pastas da 6.2 (item 0). Depois, instalar nesta máquina, como administrador e com autorização do usuário: Visual C++ Redistributable x64, PostgreSQL 16, PHP 8.4 Thread Safe, Composer, Apache 2.4 (Apache Lounge) e Gpg4win, seguindo a seção 6.2. O Git já está instalado. O ambiente de desenvolvimento usa as mesmas versões e pastas do cliente.
- [ ] Confirmar com o cliente os itens marcados **[confirmar com o cliente]** em `DECISOES.md` e `docs/lgpd.md`. Nenhum deles bloqueia a Fase 0.

Estado em 09/12/2026: Fases 0 a 4 concluídas nesta máquina (ambiente portátil, `DECISOES.md` D11; o que depende do PC do cliente ficou para a Fase 5). Fase 3 concluída em 09/12/2026 (branch `fase-3`, 605 testes).

### Fase 0 — Fundação (concluída em 07/12/2026, em ambiente portátil)
- [ ] Criar o Laravel 13 e o repositório Git em `C:\apps\sistema-estoque` e copiar `decisoes-arquitetura.md`, `DECISOES.md` e `docs/` para dentro dele.
- [ ] Instalar os pacotes da 7.2 e inicializar o Filament e o Pest. Configurar o `.env` e o `.env.example` (6.2, item 5), o `phpunit.xml` apontando para `estoque_test` e o `config/company.php`.
- [ ] Só depois do projeto criado, configurar o Apache na porta `8080` (6.2, item 6), a conta `svc-estoque` e as permissões NTFS (6.3). Guardar os trechos em `deploy/windows/`.
- [ ] Prova da fase: os serviços `Apache2.4` e `postgresql-x64-16` rodando, `php artisan --version` respondendo, `php artisan migrate` aplicado e a página do Laravel abrindo em `http://localhost:8080`.

### Fase 1 — Banco, Enums e Models (concluída em 07/12/2026)
- [x] Os 12 passos de migration com os CHECKs, índices, triggers e FKs `ON DELETE RESTRICT` de `docs/modelo-de-dados.md`.
- [x] Enums, DTOs, exceções, Models (`SoftDeletes`, `LogsActivity` com `logExcept` dos campos sensíveis, `canAccessPanel`), `FirearmMovementObserver` e seeders (3 papéis e o admin).

### Fase 2 — Domínio e testes (Pest em PostgreSQL real) (concluída em 07/12/2026)
- [x] Actions da 7.4 e o comando `firearms:reconcile` no `schedule` do Laravel (diário às 12:00), disparado pelo Agendador de Tarefas.
- [x] Testes: entrada e saída com sucesso; bloqueio de arma já presente (inclusive com duas entradas concorrentes); saída de arma ausente; retirada por CPF diferente do dono; dono CNPJ com CPF do responsável; série vazia bloqueada; movimento imutável inclusive por SQL direto (trigger); estorno de entrada e de saída, com o `delivery_snapshot` preservado; estorno de movimento que não é o último bloqueado; estorno duplicado e estorno de estorno bloqueados; soft delete de arma presente bloqueado; marcação de `dpa_base_fix_pending` no estorno de OS já lançada; divergência detectada na conciliação; `activity_log` sem nenhum campo da lista de `docs/lgpd.md`.

### Fase 3 — Policies e painel Filament (concluída em 09/12/2026)
- [x] Policies da matriz 4.1, Resources, mascaramento para `viewer`, ação "Lançado no DPA-BASE" e os 3 widgets.
- [x] Herdado da Fase 2: ação "Restaurar" do `admin` (`DECISOES.md` D13) e `maxLength` igual ao da coluna em todos os campos de formulário.
- [x] Tema neutro com cor, logo e nome num único ponto de configuração (`DECISOES.md` D14). Permissões por papel, nada apagado de vez e sem busca global (D15).
- [ ] **Pendência aberta:** identidade visual aguardando a definição do cliente. Não bloqueia a fase.

### Fase 4 — Termos, livro e relatórios (concluída em 09/12/2026)
- [x] Termos de recebimento e entrega, livro em PDF com páginas numeradas e os 4 relatórios (CSV/XLSX/PDF). Livro em PDF de até 31 dias; CSV com `;`; série na URL do relatório 4 é risco aceito (D16).

### Fase 5 — Backup e implantação
- [ ] Aviso ao `admin` quando o backup falha (por exemplo, um widget no painel que lê o `backup.log` e acende quando o último backup tem mais de 1 dia útil).
- [ ] `scripts/backup-db.ps1` com GFS 7/4/3 e backup anual sem expiração, tarefas do Agendador (`schedule` a cada minuto, backup às 12:30 e 17:45) como `svc-estoque`, Gpg4win com a chave pública, sincronização na nuvem e ensaio com `scripts/restore-test.ps1` (`pg_restore` + `firearms:reconcile --dry-run`).
- [ ] IP fixo, firewall na 8080 (só perfil Privado e sub-rede local, preso ao `httpd.exe`), serviços Automáticos com recuperação, plano de energia sem suspensão, conta Padrão para o uso diário e Criptografia do dispositivo (se o hardware suportar), `APP_ENV=production` e `APP_DEBUG=false`, cartaz de privacidade no balcão e treinamento (entrada, entrega, estorno, DPA-BASE).
