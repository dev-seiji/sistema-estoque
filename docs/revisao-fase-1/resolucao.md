# Revisão da Fase 1: como cada achado foi resolvido

Revisão do agy (`agy.md`, 12 achados) conferida pelo Codex (`codex.md`: 8 confirmados, 4 parciais, nenhum falso, mais 4 achados que o agy deixou passar). Data: 07/12/2026.

| # | Achado | Veredito do Codex | Resolução |
|---|---|---|---|
| 1 | `AdminUserSeeder` chamava `getInput()`, que não existe: o seed quebrava | Confirmado | Guarda trocada pelo critério do Laravel (`--no-interaction` ou sem TTY), com mensagem em português |
| 2 | `dontLogEmptyChanges` em `User` e `Firearm` podia sumir com o log da troca de senha e da edição de série | Parcial (efeito real, justificativa errada) | Removido; `User` usa `dontLogIfAttributesChangedOnly(['remember_token'])`. Teste novo |
| 3 | `User` descartava `created_by`/`updated_by` no mass assignment | Confirmado | Incluídos no `#[Fillable]` |
| 4 | Migration do `activity_log` sem `down()` | Confirmado | `down()` acrescentado |
| 5 | `RegisterFirearmExitData` repetia o id da OS que a Action já recebe | Parcial | Campo `serviceOrderId` removido (arquitetura 7.4) |
| 6 | `ServiceOrder` e `FirearmMovement` sem os defaults do banco no Model | Confirmado | `$attributes` com `status`, `dpa_base_fix_pending` e `is_reversal` |
| 7 | `open_service_order_id` aceitava mass assignment | Confirmado | Entrou no `$guarded` de `Firearm`; as Actions atribuem direto |
| 8 | `secret()` podia mostrar a senha do admin na tela se não conseguisse ocultar | Confirmado | `fallback: false` nas duas perguntas |
| 9 | Testes aceitavam qualquer erro de banco e cobriam pouco | Parcial (parte é da Fase 2) | O helper confere SQLSTATE e o nome da regra; testes novos de delete pelo Eloquent, estorno único, `canAccessPanel` e LGPD no `activity_log` |
| 10 | `SchemaTest` incompleto | Parcial | Agora confere todos os CHECKs, os índices não parciais, a ausência de `users_email_unique`, JSONB nos snapshots e TIMESTAMPTZ em todas as colunas |
| 11 | `WithoutModelEvents` no `DatabaseSeeder` apagava a auditoria da criação do admin | Confirmado | Removido |
| 12 | DTOs em `App\Data` e exceções em `App\Exceptions\Domain`, contra a arquitetura | Confirmado | Movidos para `App\DTOs` e `App\Exceptions` |
| C1 | FKs do spatie/permission com `CASCADE` | Achado do Codex | Trocadas por `restrictOnDelete`; o teste de FKs passou a olhar todas as tabelas |
| C2 | `roles` e `permissions` com `timestamps()` sem fuso | Achado do Codex | `timestampsTz()`. O teste novo de TIMESTAMPTZ achou ainda `password_reset_tokens.created_at` e `failed_jobs.failed_at`, também corrigidos |
| C3 | `Owner` e `Firearm` aceitam `created_by`/`updated_by` por mass assignment | Achado do Codex | Mantido: o Filament só preenche os campos declarados no formulário, e as Actions da Fase 2 gravam a autoria. Reavaliar na Fase 3 |
| C4 | Correção do item 1 fora do commit | Achado do Codex | Entra no commit desta resolução |

Também corrigido na integração, antes da revisão: `CREATE OR REPLACE FUNCTION` na migration 10 (o `migrate:fresh` não apaga as funções) e o default de `is_active` em `User` e `Owner`.

Resultado: 28 testes, 129 asserções, passando duas vezes seguidas; `migrate:fresh` limpo.
