# Modelo de Dados v2 — Custodia de Armas para Manutencao

**Data:** 04/12/2026 (revisado apos review do agy)
**Substitui:** Secao 2 (modelagem) e Secao 7.3 (migrations) de `docs/decisoes-arquitetura-v1.md`.
**Decisoes de negocio:** `DECISOES.md`. **LGPD:** `docs/lgpd.md`. **Regras de fluxo:** `decisoes-arquitetura.md` secao 3.

O sistema controla **somente armas de clientes que entram e saem da oficina**. Nao ha estoque de pecas, quantidades, precos ou categorias.

## Ideia central

- `firearms`: ficha permanente da arma. A mesma arma pode voltar varias vezes.
- `service_orders` (OS): uma passagem da arma pela oficina. Abre na entrada e fecha na entrega.
- `firearm_movements`: o **livro de entrada e saida** exigido pela PF. Imutavel, com uma linha por entrada, saida ou estorno.
- A arma esta **presente** quando tem OS aberta e **ausente** quando nao tem.

## Convencoes gerais

- PK `id BIGSERIAL`. Timestamps em `TIMESTAMPTZ`.
- **Toda FK usa `ON DELETE RESTRICT`**: nada historico some em cascata.
- Cadastros (`owners`, `firearms`, `users`) tem `created_by` e `updated_by` (FK `users`, `NULL` permitido so para o seeder).
- Textos normalizados na aplicacao antes de gravar (`trim`; documentos so com digitos). Os CHECKs do banco sao a ultima defesa.

## Tabelas

### users (migration padrao do Laravel, alterada) — SoftDeletes
Colunas da v1: `name`, `email`, `password`, `is_active BOOLEAN NOT NULL DEFAULT true`, `remember_token`, `created_by` e `updated_by` (FK `users`, `NULL` so para o seeder), `deleted_at`. Indice `uq_users_email_active (email) WHERE deleted_at IS NULL`.
`forceDelete()` fica bloqueado (Policy + `ON DELETE RESTRICT`) se o usuario for autor de algum registro.

### owners (proprietarios) — SoftDeletes
| coluna | tipo | nulo | regra |
|---|---|---|---|
| document_type | VARCHAR(4) | nao | CHECK `IN ('cpf','cnpj')` |
| document | VARCHAR(14) | nao | so digitos; CHECK `(document_type='cpf' AND document ~ '^[0-9]{11}$') OR (document_type='cnpj' AND document ~ '^[0-9]{14}$')`; DV validado na aplicacao |
| name | VARCHAR(160) | nao | razao social se CNPJ |
| responsible_name | VARCHAR(160) | sim | |
| responsible_cpf | VARCHAR(11) | sim | CHECK `(document_type='cnpj' AND responsible_cpf IS NOT NULL AND responsible_name IS NOT NULL) OR (document_type='cpf' AND responsible_cpf IS NULL AND responsible_name IS NULL)`; CHECK `responsible_cpf IS NULL OR responsible_cpf ~ '^[0-9]{11}$'` |
| phone, email | VARCHAR(30), VARCHAR(160) | sim | |
| address_street, address_number, address_complement, address_district, address_city | VARCHAR(180/30/100/100/100) | sim | apagaveis a pedido apos a devolucao (LGPD) |
| address_state | CHAR(2) | sim | |
| zip_code | VARCHAR(8) | sim | |
| notes | TEXT | sim | |
| is_active | BOOLEAN | nao | default true |

- `uq_owners_document_active (document) WHERE deleted_at IS NULL`.
- **Soft delete bloqueado** se o dono tiver OS `open`. `forceDelete()` bloqueado se tiver qualquer OS.

### firearms (armas) — SoftDeletes
| coluna | tipo | nulo | regra |
|---|---|---|---|
| owner_id | BIGINT FK owners | nao | dono atual |
| type | VARCHAR(20) | nao | CHECK `IN ('pistola','revolver','espingarda','carabina','fuzil','outra')` |
| brand | VARCHAR(60) | nao | gravada em MAIUSCULAS e sem espacos nas pontas; CHECK `brand = upper(btrim(brand)) AND brand <> ''` |
| model | VARCHAR(60) | nao | |
| caliber | VARCHAR(30) | nao | |
| serial_number | VARCHAR(40) | nao | maiusculas, sem espacos; CHECK `serial_number ~ '^[A-Z0-9./-]+$' AND serial_number ~ '[A-Z0-9]'` (nao aceita vazio nem so pontuacao, D20) |
| registry_system | VARCHAR(6) | nao | CHECK `IN ('sinarm','sigma')` |
| registry_number | VARCHAR(40) | nao | **n° do registro permanente da arma** no SINARM/SIGMA (diferente do numero do CRAF, que e renovavel e fica na OS) |
| open_service_order_id | BIGINT FK service_orders | sim | nulo = ausente; alterado so pelas Actions |

- `uq_firearms_brand_serial_active (brand, serial_number) WHERE deleted_at IS NULL`.
- CHECK `chk_firearms_trashed_absent`: `deleted_at IS NULL OR open_service_order_id IS NULL`.
- **Soft delete bloqueado** com `open_service_order_id IS NOT NULL`. `forceDelete()` bloqueado se houver OS.
- **FK circular, assumida:** `firearms.open_service_order_id -> service_orders` e `service_orders.firearm_id -> firearms`. A migration 07 cria a coluna sem FK, e a 11 adiciona a FK depois que `service_orders` existe.

### service_orders (OS) — sem SoftDeletes
| coluna | tipo | nulo | regra |
|---|---|---|---|
| code | VARCHAR(20) | nao | UNIQUE; `OS-2026-000042` |
| firearm_id | FK firearms | nao | |
| owner_id | FK owners | nao | dono no momento da entrada |
| owner_snapshot | JSONB | nao | **so** `document_type`, `document`, `name`, `responsible_name`, `responsible_cpf`. **Sem telefone, e-mail ou endereco** (LGPD) |
| firearm_snapshot | JSONB | nao | `type`, `brand`, `model`, `caliber`, `serial_number`, `registry_system`, `registry_number` |
| craf_number | VARCHAR(40) | nao | n° do CRAF apresentado na entrada |
| craf_valid_until | DATE | sim | nulo = documento sem vencimento (ex.: funcional) |
| transit_doc_type | VARCHAR(10) | nao | CHECK `IN ('guia_pf','guia_eb','porte')` |
| transit_doc_number | VARCHAR(40) | nao | |
| transit_doc_issuer | VARCHAR(60) | nao | |
| transit_doc_valid_until | DATE | sim | nulo = sem vencimento |
| transit_doc_archived | BOOLEAN | nao | guia retida **ou** copia do porte arquivada na oficina (Portaria 2.259/2011, art. 3) |
| service_requested | TEXT | nao | |
| status | VARCHAR(10) | nao | CHECK `IN ('open','delivered','reversed')` |
| received_at | TIMESTAMPTZ | nao | `NOW()` do servidor |
| service_performed | TEXT | sim | |
| delivered_at | TIMESTAMPTZ | sim | `NOW()` do servidor |
| delivered_to_name | VARCHAR(160) | sim | |
| delivered_to_document | VARCHAR(11) | sim | CPF de quem retirou |
| delivered_to_id_doc | VARCHAR(60) | sim | documento de identidade apresentado (tipo + numero) |
| delivered_by | FK users | sim | |
| return_transit_doc_number | VARCHAR(40) | sim | guia de retorno, se houver |
| return_transit_doc_valid_until | DATE | sim | |
| dpa_base_entry_at, dpa_base_exit_at | TIMESTAMPTZ | sim | quando o lancamento manual no DPA-BASE foi confirmado |
| dpa_base_entry_by, dpa_base_exit_by | FK users | sim | |
| dpa_base_entry_protocol, dpa_base_exit_protocol | VARCHAR(60) | sim | protocolo do portal da PF, se houver |
| dpa_base_fix_pending | BOOLEAN | nao | default false; true quando se estorna um movimento **cuja direcao ja foi lancada** no DPA-BASE (`in` com `dpa_base_entry_at`, `out` com `dpa_base_exit_at`) |
| dpa_base_fix_notes | TEXT | sim | antes de limpar `dpa_base_exit_*` no estorno, a Action grava aqui o que estava lancado (data, protocolo) para orientar a correcao no portal; visivel para `admin` e `operator` |
| reference_notes | TEXT | sim | so `admin` edita |
| created_by | FK users | nao | |

CHECKs:
- `chk_so_delivered`: `status <> 'delivered' OR (delivered_at IS NOT NULL AND delivered_to_name IS NOT NULL AND delivered_to_document IS NOT NULL AND delivered_to_id_doc IS NOT NULL AND delivered_by IS NOT NULL AND service_performed IS NOT NULL)`
- `chk_so_not_delivered`: `status = 'delivered' OR (delivered_at IS NULL AND delivered_to_name IS NULL AND delivered_to_document IS NULL AND delivered_to_id_doc IS NULL AND delivered_by IS NULL AND service_performed IS NULL AND return_transit_doc_number IS NULL AND return_transit_doc_valid_until IS NULL AND dpa_base_exit_at IS NULL AND dpa_base_exit_by IS NULL AND dpa_base_exit_protocol IS NULL)`
- `chk_so_dates`: `delivered_at IS NULL OR delivered_at >= received_at`
- `chk_so_withdrawer_cpf`: `delivered_to_document IS NULL OR delivered_to_document ~ '^[0-9]{11}$'`

Indices:
- `uq_service_orders_one_open_per_firearm (firearm_id) WHERE status = 'open'`
- `idx_service_orders_owner (owner_id, received_at DESC)`
- `idx_service_orders_dpa_pending (id) WHERE (status <> 'reversed' AND dpa_base_entry_at IS NULL) OR (status = 'delivered' AND dpa_base_exit_at IS NULL) OR dpa_base_fix_pending`

Campos editaveis depois de criada a OS:
- **pela tela:**
  - `admin` e `operator`: `dpa_base_entry_*` e `dpa_base_exit_*` (acao "Lancado no DPA-BASE"), e zerar `dpa_base_fix_pending` (acao "Corrigido no DPA-BASE");
  - so `admin`: `reference_notes`;
- **so pelas Actions de saida e estorno:** `status`, `delivered_*`, `service_performed`, `return_transit_doc_*`, **ligar** `dpa_base_fix_pending` e gravar `dpa_base_fix_notes`.

### firearm_movements (o livro) — imutavel
| coluna | tipo | nulo | regra |
|---|---|---|---|
| service_order_id | FK service_orders | nao | |
| firearm_id | FK firearms | nao | |
| direction | VARCHAR(3) | nao | CHECK `IN ('in','out')` |
| is_reversal | BOOLEAN | nao | default false |
| reverses_movement_id | FK firearm_movements | sim | |
| reversal_reason | TEXT | sim | |
| delivery_snapshot | JSONB | sim | **so em `out` normal**: copia imutavel de `service_performed`, `delivered_to_*`, `delivered_by`, `return_transit_doc_*` |
| occurred_at | TIMESTAMPTZ | nao | `NOW()` do servidor; sem retroativo |
| created_by | FK users | nao | sem `updated_*` |

CHECKs:
- `chk_mov_reversal_fields`: `(is_reversal AND reverses_movement_id IS NOT NULL AND reverses_movement_id <> id AND reversal_reason IS NOT NULL AND length(btrim(reversal_reason)) >= 10) OR (NOT is_reversal AND reverses_movement_id IS NULL AND reversal_reason IS NULL)`
- `chk_mov_delivery_snapshot`: `(direction = 'out' AND NOT is_reversal) = (delivery_snapshot IS NOT NULL)`

Indices:
- `uq_firearm_movements_single_reversal (reverses_movement_id) WHERE reverses_movement_id IS NOT NULL`
- `idx_firearm_movements_firearm (firearm_id, id DESC)`: o ultimo movimento de cada arma e o de maior `id`
- `idx_firearm_movements_occurred (occurred_at, id)`: para o livro por periodo

Triggers (PostgreSQL, alem do `FirearmMovementObserver`):
- `trg_firearm_movements_immutable`: `BEFORE UPDATE OR DELETE` gera excecao. Vale tambem para SQL direto e mass update.
- `trg_firearm_movements_no_truncate`: `BEFORE TRUNCATE` (por comando) gera a mesma excecao; barra tambem o `TRUNCATE ... CASCADE` de `users`, `owners`, `firearms` e `service_orders`. Protege contra engano: o dono das tabelas (`estoque_user`) ainda pode `DISABLE TRIGGER`.
- `trg_firearm_movements_reversal_target`: `BEFORE INSERT` de um estorno gera excecao se o movimento apontado em `reverses_movement_id` tiver `is_reversal = true`, `firearm_id` ou `service_order_id` diferentes, ou a **mesma** `direction`.

### document_sequences
| coluna | tipo | regra |
|---|---|---|
| prefix | VARCHAR(10) | PK parte 1; CHECK `prefix IN ('OS')` |
| year | SMALLINT | PK parte 2 |
| last_number | BIGINT | default 0 |
| updated_at | TIMESTAMPTZ | |

`SequenceGenerator` (upsert atomico, chamado por ultimo na transacao):
```sql
INSERT INTO document_sequences (prefix, year, last_number, updated_at)
VALUES ('OS', ?, 1, NOW())
ON CONFLICT (prefix, year)
DO UPDATE SET last_number = document_sequences.last_number + 1, updated_at = NOW()
RETURNING last_number;
```

### firearm_reconciliations
| coluna | tipo | regra |
|---|---|---|
| ran_at | TIMESTAMPTZ | default `NOW()` |
| firearms_checked | INTEGER | |
| discrepancies_found | INTEGER | |
| status | VARCHAR(20) | CHECK `IN ('ok','mismatch_detected')` |
| details | JSONB | lista de divergencias, cada uma com: `kind` (`ledger_mismatch`, `pointer_to_closed_or_foreign_os` ou `orphan_open_os`), `firearm_id`, `service_order_id`, `expected_open_service_order_id` e `actual_open_service_order_id`. So enum e ids, sem dados pessoais |
| triggered_by | FK users NULL | nulo = scheduler |

### Tabelas de pacotes e padrao do Laravel
`password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, as tabelas do `spatie/laravel-permission` e `activity_log`, com `properties` e `attribute_changes` em JSONB.

## Ordem das migrations (substitui a 7.3 da v1)

| ordem | migration | observacao |
|---|---|---|
| 01-03 | padrao Laravel: users (+ `is_active`, `created_by`, `updated_by`, `deleted_at`, indice parcial), cache, jobs | |
| 04 | create_permission_tables | publicada pelo spatie |
| 05 | create_activity_log_table | o activitylog 5 publica 1 migration (conferido na Fase 1); `properties` e `attribute_changes` em JSONB e `timestampsTz` |
| 06 | create_owners_table | |
| 07 | create_firearms_table | `open_service_order_id` **sem FK** |
| 08 | create_document_sequences_table | |
| 09 | create_service_orders_table | |
| 10 | create_firearm_movements_table | + os 2 triggers |
| 11 | add_open_service_order_fk_to_firearms | fecha a FK circular |
| 12 | create_firearm_reconciliations_table | |
| 13 | block_truncate_on_firearm_movements | trigger `BEFORE TRUNCATE` no livro (QA, D20) |
| 14 | require_alnum_in_firearm_serial | CHECK da serie exige uma letra ou digito (QA, D20) |

## Actions, locks e excecoes
Regras completas em `decisoes-arquitetura.md` secao 3. Resumo:

| Action | o que faz |
|---|---|
| `RegisterFirearmEntryAction` | recebe um **dono ja cadastrado** (o formulario cria o dono antes, se for novo), acha ou cria a arma, abre a OS, grava o movimento `in` e preenche `open_service_order_id` |
| `RegisterFirearmExitAction` | confere o CPF de quem retira contra o `owner_snapshot`, grava o `out` com `delivery_snapshot`, fecha a OS e limpa `open_service_order_id` |
| `ReverseFirearmMovementAction` | so `admin`; estorna o **ultimo** movimento da arma |
| `ReconcileFirearmsAction` | compara `open_service_order_id` com o ultimo movimento; aceita `--dry-run` |

**Ordem unica de locks** em todas as Actions: 1) `firearms` -> 2) `service_orders` -> 3) `document_sequences` (por ultimo). O dono (`owners`) entra so com `FOR SHARE` (entrada e estorno de saida), que nao conflita entre Actions nem com o `FOR KEY SHARE` das FKs; so o arquivamento trava o dono de forma exclusiva, e ele nao trava mais nada (D20).

Excecoes: `FirearmAlreadyPresentException`, `FirearmNotPresentException`, `WithdrawerNotOwnerException`, `ReversalNotAllowedException`, `ImmutableRecordException`.
