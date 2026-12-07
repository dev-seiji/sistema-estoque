1. **[database/seeders/AdminUserSeeder.php:25](database/seeders/AdminUserSeeder.php#L25)**
   - **Gravidade:** alta
   - **Problema:** Chama `$this->command->getInput()->isInteractive()`, mas `Illuminate\Console\Command` (nem `Symfony\Component\Console\Command\Command`) possui o método `getInput()`. Em [InteractsWithIO.php](vendor/laravel/framework/src/Illuminate/Console/Concerns/InteractsWithIO.php#L31-L72), `$input` é `protected` e só existem `setInput()`, `getOutput()` e `input()` (que devolve `CommandInput`, não `InputInterface`). Como `Command` usa `Macroable`, rodar `php artisan db:seed` ou `php artisan migrate:fresh --seed` fora de testes unitários com o banco sem admin lança `BadMethodCallException: Method Illuminate\Database\Console\Seeds\SeedCommand::getInput does not exist`, quebrando o seed tanto no desenvolvimento quanto na implantação no cliente. Além disso, sem testar TTY (`stream_isatty(STDIN)`), redirecionar `STDIN` sem `-n`/`--no-interaction` faria `ask()` retornar `null` e travaria em loop infinito nas linhas 32–34.
   - **Correção:** Trocar a guarda da linha 25 pelo mesmo critério de interatividade usado pelo próprio Laravel em [ConfiguresPrompts.php:34](vendor/laravel/framework/src/Illuminate/Console/Concerns/ConfiguresPrompts.php#L34):
     ```php
     if (! $this->command || $this->command->option('no-interaction') || ! defined('STDIN') || ! stream_isatty(STDIN)) {
     ```

2. **[app/Models/User.php:54](app/Models/User.php#L54)** e **[app/Models/Firearm.php:63](app/Models/Firearm.php#L63)**
   - **Gravidade:** média
   - **Problema:** Ambos chamam `->dontLogEmptyChanges()` em `getActivitylogOptions()`, divergindo de [relatorio.md](docs/revisao-guia/relatorio.md#L32) (F1-046) e dos próprios [Owner.php:54](app/Models/Owner.php#L54) e [ServiceOrder.php:77](app/Models/ServiceOrder.php#L77). Como `$table->timestampsTz()` no Laravel 13 usa precisão 0 ([Builder.php:49](vendor/laravel/framework/src/Illuminate/Database/Schema/Builder.php#L49)), uma atualização exclusiva de `password` em `User` ou de `serial_number`/`registry_number` em `Firearm` dentro do mesmo segundo do último `updated_at` produz `changes` vazio em [LogsActivity.php:281-292](vendor/spatie/laravel-activitylog/src/Models/Concerns/LogsActivity.php#L281-L292) e `shouldSkipEmptyLog()` suprime completamente o registro de auditoria; se o relógio virar o segundo, o evento passa a ser gravado. Isso torna a auditoria de troca de senha e de edição de série/registro não determinística (e faz o teste de troca de senha previsto em [lgpd.md:72](docs/lgpd.md#L72) não gerar linha no `activity_log`).
   - **Correção:** Remover `->dontLogEmptyChanges()` de `Firearm::getActivitylogOptions()` e de `User::getActivitylogOptions()`. Em `User`, para continuar ignorando a rotação interna de `remember_token` (que o Laravel salva com `$timestamps = false` em [EloquentUserProvider.php:92-103](vendor/laravel/framework/src/Illuminate/Auth/EloquentUserProvider.php#L92-L103)), adicionar `->dontLogIfAttributesChangedOnly(['remember_token'])` ([LogOptions.php:116](vendor/spatie/laravel-activitylog/src/Support/LogOptions.php#L116)).

3. **[app/Models/User.php:20](app/Models/User.php#L20)**
   - **Gravidade:** média
   - **Problema:** `#[Fillable(['name', 'email', 'password', 'is_active'])]` deixa `created_by` e `updated_by` fora dos atributos preenchíveis, embora existam na tabela `users` ([0001_01_01_000000_create_users_table.php:24-25](database/migrations/0001_01_01_000000_create_users_table.php#L24-L25)) e devam ficar `NULL` só no seeder ([modelo-de-dados.md:20-26](docs/modelo-de-dados.md#L20-L26)). No Filament 5, `CreateRecord::handleRecordCreation()` ([CreateRecord.php:239](vendor/filament/filament/src/Resources/Pages/CreateRecord.php#L239)) e `EditRecord::handleRecordUpdate()` ([EditRecord.php:349](vendor/filament/filament/src/Resources/Pages/EditRecord.php#L349)) passam por `fillableFromArray()`, descartando silenciosamente `created_by`/`updated_by` injetados por `mutateFormDataBeforeCreate`/`mutateFormDataBeforeSave` e quebrando o registro de autoria de usuários.
   - **Correção:** Incluir `'created_by'` e `'updated_by'` em `#[Fillable([...])]` (mantendo-os fora dos formulários do painel e preenchidos apenas pelo código do servidor).

4. **[database/migrations/2026_12_07_000005_create_activity_log_table.php:7-23](database/migrations/2026_12_07_000005_create_activity_log_table.php#L7-L23)**
   - **Gravidade:** média
   - **Problema:** A migration publicada pelo `spatie/laravel-activitylog` 5.1.6 não define o método `down()`. No Laravel 13 ([Migrator.php:419-424](vendor/laravel/framework/src/Illuminate/Database/Migrations/Migrator.php#L419-L424) e [442](vendor/laravel/framework/src/Illuminate/Database/Migrations/Migrator.php#L442)), `migrate:rollback` e `migrate:refresh` ignoram a ausência de `down()`, removem o registro da tabela `migrations`, mas deixam a tabela `activity_log` no PostgreSQL. Na execução seguinte de `migrate` (ou durante o próprio `migrate:refresh`), `Schema::create('activity_log', ...)` falha com `SQLSTATE[42P07]` (relação já existente).
   - **Correção:** Adicionar o método `down()` removendo a tabela:
     ```php
     public function down(): void
     {
         Schema::dropIfExists('activity_log');
     }
     ```

5. **[app/Data/RegisterFirearmExitData.php:10](app/Data/RegisterFirearmExitData.php#L10)**
   - **Gravidade:** média
   - **Problema:** O DTO exige `public int $serviceOrderId` como primeiro parâmetro, mas a assinatura definida na seção 7.4 de [decisoes-arquitetura.md:471](decisoes-arquitetura.md#L471) é `RegisterFirearmExitAction::execute(ServiceOrder $order, RegisterFirearmExitData $data, User $actor): ServiceOrder`, que já recebe a `ServiceOrder` diretamente. Duplicar a identificação da OS no DTO diverge da arquitetura e abre margem para inconsistência entre `$order->id` e `$data->serviceOrderId`.
   - **Correção:** Remover `public int $serviceOrderId` do construtor de `RegisterFirearmExitData` para alinhar com a seção 7.4 de `decisoes-arquitetura.md`.

6. **[app/Models/ServiceOrder.php:21](app/Models/ServiceOrder.php#L21)**
   - **Gravidade:** média
   - **Problema:** A tabela `service_orders` define defaults não nulos em `status` (`'open'`) e `dpa_base_fix_pending` (`false`) ([2026_12_07_000009_create_service_orders_table.php:31,47](database/migrations/2026_12_07_000009_create_service_orders_table.php#L31-L47)), mas o Model não define `$attributes` — ao contrário do cuidado já tomado em [User.php:28](app/Models/User.php#L28) e [Owner.php:24](app/Models/Owner.php#L24). Se uma `ServiceOrder` for criada omitindo esses campos e atualizada na mesma instância sem `refresh()`, `$order->status` e `$order->dpa_base_fix_pending` ficam `null` em memória e o `LogsActivity` ([LogsActivity.php:36,247-257](vendor/spatie/laravel-activitylog/src/Models/Concerns/LogsActivity.php#L247-L257)) grava diffs falsos `null -> 'open'` e `null -> false` em `activity_log.attribute_changes`. (O mesmo vale para `is_reversal` em [FirearmMovement.php:18](app/Models/FirearmMovement.php#L18), cujo valor em memória fica `null` após `create()` se não passado.)
   - **Correção:** Definir `protected $attributes = ['status' => 'open', 'dpa_base_fix_pending' => false];` em `ServiceOrder` (e `protected $attributes = ['is_reversal' => false];` em `FirearmMovement`).

7. **[app/Models/Firearm.php:18](app/Models/Firearm.php#L18)**
   - **Gravidade:** média
   - **Problema:** `protected $guarded = ['id'];` permite mass assignment em `open_service_order_id`, contrariando [modelo-de-dados.md:58](docs/modelo-de-dados.md#L58), que restringe esse campo a "alterado só pelas Actions". Um `update($data)` fora de uma Action pode corromper o estado materializado de custódia da arma.
   - **Correção:** Alterar para `protected $guarded = ['id', 'open_service_order_id'];`, fazendo as Actions atualizarem `open_service_order_id` por atribuição direta (`$firearm->open_service_order_id = ...; $firearm->save();`).

8. **[database/seeders/AdminUserSeeder.php:49-53](database/seeders/AdminUserSeeder.php#L49-L53)**
   - **Gravidade:** média
   - **Problema:** `$this->command->secret(...)` usa o valor padrão `$fallback = true` ([InteractsWithIO.php:209](vendor/laravel/framework/src/Illuminate/Console/Concerns/InteractsWithIO.php#L209)). No Windows ([QuestionHelper.php:129-147](vendor/symfony/console/Helper/QuestionHelper.php#L129-L147)), se `hiddeninput.exe` falhar (terminal sem console nativo ou bloqueio do Defender), o Symfony captura a exceção e faz fallback silencioso lendo a senha do administrador **em texto claro** na tela.
   - **Correção:** Passar `fallback: false` nas duas chamadas (`$this->command->secret('Senha do admin (mínimo 12 caracteres)', false)` e `$this->command->secret('Repita a senha', false)`), abortando em vez de exibir a senha.

9. **[tests/Feature/Fase1/RegrasDoBancoTest.php:12-15](tests/Feature/Fase1/RegrasDoBancoTest.php#L12-L15)** (e linhas 68–123)
   - **Gravidade:** média
   - **Problema:** O helper `falhaNoBancoFase1()` aceita qualquer `QueryException`, sem verificar o `SQLSTATE` (`23514` CHECK, `23505` UNIQUE, `P0001` trigger) nem o nome da constraint/trigger — um erro de coluna inexistente ou `NOT NULL` faria o teste passar por falso positivo. Além disso, a suíte da Fase 1 deixa sem nenhum teste comportamental diversas regras implementadas nesta fase:
     - `FirearmMovementObserver::deleting()` pelo Eloquent (só `updating` é testado);
     - os outros 3 ramos do trigger `trg_firearm_movements_reversal_target` (estornar um estorno, `firearm_id`/`service_order_id` diferente, alvo inexistente);
     - `uq_firearm_movements_single_reversal`, `chk_mov_reversal_fields` (motivo curto/só espaços), `chk_mov_delivery_snapshot` (`in` ou estorno com snapshot), `chk_so_delivered`, `chk_so_not_delivered` (inclusive `return_transit_doc_*` e `dpa_base_exit_*`), `chk_so_dates`, `chk_so_withdrawer_cpf`, `chk_firearms_brand`, `chk_firearms_serial_number`, `chk_firearms_trashed_absent`, recadastro após soft delete nos índices parciais (`users`, `owners`, `firearms`) e bloqueio efetivo de `ON DELETE RESTRICT`;
     - **todo** o comportamento de LGPD/`LogsActivity` nos 4 Models (`logExcept`, inclusive as 7 colunas de endereço individualizadas de F1-046, `password` e `remember_token`; `beforeActivityLogged` populando `free_text_changed` sem o texto) e `User::canAccessPanel()` (ativo, inativo e soft-deleted).
   - **Correção:** Fazer `falhaNoBancoFase1()` receber e conferir o `SQLSTATE` esperado e o nome da constraint/mensagem do trigger; adicionar testes para as regras de banco e triggers faltantes, para `FirearmMovement::delete()` via Eloquent, para `User::canAccessPanel()` e para `LogsActivity`/`beforeActivityLogged` (garantindo ausência dos campos da lista única e dos textos livres em `activity_log.attribute_changes` e `activity_log.properties`).

10. **[tests/Feature/Fase1/SeedersTest.php:20-25](tests/Feature/Fase1/SeedersTest.php#L20-L25)** e **[tests/Feature/Fase1/SchemaTest.php:17-71](tests/Feature/Fase1/SchemaTest.php#L17-L71)**
    - **Gravidade:** baixa
    - **Problema:** `SeedersTest` só exercita o retorno antecipado (`runningUnitTests()`) de `AdminUserSeeder` — 0% das linhas 19–70 são testadas, razão pela qual o bug fatal da linha 25 passou despercebido. Já `SchemaTest` confere apenas 7 dos 20 CHECKs nomeados, não verifica os 3 índices não parciais (`idx_service_orders_owner`, `idx_firearm_movements_firearm`, `idx_firearm_movements_occurred`), não verifica a ausência de `users_email_unique`, não valida `TIMESTAMPTZ` (`timestamp with time zone`) em `users`, `activity_log` e demais tabelas de domínio (ajuste explícito de F1-008/F1-014/F1-020 em [relatorio.md](docs/revisao-guia/relatorio.md#L29-L31)), nem valida `JSONB` em `owner_snapshot`, `firearm_snapshot`, `delivery_snapshot` e `details`.
    - **Correção:** Em `SchemaTest`, validar todos os CHECKs nomeados, todos os índices de domínio, o tipo `timestamp with time zone` das colunas temporais e `jsonb` nos snapshots e `details`. Em `AdminUserSeeder`, extrair a lógica interativa/de validação para um método testável (ou testar com `PendingCommand`/input simulado sem depender apenas do bypass de `runningUnitTests()`), cobrindo criação de admin, idempotência quando já existe admin e falha em console não interativo.

11. **[database/seeders/DatabaseSeeder.php:10](database/seeders/DatabaseSeeder.php#L10)**
    - **Gravidade:** baixa
    - **Problema:** Mantém `use WithoutModelEvents;` do esqueleto padrão do Laravel. Em [Seeder.php:187-189](vendor/laravel/framework/src/Illuminate/Database/Seeder.php#L187-L189), esse trait executa todo o `DatabaseSeeder` dentro de `Model::withoutEvents(...)`, suprimindo o `LogsActivity` na criação do primeiro admin quando executado via `php artisan db:seed` (diferente de rodar `--class=AdminUserSeeder` diretamente).
    - **Correção:** Remover `use WithoutModelEvents;` e o respectivo `use` de `DatabaseSeeder.php`.

12. **[app/Data/RegisterFirearmEntryData.php:3](app/Data/RegisterFirearmEntryData.php#L3)** (e demais arquivos em `app/Data/` e `app/Exceptions/Domain/`)
    - **Gravidade:** baixa
    - **Problema:** [decisoes-arquitetura.md](decisoes-arquitetura.md#L42-L43) (seções 1.1 e [7.1](decisoes-arquitetura.md#L422-L426)) especifica `app/DTOs/` (`App\DTOs\...`) e `app/Exceptions/` (`App\Exceptions\...`), mas a Fase 1 criou `app/Data/` (`App\Data\...`) e `app/Exceptions/Domain/` (`App\Exceptions\Domain\...`), sem alteração documentada em `DECISOES.md` ou `relatorio.md`.
    - **Correção:** Mover os 3 DTOs para `app/DTOs/` (`namespace App\DTOs;`) e as exceções para `app/Exceptions/` (`namespace App\Exceptions;`) para ficar fiel à fonte da verdade (ou atualizar formalmente `decisoes-arquitetura.md` se a intenção for adotar a nova estrutura).

FIM DA REVISÃO
