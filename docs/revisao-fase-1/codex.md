## Escopo

Revisei `fase-0...HEAD`. Há uma alteração local não commitada em `AdminUserSeeder.php` que corrige o achado 1, mas ela não integra o diff da fase; portanto, a classificação abaixo é sobre `HEAD`.

## Achados do agy

1. **CONFIRMADO** — Em `HEAD`, `AdminUserSeeder` chama `getInput()`, método inexistente em `Illuminate\Console\Command`. O seed falha antes de solicitar o admin. A alteração local substitui isso por uma guarda de TTY adequada.

2. **PARCIAL** — `dontLogEmptyChanges()` realmente pode eliminar o evento de atualização quando só um campo excluído muda; isso viola a intenção de auditoria de mudança de senha, série ou registro. Porém, a justificativa do agy erra ao afirmar que `timestampsTz()` usa precisão zero: Laravel envia `timestamp with time zone`, sem precisão explícita. O efeito ainda ocorre porque o formato padrão de data do Eloquent é `Y-m-d H:i:s`, sem microssegundos.

3. **CONFIRMADO** — `User` restringe mass assignment a `name`, `email`, `password` e `is_active`. Dados injetados pelo fluxo padrão do Filament para `created_by` e `updated_by` seriam descartados. Isso conflita com a autoria exigida no modelo de dados.

4. **CONFIRMADO** — A migration de `activity_log` não possui `down()`. O migrador remove o registro da migration mesmo sem método `down`; a tabela permanece e uma nova execução falha ao tentar recriá-la.

5. **PARCIAL** — A assinatura arquitetural recebe a `ServiceOrder` separadamente, portanto `serviceOrderId` no DTO é redundante e abre margem para divergência. Mas a arquitetura não especifica expressamente os campos internos de `RegisterFirearmExitData`; trata-se de incoerência de design, não de violação literal.

6. **CONFIRMADO** — `ServiceOrder` e `FirearmMovement` não espelham no model os defaults do banco. Após `create()` sem esses atributos, a instância pode manter `null`; o activitylog consulta uma instância recém-carregada e pode registrar diferenças artificiais contra os atributos originais incompletos.

7. **CONFIRMADO** — `Firearm::$guarded = ['id']` permite preencher `open_service_order_id` em operações de mass assignment, contrariando a regra de que esse estado de custódia só pode ser alterado pelas Actions.

8. **CONFIRMADO** — `secret()` é chamado com o fallback padrão habilitado. O Symfony 7 faz fallback para leitura visível se não conseguir ocultar a resposta. Para senha administrativa, deve usar `fallback: false`.

9. **PARCIAL** — O helper de testes aceita qualquer `QueryException`, logo pode gerar falso positivo; e as lacunas de cobertura listadas existem. Porém, grande parte dos testes comportamentais enumerados pertence formalmente aos critérios da Fase 2, não é uma omissão exclusiva da Fase 1.

10. **PARCIAL** — A cobertura descrita como ausente é realmente ausente: `SeedersTest` só testa o bypass de testes e `SchemaTest` cobre apenas parte do esquema. Mas testar o fluxo interativo do seeder não é exigência direta da Fase 1: o próprio relatório determina que, em testes, apenas os papéis sejam semeados.

11. **CONFIRMADO** — `DatabaseSeeder` usa `WithoutModelEvents`; assim, a criação inicial do admin por `db:seed` não produz atividade, apesar de `User` usar `LogsActivity`.

12. **CONFIRMADO** — Os DTOs foram criados em `App\Data` e as exceções em `App\Exceptions\Domain`, enquanto a arquitetura determina `App\DTOs` e `App\Exceptions`. Não há decisão documentada alterando essa estrutura.

## O que o agy deixou passar

- **FKs com `CASCADE` na migration do Spatie Permission.** A fonte de verdade estabelece que toda FK deve usar `ON DELETE RESTRICT`, mas `model_has_permissions`, `model_has_roles` e `role_has_permissions` usam `cascadeOnDelete()`. O teste de FKs limita-se às tabelas de domínio e não detecta isso.

- **Timestamps sem fuso nas tabelas do Spatie Permission.** A migration de `permissions` e `roles` usa `timestamps()`, não `timestampsTz()`, contrariando a convenção geral de `TIMESTAMPTZ`.

- **Mass assignment indevido também em `Owner` e `Firearm`.** Ambos usam apenas `protected $guarded = ['id']`; portanto, além de `open_service_order_id`, atributos de autoria como `created_by` e `updated_by` podem ser enviados por payload adulterado. O achado 3 trata apenas de `User`, onde ocorre o problema oposto.

- **A correção local do achado 1 ainda não está no commit.** O worktree contém a substituição de `getInput()` por `option('no-interaction')` e `stream_isatty(STDIN)`, mas `git diff fase-0...HEAD` continua contendo o defeito. Sem commit, a fase permanece reprodutivelmente quebrada em outro clone ou no deploy.

FIM DA REVISÃO
