# Decisões de Arquitetura — Sistema de Controle de Estoque e Movimentações

**Data:** 04/12/2026  
**Contexto do Projeto:** Sistema web para cadastro de clientes/fornecedores, catálogo de itens e controle de entradas e saídas de estoque com emissão de recibos e rastreabilidade completa, empacotado em Docker para rodar localmente na máquina Windows (16 GB de RAM) do cliente com possibilidade de acesso na rede local.  
**Status:** Arquitetura v1 fechada, revisada e pronta para implementação.  
**Stack Fechada:** PHP 8.3 + Laravel 12 + Filament 3.x + PostgreSQL 16 + Docker (WSL2)

---

## Sumário Executivo das Decisões

| Ponto | Tema | Decisão Principal |
| :--- | :--- | :--- |
| **1** | Base do Backend e Arquitetura | **Laravel 12 (PHP 8.3)** em monólito com **Filament 3.x (Livewire)** para gestão e **Blade** para recibos/impressão; futura API com Sanctum e eventual serviço Python separado para automações de PDF/XML ou IA. |
| **2** | Modelagem do Banco de Dados | **PostgreSQL 16** com ledger imutável (`stock_operations` + `stock_movements`) e saldo materializado em `item_balances` com conciliação diária. |
| **3** | Integridade do Estoque | Actions transacionais (`DB::transaction`) com hierarquia única de locks (`lockForUpdate`), `CHECK`s no banco e estorno compensatório no lugar de exclusão. |
| **4** | Segurança e Auditoria | RBAC (`admin`, `operator`, `viewer`) via `spatie/laravel-permission` + Policies, autoria dupla (`created_by` + `spatie/laravel-activitylog`) e `SoftDeletes` apenas nos cadastros. |
| **5** | Regras do Dia a Dia | Recibos A4/A5 em Blade + PDF (`barryvdh/laravel-dompdf`) com `customer_snapshot`, filtros práticos no Filament, 4 relatórios (CSV/XLSX via `openspout/openspout` e PDF) e lançamentos antigos imutáveis. |
| **6** | Docker no Windows e Backups | Docker Compose no WSL2 (Nginx + PHP 8.3-FPM + PostgreSQL 16 + Scheduler na porta `8080`) com limite de 4 GB no `.wslconfig` e backup `pg_dump -Fc` em horário comercial via Agendador de Tarefas do Windows (retenção 7/4/3). |

---

## 1. Ponto 1: Base do Backend e Arquitetura (Fechado)

- **Decisão:** Adotar **PHP 8.3** com **Laravel 12** (versão estável atual) em **arquitetura monolítica**, utilizando **Filament 3.x sobre Livewire** para o painel de gestão (CRUDs de clientes, itens, categorias, usuários e lançamentos de estoque) e **Blade** puro para telas fora do padrão administrativo (recibos, layouts de impressão e PDFs), sem frontend separado nem API na v1; caso surja aplicativo mobile futuramente, a API será exposta sobre o mesmo domínio utilizando **Laravel Sanctum**.
**Motivo (1 linha):** Maximiza produtividade e segurança padrão para um único desenvolvedor, mantendo caminho limpo para API futura ao isolar regras de negócio em camada de domínio.

### 1.1. Decisão Definitiva da Stack (PHP/Laravel + Filament vs. Python)

- **Escolha definitiva:** **PHP 8.3 com Laravel 12 + Filament 3.x**, mantendo integralmente toda a arquitetura definida neste documento sem reescrita (PostgreSQL 16, ledger imutável + `item_balances`, transações com `lockForUpdate()`, estorno compensatório, recibos HTML/PDF, Docker no WSL2 com Nginx + PHP-FPM e estratégia de backups).
- **Motivos registrados para a escolha:**
  1. **Entrega mais rápida com UI profissional pronta:** o Filament entrega CRUDs, filtros, formulários com repetidores de itens, modais de confirmação e widgets de dashboard prontos com mínimo código de frontend.
  2. **Previsibilidade em execução contínua (PHP-FPM *shared-nothing*):** cada requisição nasce limpa e termina sem estado residual em memória, tornando a operação por semanas no PC Windows do cliente mais estável e previsível.
  3. **Ecossistema maduro para sistemas comerciais:** pacotes consolidados e integrados ao Laravel cobrem permissões (`spatie/laravel-permission`), trilha de auditoria (`spatie/laravel-activitylog`), exportações em planilha (`openspout/openspout`) e geração de PDF (`barryvdh/laravel-dompdf`).
  4. **Preservação do desenho já validado:** evita retrabalho de reescrita deste documento e acelera a transição imediata para a codificação.
- **Evolução futura para Python (PDF/XML ou IA):** Caso o cliente passe a demandar leitura automática de XML/PDF de notas fiscais ou recursos de IA, essas rotinas entrarão como um **serviço Python separado (container sidecar)** dentro da mesma rede Docker (`estoque_net`), consumido pelo Laravel via HTTP interno sem misturar duas linguagens no monólito.

### 1.2. Organização Interna em Camadas (Monólito Desacoplado)

Para evitar que regras críticas de estoque fiquem presas a formulários do Filament (o que dificultaria testes automatizados e uma eventual API Sanctum), toda regra de negócio reside fora da camada de interface:

| Diretório | Responsabilidade | Exemplos |
| :--- | :--- | :--- |
| `app/Models/` | Entidades Eloquent, relacionamentos, casts e escopos. | `User`, `Customer`, `Category`, `Item`, `ItemBalance`, `DocumentSequence`, `StockOperation`, `StockMovement`, `StockReconciliation` |
| `app/Enums/` | Backed Enums nativos do PHP 8.3 para estados e tipos fechados. | `OperationType`, `OperationStatus`, `MovementDirection`, `CustomerKind`, `PersonType`, `UserRole` |
| `app/DTOs/` | Objetos imutáveis (`readonly`) de entrada e retorno entre UI/CLI e Actions. | `StockMovementLineData`, `RegisterStockEntryData`, `RegisterStockExitData`, `RegisterStockAdjustmentData`, `StockReconciliationResult` |
| `app/Exceptions/` | Exceções explícitas de domínio traduzidas em mensagens amigáveis na UI. | `InsufficientStockException`, `OperationAlreadyReversedException`, `ImmutableRecordException`, `InvalidStockOperationException` |
| `app/Actions/Stock/` | Casos de uso atômicos, executor único de locks e conciliação. | `ApplyStockMovements`, `SequenceGenerator`, `RegisterStockEntryAction`, `RegisterStockExitAction`, `RegisterStockAdjustmentAction`, `ReverseStockOperationAction`, `ReconcileStockAction` |
| `app/Observers/` | Proteção de invariantes em nível de Eloquent (ex: imutabilidade de movimentos). | `StockMovementObserver` |
| `app/Policies/` | Regras de autorização por papel e ação vinculadas aos Models. | `CustomerPolicy`, `CategoryPolicy`, `ItemPolicy`, `StockOperationPolicy`, `UserPolicy`, `ActivityPolicy` |
| `app/Filament/Resources/` | Telas administrativas CRUD, filtros, tabelas e fluxos do painel. | `CustomerResource`, `CategoryResource`, `ItemResource`, `StockOperationResource`, `UserResource`, `ActivityLogResource` |
| `app/Filament/Widgets/` | Indicadores operacionais e alertas na tela inicial. | `LowStockAlertWidget`, `ReconciliationAlertWidget`, `DailyMovementsChartWidget` |
| `app/Exports/` | Geradores streaming de CSV/XLSX sem estourar memória. | `StockPositionExport`, `ItemKardexExport`, `CustomerMovementsExport`, `LowStockExport` |
| `app/Http/Controllers/` | Endpoints autenticados fora do fluxo CRUD do Filament. | `ReceiptController`, `ReportExportController` |
| `resources/views/receipts/` | Templates Blade dedicados para impressão térmica/A4/A5 e PDF. | `receipt-a4.blade.php`, `receipt-a5.blade.php` |
| `resources/views/reports/` | Templates Blade para exportação PDF dos relatórios operacionais. | `stock-position.blade.php`, `item-kardex.blade.php`, `customer-movements.blade.php`, `low-stock.blade.php` |

---

## 2. Ponto 2: Modelagem Completa do Banco de Dados

- **Decisão:** Utilizar **PostgreSQL 16** com arquitetura híbrida de saldo: **ledger imutável (`stock_operations` + `stock_movements`) como fonte da verdade** combinado com a tabela dedicada **`item_balances` (1:1 com `items`) atualizada atomicamente na mesma transação**, auditada por rotina diária de conciliação (`php artisan stock:reconcile`).
**Motivo (1 linha):** Une leitura instantânea e lock pessimista isolado por item em `item_balances` com auditabilidade total e garantia matemática de consistência via ledger imutável e conciliação.

### Decisões Estruturais de Modelagem

1. **Por que separar `item_balances` de `items`:** Se o saldo ficasse diretamente em `items`, uma edição cadastral (descrição, categoria, preço padrão) competiria pelo mesmo lock de linha (`FOR UPDATE`) durante uma baixa concorrente de estoque. Isolando o saldo em `item_balances`, o lock pessimista afeta apenas o registro de saldo do item movimentado.
2. **Precisão numérica (`NUMERIC(14,3)`):** Todas as quantidades de estoque, saldos mínimos e movimentações usam `NUMERIC(14,3)` em vez de `INTEGER` ou `FLOAT`. Isso elimina erros de arredondamento de ponto flutuante e atende tanto unidades inteiras (`UN`, `CX`, `PC`) quanto fracionadas (`KG`, `MT`, `LT`), controladas pela flag `items.allows_fractional`.
3. **Dependência circular nas migrations (`item_balances.last_movement_id`):** Como `item_balances` referencia `items` e `stock_movements`, enquanto `stock_movements` referencia `items`, a coluna `item_balances.last_movement_id` é criada inicialmente sem chave estrangeira e recebe sua FK em uma migration dedicada logo após `create_stock_movements_table`.

### Diagrama Entidade-Relacionamento (ER)

```mermaid
erDiagram
    users ||--o{ customers : "created_by / updated_by"
    users ||--o{ items : "created_by / updated_by"
    users ||--o{ stock_operations : "created_by"
    users ||--o{ stock_movements : "created_by"
    users ||--o{ stock_reconciliations : "triggered_by"

    categories ||--o{ items : "categorizes"
    items ||--|| item_balances : "has_balance"
    items ||--o{ stock_movements : "moved_in"

    customers ||--o{ stock_operations : "participates_in"
    stock_operations ||--o{ stock_movements : "contains"
    stock_operations ||--o| stock_operations : "reverses"
    stock_movements ||--o| stock_movements : "reverses_line"
    stock_movements |o--o| item_balances : "last_movement"

    users {
        bigint id PK
        varchar name
        varchar email
        timestamptz email_verified_at
        boolean is_active
        timestamptz deleted_at
    }

    customers {
        bigint id PK
        varchar kind
        char person_type
        varchar name
        varchar document
        boolean is_active
        timestamptz deleted_at
    }

    categories {
        bigint id PK
        varchar name
        varchar slug
        boolean is_active
        timestamptz deleted_at
    }

    items {
        bigint id PK
        bigint category_id FK
        varchar sku
        varchar barcode
        varchar name
        varchar unit
        boolean allows_fractional
        numeric min_stock
        numeric default_unit_price
        boolean is_active
        timestamptz deleted_at
    }

    item_balances {
        bigint item_id PK
        numeric quantity
        bigint last_movement_id FK
        timestamptz last_reconciled_at
        timestamptz updated_at
    }

    document_sequences {
        varchar prefix PK
        smallint year PK
        bigint last_number
        timestamptz updated_at
    }

    stock_operations {
        bigint id PK
        varchar code
        varchar type
        varchar status
        bigint customer_id FK
        jsonb customer_snapshot
        bigint reversed_operation_id FK
        text reversal_reason
        timestamptz occurred_at
        bigint created_by FK
    }

    stock_movements {
        bigint id PK
        bigint operation_id FK
        bigint item_id FK
        varchar direction
        numeric quantity
        numeric signed_quantity
        numeric balance_before
        numeric balance_after
        numeric unit_price
        bigint reversed_movement_id FK
        bigint created_by FK
        timestamptz created_at
    }

    stock_reconciliations {
        bigint id PK
        timestamptz ran_at
        integer items_checked
        integer discrepancies_found
        varchar status
        jsonb details
        bigint triggered_by FK
    }

    activity_log {
        bigint id PK
        varchar log_name
        varchar event
        varchar subject_type
        bigint subject_id
        varchar causer_type
        bigint causer_id
        jsonb properties
        timestamptz created_at
    }
```

### Especificação Detalhada das Tabelas (PostgreSQL 16)

#### 2.1. `users`
Armazena os operadores e administradores do sistema (mantém compatibilidade direta com a migration base do Laravel 12).

| Coluna | Tipo PostgreSQL | Nulo | Default / Restrição | Descrição |
| :--- | :--- | :--- | :--- | :--- |
| `id` | `BIGSERIAL` | NÃO | `PK` | Identificador único do usuário. |
| `name` | `VARCHAR(160)` | NÃO | — | Nome completo do usuário. |
| `email` | `VARCHAR(160)` | NÃO | — | E-mail de login (normalizado em minúsculas). |
| `email_verified_at` | `TIMESTAMPTZ` | SIM | `NULL` | Timestamp de verificação de e-mail (padrão Laravel). |
| `password` | `VARCHAR(255)` | NÃO | — | Hash da senha (`bcrypt`). |
| `is_active` | `BOOLEAN` | NÃO | `true` | Bloqueia login e painel sem remover histórico. |
| `remember_token` | `VARCHAR(100)` | SIM | `NULL` | Token de sessão persistente do Laravel. |
| `created_at` | `TIMESTAMPTZ` | NÃO | `NOW()` | Data de criação. |
| `updated_at` | `TIMESTAMPTZ` | NÃO | `NOW()` | Data de atualização. |
| `deleted_at` | `TIMESTAMPTZ` | SIM | `NULL` | Soft delete para desligamento lógico. |

- **Índices:**
  - `uq_users_email_active`: `CREATE UNIQUE INDEX uq_users_email_active ON users (email) WHERE deleted_at IS NULL;`

#### 2.2. Tabelas RBAC (`spatie/laravel-permission`)
Gerenciadas pelas migrations padrão do pacote `spatie/laravel-permission`:

| Tabela | Propósito | Chaves Principais |
| :--- | :--- | :--- |
| `roles` | Papéis do sistema (`admin`, `operator`, `viewer`). | `id` PK, `UNIQUE(name, guard_name)` |
| `permissions` | Permissões granulares (ex: `stock.exit.create`, `stock.reverse`). | `id` PK, `UNIQUE(name, guard_name)` |
| `model_has_roles` | Vínculo polimórfico de usuário para papel. | PK `(role_id, model_id, model_type)` |
| `model_has_permissions` | Permissões diretas excepcionais no usuário (evitar uso na v1). | PK `(permission_id, model_id, model_type)` |
| `role_has_permissions` | Matriz de permissões atribuídas a cada papel. | PK `(permission_id, role_id)` |

#### 2.3. `customers`
Cadastro unificado de clientes (e eventuais fornecedores/terceiros em entradas e devoluções).

| Coluna | Tipo PostgreSQL | Nulo | Default / Restrição | Descrição |
| :--- | :--- | :--- | :--- | :--- |
| `id` | `BIGSERIAL` | NÃO | `PK` | Identificador único. |
| `kind` | `VARCHAR(20)` | NÃO | `'customer'`, `CHECK (kind IN ('customer','supplier','both'))` | Perfil de relacionamento. |
| `person_type` | `CHAR(2)` | NÃO | `CHECK (person_type IN ('PF','PJ'))` | Pessoa Física ou Jurídica. |
| `name` | `VARCHAR(160)` | NÃO | — | Nome completo ou Razão Social. |
| `trade_name` | `VARCHAR(160)` | SIM | `NULL` | Nome fantasia ou apelido. |
| `document` | `VARCHAR(20)` | NÃO | — | **Obrigatório (`NOT NULL`)**: CPF (11 dígitos) ou CNPJ (14 dígitos), normalizado somente com dígitos e validado por dígitos verificadores na aplicação. |
| `email` | `VARCHAR(160)` | SIM | `NULL` | E-mail de contato. |
| `phone` | `VARCHAR(30)` | SIM | `NULL` | Telefone / WhatsApp. |
| `zip_code` | `VARCHAR(10)` | SIM | `NULL` | CEP. |
| `address_street` | `VARCHAR(180)` | SIM | `NULL` | Logradouro. |
| `address_number` | `VARCHAR(30)` | SIM | `NULL` | Número. |
| `address_complement` | `VARCHAR(100)` | SIM | `NULL` | Complemento. |
| `address_district` | `VARCHAR(100)` | SIM | `NULL` | Bairro. |
| `address_city` | `VARCHAR(100)` | SIM | `NULL` | Cidade. |
| `address_state` | `CHAR(2)` | SIM | `NULL` | UF (ex: `SP`, `PR`). |
| `notes` | `TEXT` | SIM | `NULL` | Observações cadastrais gerais. |
| `is_active` | `BOOLEAN` | NÃO | `true` | Define se aceita novas movimentações. |
| `created_by` | `BIGINT` | SIM | `FK -> users.id ON DELETE SET NULL` | Quem cadastrou. |
| `updated_by` | `BIGINT` | SIM | `FK -> users.id ON DELETE SET NULL` | Quem editou por último. |
| `created_at` | `TIMESTAMPTZ` | NÃO | `NOW()` | Data de criação. |
| `updated_at` | `TIMESTAMPTZ` | NÃO | `NOW()` | Data de atualização. |
| `deleted_at` | `TIMESTAMPTZ` | SIM | `NULL` | Soft delete. |

- **Índices:**
  - `uq_customers_document_active`: `CREATE UNIQUE INDEX uq_customers_document_active ON customers (document) WHERE deleted_at IS NULL;`
  - `idx_customers_name`: `CREATE INDEX idx_customers_name ON customers (name);`
  - `idx_customers_active_kind`: `CREATE INDEX idx_customers_active_kind ON customers (is_active, kind) WHERE deleted_at IS NULL;`

#### 2.4. `categories`
Classificação organizacional de itens para filtros e relatórios.

| Coluna | Tipo PostgreSQL | Nulo | Default / Restrição | Descrição |
| :--- | :--- | :--- | :--- | :--- |
| `id` | `BIGSERIAL` | NÃO | `PK` | Identificador único. |
| `name` | `VARCHAR(100)` | NÃO | — | Nome da categoria. |
| `slug` | `VARCHAR(120)` | NÃO | — | Identificador URL-safe normalizado. |
| `description` | `TEXT` | SIM | `NULL` | Descrição opcional. |
| `is_active` | `BOOLEAN` | NÃO | `true` | Status ativo/inativo. |
| `created_at` | `TIMESTAMPTZ` | NÃO | `NOW()` | Data de criação. |
| `updated_at` | `TIMESTAMPTZ` | NÃO | `NOW()` | Data de atualização. |
| `deleted_at` | `TIMESTAMPTZ` | SIM | `NULL` | Soft delete. |

- **Índices:**
  - `uq_categories_slug_active`: `CREATE UNIQUE INDEX uq_categories_slug_active ON categories (slug) WHERE deleted_at IS NULL;`

#### 2.5. `items`
Catálogo mestre dos produtos/materiais controlados no estoque.

| Coluna | Tipo PostgreSQL | Nulo | Default / Restrição | Descrição |
| :--- | :--- | :--- | :--- | :--- |
| `id` | `BIGSERIAL` | NÃO | `PK` | Identificador único. |
| `category_id` | `BIGINT` | SIM | `FK -> categories.id ON DELETE RESTRICT` | Categoria do item. |
| `sku` | `VARCHAR(60)` | NÃO | — | Código interno único do item. |
| `barcode` | `VARCHAR(64)` | SIM | `NULL` | EAN/GTIN ou código de barras. |
| `name` | `VARCHAR(180)` | NÃO | — | Nome/descrição curta do item. |
| `description` | `TEXT` | SIM | `NULL` | Especificação técnica ou detalhada. |
| `unit` | `VARCHAR(16)` | NÃO | `'UN'` | Unidade de medida (`UN`, `CX`, `KG`, `MT`, `LT`). |
| `allows_fractional` | `BOOLEAN` | NÃO | `false` | Permite quantidades decimais nas movimentações. |
| `min_stock` | `NUMERIC(14,3)` | NÃO | `0`, `CHECK (min_stock >= 0)` | Estoque mínimo para alerta de reposição. |
| `default_unit_price` | `NUMERIC(12,2)` | SIM | `NULL`, `CHECK (default_unit_price >= 0)` | Preço unitário sugerido ao lançar. |
| `location` | `VARCHAR(80)` | SIM | `NULL` | Endereçamento físico (ex: `Prateleira B2`). |
| `is_active` | `BOOLEAN` | NÃO | `true` | Define se aceita novas entradas/saídas. |
| `created_by` | `BIGINT` | SIM | `FK -> users.id ON DELETE SET NULL` | Quem cadastrou. |
| `updated_by` | `BIGINT` | SIM | `FK -> users.id ON DELETE SET NULL` | Quem atualizou por último. |
| `created_at` | `TIMESTAMPTZ` | NÃO | `NOW()` | Data de criação. |
| `updated_at` | `TIMESTAMPTZ` | NÃO | `NOW()` | Data de atualização. |
| `deleted_at` | `TIMESTAMPTZ` | SIM | `NULL` | Soft delete. |

- **Índices:**
  - `uq_items_sku_active`: `CREATE UNIQUE INDEX uq_items_sku_active ON items (sku) WHERE deleted_at IS NULL;`
  - `uq_items_barcode_active`: `CREATE UNIQUE INDEX uq_items_barcode_active ON items (barcode) WHERE barcode IS NOT NULL AND deleted_at IS NULL;`
  - `idx_items_category_active`: `CREATE INDEX idx_items_category_active ON items (category_id, is_active) WHERE deleted_at IS NULL;`
  - `idx_items_name`: `CREATE INDEX idx_items_name ON items (name);`

#### 2.6. `item_balances`
Tabela 1:1 com `items` contendo o saldo atual materializado. Criada automaticamente no cadastro do item (`quantity = 0`).

| Coluna | Tipo PostgreSQL | Nulo | Default / Restrição | Descrição |
| :--- | :--- | :--- | :--- | :--- |
| `item_id` | `BIGINT` | NÃO | `PK`, `FK -> items.id ON DELETE RESTRICT` | Referência 1:1 ao item. |
| `quantity` | `NUMERIC(14,3)` | NÃO | `0`, `CHECK (quantity >= 0)` | Saldo atual protegido no banco contra negativo. |
| `last_movement_id` | `BIGINT` | SIM | `NULL`, `FK -> stock_movements.id ON DELETE SET NULL` | Último movimento aplicado *(FK criada na migration 13 após `stock_movements`)*. |
| `last_reconciled_at` | `TIMESTAMPTZ` | SIM | `NULL` | Timestamp da última conciliação sem divergência. |
| `updated_at` | `TIMESTAMPTZ` | NÃO | `NOW()` | Timestamp da última alteração de saldo. |

- **Índices:**
  - `idx_item_balances_quantity`: `CREATE INDEX idx_item_balances_quantity ON item_balances (quantity);`

#### 2.7. `document_sequences`
Controla contadores sequenciais anuais por prefixo sem lacunas ou colisões em concorrência.

| Coluna | Tipo PostgreSQL | Nulo | Default / Restrição | Descrição |
| :--- | :--- | :--- | :--- | :--- |
| `prefix` | `VARCHAR(10)` | NÃO | `PK (parte 1)`, `CHECK (prefix IN ('ENT','SAI','AJU','EST'))` | Prefixo da operação (`ENT`, `SAI`, `AJU`, `EST`). |
| `year` | `SMALLINT` | NÃO | `PK (parte 2)` | Ano calendário (ex: `2026`). |
| `last_number` | `BIGINT` | NÃO | `0` | Último sequencial emitido para o par `(prefix, year)`. |
| `updated_at` | `TIMESTAMPTZ` | NÃO | `NOW()` | Última emissão. |

#### 2.8. `stock_operations`
Cabeçalho de cada operação/documento de movimentação (equivalente ao recibo/guia). **Nunca sofre soft delete.**

- **Regras de negócio gravadas no schema:**
  - Na v1, `occurred_at` é **sempre definido pelo servidor com `NOW()` no momento da confirmação** (sem data retroativa editável), preservando ordem cronológica estrita entre `occurred_at`, `stock_movements.created_at` e a progressão `balance_before -> balance_after`.
  - Operações de estorno (`type = 'reversal'`) **herdam `customer_id` e `customer_snapshot`** da operação original para manter consistência no recibo de estorno e no relatório de movimentações por cliente.

| Coluna | Tipo PostgreSQL | Nulo | Default / Restrição | Descrição |
| :--- | :--- | :--- | :--- | :--- |
| `id` | `BIGSERIAL` | NÃO | `PK` | Identificador único. |
| `code` | `VARCHAR(32)` | NÃO | Único via `uq_stock_operations_code` | Código legível único (ex: `SAI-2026-000042`). |
| `type` | `VARCHAR(20)` | NÃO | `CHECK (type IN ('entry','exit','adjustment','reversal'))` | Natureza da operação. |
| `status` | `VARCHAR(24)` | NÃO | `'confirmed'`, `CHECK (status IN ('confirmed','reversed'))` | Estado da operação. |
| `customer_id` | `BIGINT` | SIM | `FK -> customers.id ON DELETE RESTRICT` | Cliente/fornecedor (obrigatório quando `type = 'exit'`; herdado no estorno). |
| `customer_snapshot` | `JSONB` | SIM | `NULL` | Cópia congelada de nome, CPF/CNPJ, telefone e endereço no ato do lançamento. |
| `reversed_operation_id` | `BIGINT` | SIM | `NULL`, `FK -> stock_operations.id ON DELETE RESTRICT` | Preenchido apenas quando `type = 'reversal'`. |
| `reversal_reason` | `TEXT` | SIM | `NULL` | Justificativa obrigatória (mín. 10 chars) quando `type = 'reversal'`. |
| `reference_document` | `VARCHAR(80)` | SIM | `NULL` | Número de NF, OS ou pedido externo. |
| `notes` | `TEXT` | SIM | `NULL` | Observações gerais/administrativas (obrigatório em `adjustment`). |
| `occurred_at` | `TIMESTAMPTZ` | NÃO | `NOW()` | Data/hora efetiva atribuída pelo servidor na confirmação. |
| `created_by` | `BIGINT` | NÃO | `FK -> users.id ON DELETE RESTRICT` | Operador responsável pelo lançamento. |
| `created_at` | `TIMESTAMPTZ` | NÃO | `NOW()` | Timestamp de criação. |
| `updated_at` | `TIMESTAMPTZ` | NÃO | `NOW()` | Timestamp de atualização (`status = 'reversed'` ou edição de `reference_document`/`notes`). |

- **Constraints `CHECK` de tabela:**
  - `chk_stock_ops_exit_customer`: `CHECK (type <> 'exit' OR customer_id IS NOT NULL)`
  - `chk_stock_ops_reversal_link`: `CHECK ((type = 'reversal') = (reversed_operation_id IS NOT NULL))`
  - `chk_stock_ops_no_self_reversal`: `CHECK (reversed_operation_id IS NULL OR reversed_operation_id <> id)`
  - `chk_stock_ops_no_reverse_of_reversal`: `CHECK (type <> 'reversal' OR status = 'confirmed')`
  - `chk_stock_ops_reversal_reason`: `CHECK (type <> 'reversal' OR (reversal_reason IS NOT NULL AND length(trim(reversal_reason)) >= 10))`

- **Índices:**
  - `uq_stock_operations_code`: `CREATE UNIQUE INDEX uq_stock_operations_code ON stock_operations (code);`
  - `idx_stock_operations_type_occurred`: `CREATE INDEX idx_stock_operations_type_occurred ON stock_operations (type, occurred_at DESC);`
  - `idx_stock_operations_customer_occurred`: `CREATE INDEX idx_stock_operations_customer_occurred ON stock_operations (customer_id, occurred_at DESC);`
  - `idx_stock_operations_created_by`: `CREATE INDEX idx_stock_operations_created_by ON stock_operations (created_by, created_at DESC);`
  - `uq_stock_operations_single_reversal`: `CREATE UNIQUE INDEX uq_stock_operations_single_reversal ON stock_operations (reversed_operation_id) WHERE reversed_operation_id IS NOT NULL;` *(trava contra estorno integral duplicado e já atende consultas por `reversed_operation_id`).*

#### 2.9. `stock_movements`
Linhas do ledger (kardex). **Estritamente imutável: não possui `updated_at` nem `deleted_at`.**

| Coluna | Tipo PostgreSQL | Nulo | Default / Restrição | Descrição |
| :--- | :--- | :--- | :--- | :--- |
| `id` | `BIGSERIAL` | NÃO | `PK` | Identificador único do movimento. |
| `operation_id` | `BIGINT` | NÃO | `FK -> stock_operations.id ON DELETE RESTRICT` | Cabeçalho da operação. |
| `item_id` | `BIGINT` | NÃO | `FK -> items.id ON DELETE RESTRICT` | Item movimentado (único por operação). |
| `direction` | `VARCHAR(3)` | NÃO | `CHECK (direction IN ('in','out'))` | Direção física no estoque. |
| `quantity` | `NUMERIC(14,3)` | NÃO | `CHECK (quantity > 0)` | Magnitude positiva da movimentação. |
| `signed_quantity` | `NUMERIC(14,3)` | NÃO | `CHECK (signed_quantity <> 0)` | `+quantity` quando `in` e `-quantity` quando `out` (facilita `SUM()`). |
| `balance_before` | `NUMERIC(14,3)` | NÃO | `CHECK (balance_before >= 0)` | Saldo do item imediatamente antes da linha. |
| `balance_after` | `NUMERIC(14,3)` | NÃO | `CHECK (balance_after >= 0)` | Saldo imediatamente após a linha. |
| `unit_price` | `NUMERIC(12,2)` | SIM | `NULL`, `CHECK (unit_price >= 0)` | Preço unitário congelado no ato da operação. |
| `reversed_movement_id` | `BIGINT` | SIM | `NULL`, `FK -> stock_movements.id ON DELETE RESTRICT` | Linha original compensada em caso de estorno (prepara estorno parcial futuro). |
| `notes` | `VARCHAR(255)` | SIM | `NULL` | Observação específica da linha. |
| `created_by` | `BIGINT` | NÃO | `FK -> users.id ON DELETE RESTRICT` | Usuário executor. |
| `created_at` | `TIMESTAMPTZ` | NÃO | `NOW()` | Timestamp imutável do lançamento. |

- **Constraints `CHECK` de tabela:**
  - `chk_stock_mov_signed_match`: `CHECK ((direction = 'in' AND signed_quantity = quantity) OR (direction = 'out' AND signed_quantity = -quantity))`
  - `chk_stock_mov_balance_before`: `CHECK (balance_before >= 0)`
  - `chk_stock_mov_balance_math`: `CHECK (balance_after = balance_before + signed_quantity)`

- **Índices:**
  - `uq_stock_movements_operation_item`: `CREATE UNIQUE INDEX uq_stock_movements_operation_item ON stock_movements (operation_id, item_id);` *(proíbe o mesmo item repetido em duas linhas da mesma operação).*
  - `idx_stock_movements_item_kardex`: `CREATE INDEX idx_stock_movements_item_kardex ON stock_movements (item_id, created_at DESC, id DESC);`
  - `uq_stock_movements_single_reversal`: `CREATE UNIQUE INDEX uq_stock_movements_single_reversal ON stock_movements (reversed_movement_id) WHERE reversed_movement_id IS NOT NULL;` *(garante unicidade de estorno por linha na v1; facilmente removível caso haja estorno parcial na v2).*
  - `idx_stock_movements_created_at`: `CREATE INDEX idx_stock_movements_created_at ON stock_movements (created_at DESC);`

#### 2.10. `stock_reconciliations`
Registra todas as execuções automáticas ou manuais da rotina de conciliação entre `item_balances` e `stock_movements`.

| Coluna | Tipo PostgreSQL | Nulo | Default / Restrição | Descrição |
| :--- | :--- | :--- | :--- | :--- |
| `id` | `BIGSERIAL` | NÃO | `PK` | Identificador único. |
| `ran_at` | `TIMESTAMPTZ` | NÃO | `NOW()` | Data/hora da verificação. |
| `items_checked` | `INTEGER` | NÃO | — | Quantidade total de itens auditados. |
| `discrepancies_found` | `INTEGER` | NÃO | — | Quantidade de divergências detectadas. |
| `status` | `VARCHAR(20)` | NÃO | `CHECK (status IN ('ok','mismatch_detected'))` | Resultado da execução. |
| `details` | `JSONB` | SIM | `NULL` | Lista de `item_id`, `balance_qty`, `ledger_qty` e diferença quando houver divergência. |
| `triggered_by` | `BIGINT` | SIM | `NULL`, `FK -> users.id ON DELETE SET NULL` | `NULL` se cron/scheduler; ID do usuário se manual. |

- **Índices:**
  - `idx_stock_reconciliations_ran_at`: `CREATE INDEX idx_stock_reconciliations_ran_at ON stock_reconciliations (ran_at DESC);`

#### 2.11. `activity_log` (`spatie/laravel-activitylog`)
Trilha geral de auditoria do sistema, configurada com coluna `properties` em `JSONB` no PostgreSQL.

| Coluna | Tipo PostgreSQL | Nulo | Default / Restrição | Descrição |
| :--- | :--- | :--- | :--- | :--- |
| `id` | `BIGSERIAL` | NÃO | `PK` | Identificador único do evento. |
| `log_name` | `VARCHAR(255)` | SIM | `'default'` | Canal de log (`default`, `stock`, `auth`). |
| `description` | `TEXT` | NÃO | — | Descrição legível do evento. |
| `subject_type` | `VARCHAR(255)` | SIM | `NULL` | Classe do Model afetado. |
| `subject_id` | `BIGINT` | SIM | `NULL` | ID do registro afetado. |
| `event` | `VARCHAR(255)` | SIM | `NULL` | Evento (`created`, `updated`, `stock.exit`, `stock.reversal`, etc.). |
| `causer_type` | `VARCHAR(255)` | SIM | `NULL` | Classe do autor (`App\Models\User`). |
| `causer_id` | `BIGINT` | SIM | `NULL` | ID do usuário autor. |
| `properties` | `JSONB` | SIM | `NULL` | `old`, `attributes`, `ip_address`, `user_agent`, `operation_code`. |
| `batch_uuid` | `UUID` | SIM | `NULL` | Agrupamento de eventos da mesma ação. |
| `created_at` | `TIMESTAMPTZ` | SIM | `NULL` | Data/hora do registro. |
| `updated_at` | `TIMESTAMPTZ` | SIM | `NULL` | Padrão do pacote. |

- **Índices:**
  - `idx_activity_log_subject`: `(subject_type, subject_id)`
  - `idx_activity_log_causer`: `(causer_type, causer_id)`
  - `idx_activity_log_created_at`: `(created_at DESC)`

#### 2.12. Tabelas Operacionais Padrão do Laravel 12
Na v1, mantemos as migrations padrão do Laravel 12 para `sessions`, `cache`, `cache_locks`, `password_reset_tokens`, `jobs`, `job_batches` e `failed_jobs`, configurando no `.env`:
- `SESSION_DRIVER=database`
- `CACHE_STORE=database`
- `QUEUE_CONNECTION=sync`

Isso elimina a necessidade de subir um container Redis e um worker de filas separado na v1, mantendo troca trivial por variável de ambiente se o sistema crescer.

---

## 3. Ponto 3: Integridade do Estoque

- **Decisão:** Todas as movimentações de estoque são executadas exclusivamente por **Actions transacionais (`DB::transaction(..., attempts: 3)`) com hierarquia única de locks pessimistas (`lockForUpdate()` em `item_balances` ordenado por `item_id ASC`)**, dupla proteção contra saldo negativo (validação na aplicação + `CHECK (quantity >= 0)` no PostgreSQL) e **estorno por operação compensatória** no lugar de exclusão ou edição.
**Motivo (1 linha):** Elimina condições de corrida, deadlocks e estoque negativo em acessos concorrentes, preservando rastreabilidade contábil integral de entradas, saídas e estornos.

### 3.1. Hierarquia Global de Locks e Fluxo Atômico (Entrada, Saída e Ajuste)

Para garantir ausência total de deadlocks entre operações simultâneas (inclusive quando um `admin` estorna enquanto um `operator` dá baixa nos mesmos itens), **toda Action transacional adquire locks sempre nesta ordem fixa**:
1. **`stock_operations`** *(somente em estornos, `lockForUpdate()` na operação original)*;
2. **`item_balances`** *(sempre ordenados por `item_id ASC` via `SELECT ... ORDER BY item_id ASC FOR UPDATE`)*;
3. **`document_sequences`** *(sempre por último, já após todas as validações de saldo serem aprovadas)*.

**Fluxo passo a passo:**
1. **Validação prévia de domínio (antes de abrir lock):**
   - **Proibição de item duplicado:** é **proibido repetir o mesmo `item_id` na mesma operação** (validado no Repeater do Filament via `->distinct()`, no DTO/Action lançando `InvalidStockOperationException`, e blindado pelo índice único `uq_stock_movements_operation_item`).
   - Confirmar que todos os itens da operação existem e estão ativos (`is_active = true`, `deleted_at IS NULL`).
   - Confirmar que `quantity > 0` e validar fração: se `item.allows_fractional === false`, exigir parte fracionária igual a zero.
   - Em operações de saída (`exit`), exigir `customer_id` ativo (`is_active = true`, `deleted_at IS NULL`).
2. **Abertura de transação e lock pessimista ordenado:**
   - Iniciar `DB::transaction(function () { ... }, attempts: 3)`.
   - Ordenar os `item_id` envolvidos em **ordem crescente** antes de executar `SELECT * FROM item_balances WHERE item_id IN (...) ORDER BY item_id ASC FOR UPDATE`.
3. **Validação de saldo sob o lock:**
   - Para cada linha com direção `out`, validar **dentro do lock** se `balance.quantity >= line.quantity`.
   - Se insuficiente, abortar imediatamente lançando `InsufficientStockException` (o rollback desfaz toda a operação sem queimar sequencial em `document_sequences` nem gravar movimento parcial).
4. **Geração atômica do código da operação (`SequenceGenerator`):**
   - Executada sempre por último com SQL upsert atômico (elimina race condition na primeira operação do ano e reduz contenção):
     ```sql
     INSERT INTO document_sequences (prefix, year, last_number, updated_at)
     VALUES (?, ?, 1, NOW())
     ON CONFLICT (prefix, year)
     DO UPDATE SET last_number = document_sequences.last_number + 1, updated_at = NOW()
     RETURNING last_number;
     ```
5. **Persistência atômica via `ApplyStockMovements` e auditoria:**
   - Capturar `customer_snapshot` em JSON com os dados vigentes do cliente (quando houver `customer_id`).
   - Criar o registro em `stock_operations` com `occurred_at = NOW()`.
   - Para cada item: calcular `balance_before`, `balance_after`, inserir linha imutável em `stock_movements` e atualizar `item_balances` (`quantity = balance_after`, `last_movement_id`, `updated_at`).
   - Gravar evento explícito no `activity_log` dentro da mesma transação.

#### Regra Específica do Ajuste Manual (`RegisterStockAdjustmentAction`)
- Exclusivo para o papel **`admin`**;
- `customer_id = NULL` e `customer_snapshot = NULL`;
- Exige campo `notes` obrigatório (mínimo de **10 caracteres**) justificando inventário, quebra, perda ou avaria;
- Cada linha informa explicitamente `direction` (`in` para sobra de inventário ou `out` para perda/baixa) e `quantity > 0`, passando exatamente pelo mesmo executor `ApplyStockMovements` com lock pessimista e proteção contra saldo negativo.

### 3.2. Imutabilidade e Regras de Estorno (`ReverseStockOperationAction`)

- **Bloqueio físico de alteração/exclusão:**
  - `StockMovement` via `StockMovementObserver` bloqueia `updating` e `deleting` lançando `ImmutableRecordException`.
  - O Filament não registra `DeleteAction` nem `BulkDeleteAction` para `StockOperationResource` ou `StockMovement`.
- **Regras do estorno na v1:**
  - Na v1 o estorno é **integral** (estorna todos os itens da operação original de uma vez), mantendo `stock_movements.reversed_movement_id` já preparado caso seja necessário estorno parcial na v2.
  - Exige papel `admin` e preenchimento obrigatório de `reversal_reason` (mínimo 10 caracteres).
  - **Não é permitido estornar um estorno:** bloqueio explícito na Action quando `operation->type === OperationType::REVERSAL` (além da constraint `chk_stock_ops_no_reverse_of_reversal`).
  - Dentro de `DB::transaction(..., attempts: 3)` seguindo a **hierarquia única de locks**:
    1. **1º lock (`stock_operations`):** trava a operação original com `lockForUpdate()`, valida `type !== OperationType::REVERSAL` e `status === OperationStatus::CONFIRMED` (senão lança `OperationAlreadyReversedException`; concorrência extra também é barrada por `uq_stock_operations_single_reversal`).
    2. **2º lock (`item_balances`):** ordena os `item_id` dos movimentos originais em ordem crescente (`ORDER BY item_id ASC`) e trava `item_balances` com `lockForUpdate()`.
    3. **Validação e 3º lock (`document_sequences`):** valida saldo para os movimentos inversos (`in` vira `out`; `out` vira `in`) e só então chama `SequenceGenerator::nextCode(OperationType::REVERSAL, ...)` para gerar `EST-AAAA-NNNNNN`.
  - Cria a operação de estorno (`type = 'reversal'`, `status = 'confirmed'`, `reversed_operation_id = original.id`) **copiando `customer_id` e `customer_snapshot` da operação original**, marca a operação original com `status = 'reversed'` e grava os movimentos compensatórios via `ApplyStockMovements` preenchendo `reversed_movement_id`.
  - **Guarda ao estornar uma entrada:** Como estornar uma entrada gera movimentos de saída (`out`), o sistema valida se há saldo atual suficiente para retirar aquela quantidade. Se parte dos itens já tiver saído para clientes, o estorno da entrada é bloqueado com `InsufficientStockException` até que as respectivas saídas sejam estornadas primeiro.

### 3.3. Conciliação Diária (`php artisan stock:reconcile`)

Executada automaticamente todos os dias via Laravel Scheduler e também disponível sob demanda para o `admin` através do botão **"Executar Conciliação Agora"** no dashboard (`ReconcileStockAction::execute(triggeredBy: auth()->user())`):

```sql
SELECT
    i.id AS item_id,
    i.sku,
    ib.quantity AS balance_qty,
    COALESCE(SUM(sm.signed_quantity), 0) AS ledger_qty,
    (ib.quantity - COALESCE(SUM(sm.signed_quantity), 0)) AS diff
FROM items i
INNER JOIN item_balances ib ON ib.item_id = i.id
LEFT JOIN stock_movements sm ON sm.item_id = i.id
GROUP BY i.id, i.sku, ib.quantity
HAVING ib.quantity <> COALESCE(SUM(sm.signed_quantity), 0);
```

- **Comportamento:** Grava o resultado em `stock_reconciliations`. Se `discrepancies_found = 0`, atualiza `item_balances.last_reconciled_at = NOW()`. Se houver divergência (`mismatch_detected`), **nunca corrige silenciosamente**: grava os detalhes em `JSONB` e acende um banner/widget de alerta crítico para o `admin` no Filament investigar a causa raiz.
- **Modo de verificação (`--dry-run`):** O comando `php artisan stock:reconcile --dry-run` executa a checagem e retorna código de saída diferente de zero se houver divergências, **sem gravar** em `stock_reconciliations` nem alterar `last_reconciled_at` — usado no teste mensal de restauração de backup.

---

## 4. Ponto 4: Segurança e Auditoria

- **Decisão:** Controle de acesso baseado em papéis (**RBAC**) com **`spatie/laravel-permission` + Laravel Policies** (3 papéis: `admin`, `operator`, `viewer`), auditoria em 2 camadas (colunas de autoria + **`spatie/laravel-activitylog`**) e **`SoftDeletes` restrito aos cadastros mestres**.
**Motivo (1 linha):** Assegura segregação de funções, trilha completa de quem fez cada ação e preservação da integridade referencial de cadastros desativados ou arquivados.

### 4.1. Matriz de Permissões por Papel

| Recurso / Ação | `admin` | `operator` | `viewer` |
| :--- | :---: | :---: | :---: |
| Gerenciar usuários, papéis e status | Sim | Não | Não |
| Visualizar clientes, categorias e itens | Sim | Sim | Sim |
| Criar / editar clientes, categorias e itens | Sim | Sim | Não |
| Desativar (`is_active`) ou arquivar (`SoftDelete` / `restore`) cadastros | Sim | Não | Não |
| Lançar entrada (`entry`) e saída (`exit`) | Sim | Sim | Não |
| Lançar ajuste manual de inventário (`adjustment`) | Sim | Não | Não |
| Estornar operação (`reversal`) e "Estornar e Duplicar" | Sim | Não | Não |
| Editar `reference_document` / `notes` administrativas pós-lançamento | Sim | Não | Não |
| Emitir e reimprimir recibos (HTML/PDF) | Sim | Sim | Sim |
| Consultar relatórios e exportar CSV/XLSX/PDF | Sim | Sim | Sim |
| Visualizar tela global de auditoria (`activity_log`) e executar conciliação | Sim | Não | Não |

### 4.2. Auditoria de Autoria ("Quem Lançou o Quê")

1. **Camada relacional direta:** Toda operação e movimento grava `created_by` (`NOT NULL`, `FK -> users.id`); clientes e itens gravam `created_by` e `updated_by`.
2. **Camada histórica (`spatie/laravel-activitylog`):**
   - Cadastros (`User`, `Customer`, `Category`, `Item`) usam o trait `LogsActivity` com `logOnlyDirty()` e `dontSubmitEmptyLogs()`, excluindo explicitamente campos sensíveis (`password`, `remember_token`).
   - Ações de negócio gravam eventos nomeados com contexto adicional (`ip_address`, `user_agent`, `operation_code`, `reversed_operation_code`):
     - `stock.entry`, `stock.exit`, `stock.adjustment`, `stock.reversal`
     - `receipt.printed`
     - `auth.login`, `auth.failed` (via Listeners de autenticação do Laravel)
3. **Visibilidade no painel:** `ActivityLogResource` em modo estritamente somente leitura no Filament, acessível apenas ao `admin`, com filtros por usuário, evento, data e registro afetado.

### 4.3. Política de `SoftDeletes` vs. Imutabilidade

- **Usam `SoftDeletes`:** `users`, `customers`, `categories`, `items`.
  - No fluxo cotidiano, prefere-se desativar (`is_active = false`) para esconder de novas seleções sem ocultar do histórico.
  - `forceDelete()` é **bloqueado** via Policy e garantido no banco por `ON DELETE RESTRICT` sempre que houver movimentações ou vínculos históricos.
- **Não usam `SoftDeletes` (imutáveis):** `stock_operations`, `stock_movements`, `activity_log`, `stock_reconciliations`.

### 4.4. Endurecimento Básico de Segurança

- **Controle explícito de acesso ao painel Filament (`canAccessPanel`):** o Model `User` implementa `Filament\Models\Contracts\FilamentUser`:
  ```php
  public function canAccessPanel(Panel $panel): bool
  {
      return $this->is_active && ! $this->trashed();
  }
  ```
  Garante que usuário desativado ou soft-deleted tenha acesso imediatamente bloqueado mesmo que possua cookie de sessão ativo.
- **Hash de senhas:** `HASH_DRIVER=bcrypt` (nativo do Laravel e sem dependência extra de compilação no PHP Alpine).
- Expiração de sessão por inatividade (`SESSION_LIFETIME=120` minutos) e `SESSION_HTTP_ONLY=true`.
- Rate limiting na tela de login (`5` tentativas por minuto por e-mail/IP).
- Proteção CSRF ativa em todas as requisições Livewire/Filament e rotas Blade.
- Consultas exclusivamente via Eloquent/Query Builder parametrizado (zero concatenação SQL) e escape padrão `{{ }}` no Blade.
- `APP_DEBUG=false` obrigatório no ambiente instalado no cliente para não expor stack traces ou variáveis de ambiente.

---

## 5. Ponto 5: Regras do Dia a Dia do Cliente

- **Decisão:** Recibos imprimíveis em **Blade (`A4`/`A5` com `@media print`) + PDF via `barryvdh/laravel-dompdf`** baseados no `customer_snapshot`, filtros operacionais completos no Filament, 4 relatórios padrão (CSV/XLSX via `openspout/openspout` + PDF) e **imutabilidade estrita de lançamentos antigos** (correção apenas por estorno + novo lançamento).
**Motivo (1 linha):** Agiliza a rotina real de balcão e fechamento sem abrir margem para adulteração retroativa do histórico de estoque.

### 5.1. Recibos e Impressão

- **Rotas autenticadas (protegidas por `auth` + `StockOperationPolicy::view` via `ReceiptController`):**
  - `GET /operacoes/{operation}/recibo` (HTML otimizado para impressão direta com CSS `@media print` para folhas `A4` e `A5`).
  - `GET /operacoes/{operation}/recibo.pdf` (download/visualização em PDF gerado por `barryvdh/laravel-dompdf`).
- **Dados da empresa no cabeçalho:** Lidos de **`config/company.php` alimentado pelo `.env`** na v1 (`COMPANY_NAME`, `COMPANY_DOCUMENT`, `COMPANY_PHONE`, `COMPANY_ADDRESS`). Simples de manter e fácil de migrar para uma tabela `settings` editável na v2 se necessário.
- **Regra de exibição de valores no recibo:**
  - Exibe as colunas `Valor Unit.` e `Subtotal` automaticamente quando ao menos um item da operação tiver `unit_price` preenchido;
  - Oculta automaticamente quando todos os preços forem `NULL`;
  - Aceita o parâmetro de query `?ocultar_valores=1` para imprimir guia cega de conferência/separação mesmo em operações com preço lançado.
- **Conteúdo obrigatório do recibo:**
  - Cabeçalho da empresa (`config/company.php`).
  - Código único da operação (`SAI-2026-000042`), tipo, data/hora (`occurred_at`) e referência externa (NF/OS/Pedido, se houver).
  - Quando `status === 'reversed'` (ou `type === 'reversal'`): faixa/marca d'água vermelha bem visível **"DOCUMENTO ESTORNADO"** (ou **"COMPROVANTE DE ESTORNO"**) indicando o código da operação relacionada e o motivo.
  - Dados do cliente lidos de **`customer_snapshot`** (garantindo que edições futuras no cadastro do cliente nunca alterem recibos antigos).
  - Tabela de itens movimentados: `SKU`, descrição, unidade, quantidade (e valores conforme a regra acima).
  - Observações, nome do operador (`created_by`) e blocos de assinatura ("Entregue por" / "Recebido por" com linha para nome e documento/data).
  - **Reimpressão:** Liberada para qualquer usuário autenticado com permissão de visualização, gravando evento `receipt.printed` no `activity_log` e imprimindo no rodapé a data/hora da impressão atual.

### 5.2. Filtros Essenciais no Painel Filament

- **Itens (`ItemResource`):**
  - Busca rápida por `SKU`, `barcode` (compatível com leitor USB) e `name`.
  - Filtros por `category_id`, `is_active` e filtro rápido **"Abaixo do mínimo / Estoque zerado"** (`item_balances.quantity <= items.min_stock`).
- **Clientes (`CustomerResource`):**
  - Busca por `name`, `trade_name`, `phone` e `document` (normalizando pontos, traços e barras antes da query para aceitar busca com ou sem máscara).
  - Filtros por `person_type` (`PF`/`PJ`), `kind` (`Cliente`/`Fornecedor`/`Ambos`) e `is_active`.
- **Operações e Movimentações (`StockOperationResource`):**
  - Busca por código (`code`), documento de referência (`reference_document`), cliente e nome/SKU de item contido nos movimentos.
  - Filtros por período predefinido (`Hoje`, `Últimos 7 dias`, `Mês atual`, `Intervalo customizado` sobre `occurred_at`), `type`, `status`, `customer_id` e `created_by`.

### 5.3. Os 4 Relatórios da v1 (Exportação CSV/XLSX e PDF)

A exportação **CSV/XLSX** é gerada em streaming pelo `ReportExportController` usando **`openspout/openspout`** com `response()->streamDownload()` de forma síncrona (baixo uso de memória e sem exigir worker de fila na v1); a exportação **PDF** utiliza `barryvdh/laravel-dompdf` com views em `resources/views/reports/`:

1. **Posição Atual de Estoque:** Lista todos os itens ativos com categoria, localização, unidade, saldo atual (`item_balances.quantity`), estoque mínimo, status (`OK`, `Abaixo do Mínimo`, `Zerado`) e valor estimado (`quantity * default_unit_price`).
2. **Extrato / Kardex por Item no Período:** Histórico cronológico de um item específico exibindo operação, cliente/origem, `balance_before`, entrada/saída (`signed_quantity`), `balance_after` e operador.
3. **Movimentações por Cliente no Período:** Todas as entradas/saídas/estornos vinculados a um cliente selecionado em um intervalo de datas, com totais por item para conferência e fechamento.
4. **Itens Abaixo do Mínimo (Lista de Reposição):** Itens ativos onde `quantity <= min_stock`, ordenados pela criticidade/déficit, com widget correspondente na tela inicial do Filament.

### 5.4. Tratamento da Edição de Lançamentos Antigos

- **Regra absoluta de imutabilidade:** Após confirmada, nenhuma operação permite editar `type`, `customer_id`, `occurred_at`, lista de itens, quantidades, `unit_price` ou movimentos. Nem o papel `admin` tem botão para alterar valores retroativamente.
- **Fluxo oficial de correção ("Estornar e Duplicar"):** Para corrigir um erro (ex: quantidade digitada errada ou cliente errado), o `admin` aciona a ação **"Estornar e Duplicar para Correção"**:
  1. Solicita `reversal_reason` obrigatório;
  2. Executa `ReverseStockOperationAction` na operação incorreta;
  3. Redireciona para o formulário de nova operação pré-preenchido com os itens e cliente anteriores para ajustar e confirmar o novo lançamento válido.
- **Exceção administrativa controlada:** Apenas o `admin` pode editar os campos não-contábeis `reference_document` (ex: informar posteriormente o número da Nota Fiscal emitida) e `notes` administrativas. Toda alteração passa pelo `activity_log` registrando valor anterior e novo, sem alterar saldo nem `customer_snapshot`.
- **Isolamento histórico de cadastros:** Alterar nome/endereço em `customers` ou `default_unit_price` em `items` afeta apenas novos lançamentos; operações antigas preservam `customer_snapshot` e `stock_movements.unit_price`.

---

## 6. Ponto 6: Docker no Windows (WSL2) e Estratégia de Backup

- **Decisão:** Executar a stack Docker Compose dentro do **WSL2 (Ubuntu)** no PC Windows (16 GB RAM) com **PostgreSQL 16 (Alpine)**, **PHP 8.3-FPM (Alpine)**, **Nginx (Alpine)** na porta `8080` e container **Scheduler**, mantendo o código-fonte dentro do filesystem Linux do WSL2 com `.wslconfig` limitado a 4 GB de RAM, aliado a **backup lógico automático (`pg_dump -Fc`) em horário comercial via Agendador de Tarefas do Windows** com retenção 7/4/3 sincronizado para nuvem e teste mensal de restauração.
**Motivo (1 linha):** PostgreSQL 16 entrega constraints `CHECK`, índices parciais para soft deletes e `pg_dump` robusto, enquanto o stack isolado no WSL2 com limite de memória e backup em horário comercial garante estabilidade no PC Windows de 16 GB do cliente.

### 6.1. Justificativa: PostgreSQL 16 vs. MySQL 8

| Critério | PostgreSQL 16 (Escolhido) | MySQL 8 |
| :--- | :--- | :--- |
| Índices únicos parciais (`WHERE deleted_at IS NULL`) | **Nativo e simples** (permite recadastrar CPF/SKU após soft delete mantendo unicidade dos ativos). | Não suporta índices parciais; exige colunas geradas ou gambiarras de schema. |
| Constraints `CHECK` e integridade transacional | Suporte maduro e estrito (`CHECK (quantity >= 0)` e checks cruzados entre colunas). | Suportado a partir do 8.0.16, porém com histórico mais permissivo em coerções implícitas. |
| `JSONB` e fuso horário (`TIMESTAMPTZ`) | `JSONB` binário indexável e `TIMESTAMPTZ` robusto para `customer_snapshot` e `activity_log`. | `JSON` textual/binário sem paridade de operadores e `DATETIME` sem timezone nativo. |
| Backup lógico consistente online | `pg_dump -Fc` gera snapshot consistente sem travar leituras/escritas com simplicidade. | `mysqldump --single-transaction` funciona para InnoDB, mas é mais sensível a locks de metadados. |
| Consumo de RAM em repouso (Alpine) | Menor footprint ocioso (~40–100 MB em workloads pequenos). | Costuma iniciar com consumo base mais alto (~350–500 MB). |

### 6.2. Arquitetura de Containers (`docker-compose.yml` de Referência)

- **`app` (`sistema-estoque-app:local`, baseado em `php:8.3-fpm-alpine`):** Inclui obrigatoriamente as extensões `pdo_pgsql`, `pgsql`, `intl` *(obrigatória para o Filament)*, `zip`, `gd`, `mbstring`, `bcmath`, `opcache` e `exif`, além de `curl` e `tzdata`. Utiliza o diretório `storage/` direto do bind mount do WSL2 (sem volume sobreposto separado, garantindo visibilidade uniforme entre `app`, `scheduler` e `nginx`).
- **`nginx` (`nginx:1.27-alpine`):** Fixado na porta **`8080:80`** (evita conflitos com serviços nativos do Windows na porta `80`), serve assets estáticos (`public/build`, `public/css`, `public/js`) diretamente e encaminha PHP para `app:9000` via FastCGI (`client_max_body_size 16M`).
- **`db` (`postgres:16-alpine`):** Volume nomeado `pg_data`, `TZ=America/Sao_Paulo`, `healthcheck` com `pg_isready`, **sem expor a porta `5432` para a rede local** (apenas `127.0.0.1:5432` para manutenção local).
- **`scheduler`:** Reutiliza a imagem `sistema-estoque-app:local` construída pelo serviço `app` (sem rebuild duplicado), executando `php artisan schedule:work` para rodar `stock:reconcile` diariamente.

```yaml
services:
  app:
    build:
      context: .
      dockerfile: docker/php/Dockerfile
    image: sistema-estoque-app:local
    container_name: estoque_app
    restart: unless-stopped
    working_dir: /var/www/html
    env_file:
      - .env
    environment:
      TZ: America/Sao_Paulo
    volumes:
      - .:/var/www/html
    depends_on:
      db:
        condition: service_healthy
    networks:
      - estoque_net

  nginx:
    image: nginx:1.27-alpine
    container_name: estoque_nginx
    restart: unless-stopped
    ports:
      - "8080:80"
    volumes:
      - .:/var/www/html:ro
      - ./docker/nginx/default.conf:/etc/nginx/conf.d/default.conf:ro
    depends_on:
      - app
    networks:
      - estoque_net

  db:
    image: postgres:16-alpine
    container_name: estoque_db
    restart: unless-stopped
    env_file:
      - .env
    environment:
      POSTGRES_DB: ${DB_DATABASE:-estoque}
      POSTGRES_USER: ${DB_USERNAME:-estoque_user}
      POSTGRES_PASSWORD: ${DB_PASSWORD:?Definir DB_PASSWORD no .env}
      TZ: America/Sao_Paulo
    volumes:
      - pg_data:/var/lib/postgresql/data
      - /mnt/c/Backups/SistemaEstoque:/backups
    ports:
      - "127.0.0.1:5432:5432"
    healthcheck:
      test: ["CMD-SHELL", "pg_isready -U $${POSTGRES_USER} -d $${POSTGRES_DB}"]
      interval: 10s
      timeout: 5s
      retries: 5
    networks:
      - estoque_net

  scheduler:
    image: sistema-estoque-app:local
    container_name: estoque_scheduler
    restart: unless-stopped
    working_dir: /var/www/html
    command: php artisan schedule:work
    env_file:
      - .env
    environment:
      TZ: America/Sao_Paulo
    volumes:
      - .:/var/www/html
    depends_on:
      app:
        condition: service_started
      db:
        condition: service_healthy
    networks:
      - estoque_net

volumes:
  pg_data:

networks:
  estoque_net:
    driver: bridge
```

### 6.3. Cuidados Específicos para Windows + WSL2 (16 GB RAM)

1. **Limite de memória no `%USERPROFILE%\.wslconfig`:** Evita que a VM do WSL2 consuma memória em excesso e deixe o Windows lento durante o uso diário do escritório:
   ```ini
   [wsl2]
   memory=4GB
   processors=4
   swap=2GB
   ```
2. **Regra crítica de performance de disco (I/O):** O código do Laravel e os diretórios `vendor/` e `storage/` **devem ficar dentro do filesystem nativo Linux do WSL2** (ex: `~/apps/sistema-estoque`), **nunca** em `/mnt/c/...` (que atravessa o driver 9P e torna o Composer, Livewire e Laravel drasticamente lentos). O caminho Windows (`/mnt/c/Backups/SistemaEstoque`) é montado exclusivamente como pasta de saída dos arquivos de backup.
3. **Reinicialização após queda de energia ou Windows Update:**
   - Habilitar *"Start Docker Desktop when you sign in to your computer"* e manter `restart: unless-stopped` em todos os serviços.
   - Criar uma tarefa no Agendador de Tarefas do Windows no logon executando `wsl -d Ubuntu -e sh -lc "cd ~/apps/sistema-estoque && docker compose up -d"` após aguardar o serviço Docker subir.
   - *Ponto de atenção transparente:* no Windows Desktop comum, se a máquina reiniciar de madrugada sem logon automático configurado, o Docker Desktop só sobe após o usuário entrar no Windows. Caso o cliente passe a precisar de disponibilidade 24/7 sem logon manual, a evolução natural é migrar exatamente este mesmo `docker-compose.yml` para um mini-PC com Ubuntu Server ou uma VPS.
4. **Acesso por outros PCs na rede local:**
   - Configurar reserva de DHCP (IP fixo na LAN) no roteador do cliente para o PC servidor.
   - Liberar a porta `8080` (TCP entrada) no Windows Defender Firewall **somente para o perfil Rede Privada** (nunca Público).
   - Os demais computadores acessam via `http://<IP-FIXO-SERVIDOR>:8080`.

### 6.4. Estratégia de Backup e Teste de Restauração (3-2-1 Adaptada)

- **O quê salvar:**
  1. Dump lógico consistente em formato customizado comprimido (`pg_dump -Fc -Z 6`) executado via `docker exec estoque_db` *(nunca copiar a pasta física `/var/lib/postgresql/data` com o PostgreSQL ligado, pois gera backup corrompido)*.
  2. Cópia protegida do `.env` (contendo `APP_KEY` e credenciais) e dos arquivos em `storage/app` empacotados junto no diretório de backup.
- **Disparo único em horário comercial:** PCs de escritório frequentemente são desligados à noite. Por isso, o backup é disparado exclusivamente pelo **Agendador de Tarefas do Windows** duas vezes ao dia (**`12:30`** e **`17:45`**) executando:
  ```powershell
  wsl -d Ubuntu -e sh -lc "cd ~/apps/sistema-estoque && ./scripts/backup-db.sh"
  ```
- **Política de retenção (GFS):**
  - **7** backups diários (últimos 7 dias úteis);
  - **4** backups semanais (toda sexta-feira às `17:45`);
  - **3** backups mensais (último dia útil do mês).
- **Regra 3-2-1 aplicada ao cliente:**
  - **Cópia 1 (Local ativa):** Volume Docker `pg_data` no SSD do WSL2.
  - **Cópia 2 (Disco Windows + Nuvem automática):** Pasta `C:\Backups\SistemaEstoque` sincronizada automaticamente pelo cliente desktop do **Google Drive ou OneDrive** já utilizado no PC com histórico de versões ativo (protege contra falha do SSD e ransomware; `rclone` entra apenas como alternativa caso o cliente não utilize nenhum dos dois).
  - **Cópia 3 (Externa/Offline periódica):** Cópia semanal/mensal para HD externo ou máquina secundária do proprietário.
- **Teste mensal obrigatório de restauração:** Todo mês, validar em um banco temporário dentro do próprio container de banco usando o caminho interno `/backups/...` e executando a conciliação em `--dry-run`:
  ```bash
  docker exec estoque_db createdb -U estoque_user estoque_teste_restore
  docker exec estoque_db pg_restore -U estoque_user -d estoque_teste_restore /backups/diario/estoque_2026-12-04_1745.dump
  docker exec -e DB_DATABASE=estoque_teste_restore estoque_app php artisan stock:reconcile --dry-run
  docker exec estoque_db dropdb -U estoque_user estoque_teste_restore
  ```
  Conferir contagem de registros em `customers`, `items`, `stock_operations` e `stock_movements`, além de saída sem divergências no comando de conciliação.

---

## 7. Estrutura Inicial do Projeto Laravel + Filament

Esta seção serve como planta baixa pronta para iniciar a **Fase 0** e a **Fase 1** sem ambiguidades.

### 7.1. Estrutura de Diretórios Inicial

```text
sistema-estoque/
├── app/
│   ├── Actions/
│   │   └── Stock/
│   │       ├── ApplyStockMovements.php
│   │       ├── SequenceGenerator.php
│   │       ├── RegisterStockEntryAction.php
│   │       ├── RegisterStockExitAction.php
│   │       ├── RegisterStockAdjustmentAction.php
│   │       ├── ReverseStockOperationAction.php
│   │       └── ReconcileStockAction.php
│   ├── Console/
│   │   └── Commands/
│   │       └── ReconcileStockCommand.php
│   ├── DTOs/
│   │   ├── StockMovementLineData.php
│   │   ├── RegisterStockEntryData.php
│   │   ├── RegisterStockExitData.php
│   │   ├── RegisterStockAdjustmentData.php
│   │   └── StockReconciliationResult.php
│   ├── Enums/
│   │   ├── CustomerKind.php
│   │   ├── MovementDirection.php
│   │   ├── OperationStatus.php
│   │   ├── OperationType.php
│   │   ├── PersonType.php
│   │   └── UserRole.php
│   ├── Exceptions/
│   │   ├── ImmutableRecordException.php
│   │   ├── InsufficientStockException.php
│   │   ├── InvalidStockOperationException.php
│   │   └── OperationAlreadyReversedException.php
│   ├── Exports/
│   │   ├── CustomerMovementsExport.php
│   │   ├── ItemKardexExport.php
│   │   ├── LowStockExport.php
│   │   └── StockPositionExport.php
│   ├── Filament/
│   │   ├── Resources/
│   │   │   ├── ActivityLogResource.php
│   │   │   ├── CategoryResource.php
│   │   │   ├── CustomerResource.php
│   │   │   ├── ItemResource.php
│   │   │   ├── StockOperationResource.php
│   │   │   └── UserResource.php
│   │   └── Widgets/
│   │       ├── DailyMovementsChartWidget.php
│   │       ├── LowStockAlertWidget.php
│   │       └── ReconciliationAlertWidget.php
│   ├── Http/
│   │   └── Controllers/
│   │       ├── ReceiptController.php
│   │       └── ReportExportController.php
│   ├── Models/
│   │   ├── Category.php
│   │   ├── Customer.php
│   │   ├── DocumentSequence.php
│   │   ├── Item.php
│   │   ├── ItemBalance.php
│   │   ├── StockMovement.php
│   │   ├── StockOperation.php
│   │   ├── StockReconciliation.php
│   │   └── User.php
│   ├── Observers/
│   │   └── StockMovementObserver.php
│   └── Policies/
│       ├── ActivityPolicy.php
│       ├── CategoryPolicy.php
│       ├── CustomerPolicy.php
│       ├── ItemPolicy.php
│       ├── StockOperationPolicy.php
│       └── UserPolicy.php
├── config/
│   └── company.php
├── database/
│   ├── migrations/
│   └── seeders/
│       ├── AdminUserSeeder.php
│       └── RolesAndPermissionsSeeder.php
├── docker/
│   ├── nginx/
│   │   └── default.conf
│   └── php/
│       └── Dockerfile
├── docs/
│   └── decisoes-arquitetura.md
├── resources/
│   └── views/
│       ├── receipts/
│       │   ├── receipt-a4.blade.php
│       │   └── receipt-a5.blade.php
│       └── reports/
│           ├── customer-movements.blade.php
│           ├── item-kardex.blade.php
│           ├── low-stock.blade.php
│           └── stock-position.blade.php
├── scripts/
│   └── backup-db.sh
├── tests/
│   └── Feature/
│       └── Stock/
│           ├── ReconcileStockTest.php
│           ├── ReverseStockOperationTest.php
│           ├── StockEntryExitTest.php
│           └── StockSecurityAndPoliciesTest.php
└── docker-compose.yml
```

### 7.2. Pacotes Composer

| Pacote | Versão Alvo | Seção | Responsabilidade Exata |
| :--- | :--- | :--- | :--- |
| `laravel/framework` | `^12.0` | `require` | Core do Laravel 12 sobre PHP 8.3. |
| `filament/filament` | `^3.2` | `require` | Painel administrativo completo sobre Livewire (CRUDs, filtros, modais, widgets). |
| `spatie/laravel-permission` | `^6.0` | `require` | RBAC com papéis `admin`, `operator`, `viewer` e permissões integradas às Policies. |
| `spatie/laravel-activitylog` | `^4.8` | `require` | Auditoria automática de cadastros (`logOnlyDirty`) e eventos de negócio em `JSONB`. |
| `barryvdh/laravel-dompdf` | `^3.0` | `require` | Renderização dos recibos e dos 4 relatórios em PDF a partir das views Blade. |
| `openspout/openspout` | `^4.24` | `require` | Exportação streaming de relatórios em CSV e XLSX com baixo consumo de memória. |
| `pestphp/pest` | `^3.0` | `require-dev` | Framework de testes automatizados para regras de domínio e concorrência. |
| `pestphp/pest-plugin-laravel` | `^3.0` | `require-dev` | Helpers de banco, transações e asserções Laravel no Pest. |

### 7.3. Ordem das 14 Migrations Principais

| Ordem | Migration | Tabelas / Alterações | Ponto Crítico de Execução |
| :---: | :--- | :--- | :--- |
| **01** | `0001_01_01_000000_create_users_table` | `users`, `password_reset_tokens`, `sessions` | Adiciona `is_active`, `deleted_at` e índice único parcial `uq_users_email_active`. |
| **02** | `0001_01_01_000001_create_cache_table` | `cache`, `cache_locks` | Padrão Laravel 12 para `CACHE_STORE=database`. |
| **03** | `0001_01_01_000002_create_jobs_table` | `jobs`, `job_batches`, `failed_jobs` | Padrão Laravel 12 (mantido mesmo com `QUEUE_CONNECTION=sync`). |
| **04** | `create_permission_tables` | `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions` | Publicada pelo `spatie/laravel-permission`. |
| **05** | `create_activity_log_table` | `activity_log` | Consolidar `event`, `batch_uuid` e `properties` como `JSONB` no PostgreSQL. |
| **06** | `create_customers_table` | `customers` | Inclui `CHECK` de `kind`/`person_type` e índice parcial `uq_customers_document_active`. |
| **07** | `create_categories_table` | `categories` | Inclui índice parcial `uq_categories_slug_active`. |
| **08** | `create_items_table` | `items` | `NUMERIC(14,3)` para `min_stock`, FK `category_id` e índices parciais de `sku`/`barcode`. |
| **09** | `create_item_balances_table` | `item_balances` | Cria `last_movement_id` como `BIGINT NULL` **sem FK** ainda (evita dependência circular). |
| **10** | `create_document_sequences_table` | `document_sequences` | PK composta `(prefix, year)` e `CHECK` de prefixos permitidos. |
| **11** | `create_stock_operations_table` | `stock_operations` | Inclui as 5 `CHECK` constraints de tabela e `uq_stock_operations_single_reversal`. |
| **12** | `create_stock_movements_table` | `stock_movements` | Sem `updated_at`/`deleted_at`; inclui `CHECK`s matemáticos, `uq_stock_movements_operation_item` e `uq_stock_movements_single_reversal`. |
| **13** | `add_last_movement_fk_to_item_balances_table` | `ALTER TABLE item_balances` | Adiciona `FK (last_movement_id) -> stock_movements(id) ON DELETE SET NULL`. |
| **14** | `create_stock_reconciliations_table` | `stock_reconciliations` | Armazena execuções e snapshots JSONB de eventuais divergências. |

### 7.4. Serviços / Actions de Lançamento, Estorno e Conciliação

Toda escrita no estoque converge para um executor interno compartilhado (**`ApplyStockMovements`**), evitando duplicação da lógica de lock ordenado, validação de saldo e atualização de `item_balances`:

```php
<?php

namespace App\Actions\Stock;

// Executor interno compartilhado (chamado apenas dentro de DB::transaction pelas Actions públicas)
final readonly class ApplyStockMovements
{
    /**
     * 1. Ordena $lines por itemId ASC e trava item_balances com lockForUpdate().
     * 2. Valida frações (allows_fractional), status ativo e saldo >= quantity para linhas 'out'.
     * 3. Cria o cabeçalho via callback após SequenceGenerator gerar o código.
     * 4. Insere stock_movements imutáveis e atualiza item_balances.
     *
     * @param array<int, StockMovementLineData> $lines
     */
    public function handle(
        OperationType $type,
        ?Customer $customer,
        array $lines,
        User $actor,
        ?string $referenceDocument = null,
        ?string $notes = null,
        ?StockOperation $reversedOperation = null,
        ?string $reversalReason = null,
    ): StockOperation;
}

final readonly class SequenceGenerator
{
    public function nextCode(OperationType $type, int $year): string;
}

final readonly class RegisterStockEntryAction
{
    /** @throws InvalidStockOperationException */
    public function execute(RegisterStockEntryData $data, User $actor): StockOperation;
}

final readonly class RegisterStockExitAction
{
    /** @throws InvalidStockOperationException|InsufficientStockException */
    public function execute(RegisterStockExitData $data, User $actor): StockOperation;
}

final readonly class RegisterStockAdjustmentAction
{
    /** @throws InvalidStockOperationException|InsufficientStockException */
    public function execute(RegisterStockAdjustmentData $data, User $actor): StockOperation;
}

final readonly class ReverseStockOperationAction
{
    /** @throws InvalidStockOperationException|OperationAlreadyReversedException|InsufficientStockException */
    public function execute(StockOperation $operation, string $reason, User $actor): StockOperation;
}

final readonly class ReconcileStockAction
{
    public function execute(?User $triggeredBy = null, bool $dryRun = false): StockReconciliationResult;
}
```

- **Tratamento de exceções de domínio no Filament:** As 4 exceções (`InsufficientStockException`, `OperationAlreadyReversedException`, `ImmutableRecordException`, `InvalidStockOperationException`) são capturadas nas ações de criação/estorno dos Resources e convertidas em `Notification::make()->title(...)->danger()->send()`, mantendo o usuário na tela com os dados preenchidos para correção sem exibir tela de erro 500.

---

## 8. Próximos Passos de Implementação

### Fase 0 — Fundação do Projeto e Ambiente Docker
- [ ] Criar repositório Git dedicado do projeto (`~/apps/sistema-estoque` no WSL2) e mover este documento para `docs/decisoes-arquitetura.md` dentro do repositório.
- [ ] Criar `docker/php/Dockerfile` (PHP 8.3-FPM Alpine com `pdo_pgsql`, `pgsql`, `intl`, `zip`, `gd`, `mbstring`, `bcmath`, `opcache`, `exif`), `docker/nginx/default.conf` e `docker-compose.yml` (porta `8080:80`, imagem unificada para `app`/`scheduler`, sem volume sobreposto de storage).
- [ ] Inicializar projeto Laravel 12 via Composer e instalar pacotes base: `filament/filament`, `spatie/laravel-permission`, `spatie/laravel-activitylog`, `barryvdh/laravel-dompdf`, `openspout/openspout` e `pestphp/pest` (`--dev`).
- [ ] Configurar `.env` padrão (`DB_CONNECTION=pgsql`, `APP_TIMEZONE=America/Sao_Paulo`, `APP_LOCALE=pt_BR`, `SESSION_DRIVER=database`, `CACHE_STORE=database`, `QUEUE_CONNECTION=sync`, `HASH_DRIVER=bcrypt`), criar `config/company.php` e configurar `.wslconfig` no Windows.

### Fase 1 — Banco de Dados, Enums e Models
- [ ] Implementar as 14 migrations PostgreSQL exatamente na ordem da Seção 7.3 (sem dependência circular em `item_balances.last_movement_id`).
- [ ] Incluir todas as `CHECK` constraints de coluna e de tabela (`chk_stock_ops_*`, `chk_stock_mov_*`) e índices únicos parciais (`WHERE deleted_at IS NULL`, `uq_stock_operations_single_reversal`, `uq_stock_movements_operation_item` e `uq_stock_movements_single_reversal`).
- [ ] Criar os Backed Enums em `app/Enums/`, os DTOs em `app/DTOs/`, as Exceções em `app/Exceptions/`, os Models em `app/Models/` (`SoftDeletes` nos cadastros mestres, `LogsActivity` com `logOnlyDirty()`, `FilamentUser::canAccessPanel()` validando `is_active && ! $this->trashed()`), `StockMovementObserver` bloqueando `updating`/`deleting` e Seeders iniciais (3 papéis, permissões e usuário `admin` inicial).

### Fase 2 — Camada de Domínio, Concorrência e Testes Automatizados
- [ ] Implementar `SequenceGenerator`, `ApplyStockMovements`, `RegisterStockEntryAction`, `RegisterStockExitAction`, `RegisterStockAdjustmentAction`, `ReverseStockOperationAction` e `ReconcileStockAction` em `app/Actions/Stock/`.
- [ ] Criar o comando Artisan `stock:reconcile` com suporte a `--dry-run` e registrá-lo diariamente no Laravel Scheduler.
- [ ] Escrever suíte de testes automatizados (Pest contra PostgreSQL real) cobrindo: entrada e baixa com sucesso, bloqueio de saldo insuficiente, item fracionado vs. inteiro, bloqueio de item duplicado na mesma operação, ordenação de locks em múltiplos itens, bloqueio de alteração/exclusão de `stock_movements`, estorno integral, bloqueio de estorno duplicado, bloqueio de estorno de outro estorno, bloqueio de estorno de entrada sem saldo disponível e detecção de divergência na conciliação.

### Fase 3 — Segurança, Policies e Painel Filament
- [ ] Implementar Policies (`CustomerPolicy`, `CategoryPolicy`, `ItemPolicy`, `StockOperationPolicy`, `UserPolicy`, `ActivityPolicy`) alinhadas à matriz RBAC.
- [ ] Construir os Resources do Filament: `CustomerResource` (CPF/CNPJ obrigatório normalizado e validado por dígitos verificadores), `CategoryResource`, `ItemResource` (criação automática de `item_balances = 0` e filtro de estoque mínimo), `StockOperationResource` (Repeater com `->distinct()`, criação por tipo chamando as Actions e ação "Estornar e Duplicar para Correção" para `admin`), `UserResource` e `ActivityLogResource` (somente leitura para `admin`).
- [ ] Construir Widgets de dashboard (`LowStockAlertWidget`, `ReconciliationAlertWidget` com botão **"Executar Conciliação Agora"** para `admin` e resumo diário de entradas/saídas).

### Fase 4 — Recibos Blade, PDF e Relatórios
- [ ] Desenvolver templates Blade (`receipt-a4.blade.php` e `receipt-a5.blade.php`) via `ReceiptController` usando `config/company.php` e `customer_snapshot`, com regra de exibição de valores + `?ocultar_valores=1`, marca d'água **"DOCUMENTO ESTORNADO"** condicional, blocos de assinatura e log de impressão (`receipt.printed`).
- [ ] Configurar exportação PDF dos recibos e relatórios via `barryvdh/laravel-dompdf`.
- [ ] Implementar os 4 relatórios operacionais (Posição Atual, Extrato/Kardex por Item, Movimentações por Cliente e Itens Abaixo do Mínimo) com exportação síncrona em CSV/XLSX (`ReportExportController` + `openspout/openspout` via `streamDownload()`) e PDF.

### Fase 5 — Backup, Implantação no Cliente e Operação Assistida
- [ ] Criar `scripts/backup-db.sh` (`pg_dump -Fc -Z 6` + cópia de `.env` e `storage/app`) com rotação GFS (7 diários, 4 semanais, 3 mensais) salvando em `C:\Backups\SistemaEstoque` e configurar disparo pelo Agendador de Tarefas do Windows às `12:30` e `17:45`.
- [ ] Confirmar sincronização de `C:\Backups\SistemaEstoque` via Google Drive/OneDrive com histórico de versões ativo e executar o primeiro ensaio completo de `pg_restore` + `stock:reconcile --dry-run`.
- [ ] Configurar IP fixo na rede local, regra de firewall na porta `8080` (Rede Privada), tarefa de inicialização automática do Compose no logon do Windows e validar `APP_DEBUG=false`.
- [ ] Realizar treinamento rápido com o cliente (lançamento, recibo, estorno, troca de senha admin) e agendar revisão de acompanhamento após 15 dias de uso real.
