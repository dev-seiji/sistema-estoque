# Fase 2: contrato entre os agentes

Fonte da verdade: `decisoes-arquitetura.md` (seções 3 e 7.4), `docs/modelo-de-dados.md`, `docs/lgpd.md`, `DECISOES.md` e os ajustes da Fase 2 em `docs/revisao-guia/relatorio.md` (F2-006, 007, 014, 018, 027, 032, 040). Este arquivo fixa os nomes para que código e testes batam.

## Já existe (Fase 1, não mudar a API)
- Models `App\Models\{User, Owner, Firearm, ServiceOrder, FirearmMovement, DocumentSequence, FirearmReconciliation}`; `Firearm::$guarded` inclui `open_service_order_id` (atribuir direto: `$firearm->open_service_order_id = ...; $firearm->save()`).
- Enums `App\Enums\{FirearmType, RegistrySystem, TransitDocType, OwnerDocumentType, ServiceOrderStatus, MovementDirection, UserRole}`.
- Exceções `App\Exceptions\{DomainException (abstrata), FirearmAlreadyPresentException, FirearmNotPresentException, WithdrawerNotOwnerException, ReversalNotAllowedException, ImmutableRecordException}`.
- DTOs `App\DTOs\RegisterFirearmEntryData` (ownerId, type, brand, model, caliber, serialNumber, registrySystem, registryNumber, crafNumber, crafValidUntil, transitDocType, transitDocNumber, transitDocIssuer, transitDocValidUntil, transitDocArchived, serviceRequested), `RegisterFirearmExitData` (servicePerformed, deliveredToName, deliveredToDocument, deliveredToIdDoc, returnTransitDocNumber, returnTransitDocValidUntil), `FirearmReconciliationResult(firearmsChecked, discrepancies)`.
- Triggers e CHECKs do livro; `RolesAndPermissionsSeeder` (papéis admin, operator, viewer).

## Novo nesta fase

### Agente A (domínio)
- `App\Support\Documents` (final, métodos estáticos): `digits(?string): string`, `isValidCpf(string): bool`, `isValidCnpj(string): bool`, `normalizeBrand(string): string` (trim + maiúsculas, `mb_strtoupper`), `normalizeSerial(string): string` (maiúsculas, remove TODO espaço), `isValidSerial(string): bool` (regex `^[A-Z0-9./-]+$`, não vazio).
- `App\Rules\CpfCnpj` (ValidationRule): aceita CPF (11) ou CNPJ (14) com DV válido, com ou sem máscara.
- `App\Exceptions\ArchiveNotAllowedException` (estende `DomainException`): soft delete barrado.
- `App\Actions\Custody\ApplyFirearmMovement::handle(Firearm $firearm, ServiceOrder $order, MovementDirection $direction, User $actor, ?FirearmMovement $reverses = null, ?string $reason = null, ?array $deliverySnapshot = null): FirearmMovement` — lança `\LogicException` se `DB::transactionLevel() === 0`.
- `App\Actions\Custody\SequenceGenerator::next(string $prefix = 'OS', ?int $year = null): string` — upsert do doc, devolve `OS-2026-000042`.
- `RegisterFirearmEntryAction::execute(RegisterFirearmEntryData $data, User $actor): ServiceOrder`
- `RegisterFirearmExitAction::execute(ServiceOrder $order, RegisterFirearmExitData $data, User $actor): ServiceOrder`
- `ReverseFirearmMovementAction::execute(FirearmMovement $movement, string $reason, User $actor): FirearmMovement` (devolve o movimento de estorno)
- Bloqueio de soft delete: evento `deleting` em `Firearm` (presente: `open_service_order_id` não nulo) e em `Owner` (tem OS `open`) lança `ArchiveNotAllowedException`. Só no soft delete; `forceDelete` já é barrado pelas FKs RESTRICT.
- Acrescentar `use HasFactory` em `Owner` e `Firearm` (os testes usam factories).

Regras de erro (os testes esperam exatamente isto):
| Situação | Exceção |
|---|---|
| Arma já presente (inclusive 23505 de `uq_firearms_brand_serial_active` ou `uq_service_orders_one_open_per_firearm`) | `FirearmAlreadyPresentException` |
| Saída de OS que não é a aberta da arma | `FirearmNotPresentException` |
| CPF de quem retira diferente do `owner_snapshot` (`document` se CPF, `responsible_cpf` se CNPJ) | `WithdrawerNotOwnerException` |
| Série vazia/ inválida, CPF/CNPJ com DV errado, campos obrigatórios vazios, dono inativo ou arquivado | `Illuminate\Validation\ValidationException` (via `ValidationException::withMessages`) |
| Estorno: ator não é `admin`, movimento não é o último da arma, motivo com menos de 10 caracteres (após trim), movimento já estornado, estorno de estorno, entrada cuja OS não é mais a aberta, saída com arma ou dono arquivado | `ReversalNotAllowedException` |
| Soft delete de arma presente ou de dono com OS aberta | `ArchiveNotAllowedException` |

Detalhes obrigatórios:
- `DB::transaction(fn, attempts: 3)`; o `QueryException` com `getCode() === '23505'` é capturado FORA da transação e convertido.
- Locks: arma (`lockForUpdate`) → OS (`lockForUpdate`) → `SequenceGenerator` por último.
- Autoria: `created_by`/`updated_by` = ator em donos/armas criados ou alterados; `created_by` na OS e no movimento; `delivered_by` na saída.
- `received_at`, `delivered_at` e `occurred_at` = `now()` do servidor (nunca vindos do DTO).
- Snapshots: `owner_snapshot` só `document_type, document, name, responsible_name, responsible_cpf`; `firearm_snapshot` só `type, brand, model, caliber, serial_number, registry_system, registry_number`; `delivery_snapshot` = `service_performed, delivered_to_name, delivered_to_document, delivered_to_id_doc, delivered_by, return_transit_doc_number, return_transit_doc_valid_until`.
- Estorno de saída limpa `delivered_*`, `service_performed`, `return_transit_doc_*` e `dpa_base_exit_*`; antes, se `dpa_base_exit_at` estava preenchido, grava data e protocolo em `dpa_base_fix_notes` e liga `dpa_base_fix_pending`. Estorno de entrada liga `dpa_base_fix_pending` só se `dpa_base_entry_at` estava preenchido.
- Auditoria de negócio: `activity()->causedBy($actor)->performedOn($order)->event('custody.entry'|'custody.exit'|'custody.reversal')->withProperties(['service_order_id' => .., 'code' => .., 'movement_id' => ..])->log(...)` — só ids e o código.

### Agente B (conciliação)
- `App\Actions\Custody\ReconcileFirearmsAction::execute(?User $triggeredBy = null, bool $dryRun = false, ?string $connection = null): FirearmReconciliationResult` (regras da seção 3.5; `kind` ∈ `ledger_mismatch`, `pointer_to_closed_or_foreign_os`, `orphan_open_os`). Grava em `firearm_reconciliations` só sem dry-run.
- `App\Console\Commands\ReconcileFirearmsCommand`: `firearms:reconcile {--dry-run} {--database=}`; código de saída ≠ 0 se houver divergência (com ou sem dry-run); `--database` usa outra conexão sem depender de `config:cache` (montar a conexão em tempo de execução a partir de `pgsql` trocando só o `database`).
- Agendamento em `routes/console.php`: todo dia às 12:00.
- Testes: `tests/Feature/Custody/ReconcileTest.php`.

### Agente C (testes do domínio)
- Factories: `database/factories/OwnerFactory.php` (CPF válido gerado com DV correto; estado `cnpj()` com responsável), `FirearmFactory.php` (série válida única).
- Testes: `tests/Feature/Custody/EntryExitTest.php`, `ReversalTest.php`, `SecurityAndLgpdTest.php`, cobrindo F2-026 a F2-040 (exceto conciliação). Com `RefreshDatabase` e `$this->seed(RolesAndPermissionsSeeder::class)`. Concorrência (F2-027): provocar o 23505 direto (por exemplo inserir a OS aberta concorrente por SQL antes de chamar a Action, simulando a corrida) e conferir `FirearmAlreadyPresentException`, sem duas conexões travando.

## Regras para todos
- Não instalar nada; não gravar fora de `<pasta-do-projeto>`; não fazer commit; não editar arquivos de outro agente.
- Sintaxe: `..\ambiente\php84\php.exe -l <arquivo>`.
- NÃO rodar testes nem migrations (o banco `estoque_test` é compartilhado); a integração roda tudo no fim.
- **D13 (revisão):** a entrada acha a arma com `withTrashed()`; ficha arquivada → `ValidationException` (restaurar antes).
