# Fase 3: resolução da revisão

Data: 09/12/2026, branch `fase-3`. Revisão do agy em `agy.md` (23 achados: 6 altos, 13 médios, 4 baixos).

**O Codex não conferiu a revisão:** a conta atingiu o limite de uso (volta em 19/12/2026). No lugar dele, como na Fase 2, três subagentes Claude conferiram cada achado no código e no `vendor/` antes de corrigir (cadastros, ordens de serviço, fundação e painel). Quando a cota voltar: `pwsh -File ambiente\scripts\revisar-fase.ps1 -Fase 3 -SoCodex`.

Resultado da conferência: **nenhum achado falso**; 4 parciais (só a parte confirmada foi corrigida).

| # | Gravidade | Veredito | Correção |
|---|---|---|---|
| 1 | alta | Confirmado | Middleware `App\Http\Middleware\Authenticate`: usuário desativado ou arquivado é deslogado, a sessão é invalidada e ele volta ao login (sem loop de 403); `auth.login` não é gravado para quem não passa em `canAccessPanel()` |
| 2 | alta | Confirmado | `maxlength` do HTML aceita a máscara colada (18, 14, 10); a validação continua com o tamanho da coluna |
| 3 | alta | Confirmado | Ações DPA-BASE travam a OS (`lockForUpdate`), revalidam a Policy e recusam com aviso se o estado mudou |
| 4 | alta | Confirmado | Estorno fixa o id do movimento ao abrir o modal e diz se é entrada ou saída |
| 5 | alta | Confirmado | Admin não muda o próprio papel nem se desativa (tela e servidor) |
| 6 | alta | Confirmado | Usuário criado e editado em transação; evento `user.role_changed` só com ids e papéis |
| 7 | média | Confirmado | Telefone do dono novo na entrada gravado só com dígitos |
| 8 | média | Confirmado | `splitSearchTerms(false)` na tabela de OS |
| 9 | média | Confirmado | Viewer não busca por telefone |
| 10 | média | Confirmado | `Mask::tail` não mostra valor de até 4 caracteres; snapshots mascarados por `field()`; tipo preservado |
| 11 | média | Parcial | `withTrashed()` nas relações históricas; nomes de arquivados aparecem em telas, filtro e auditoria; widget sem erro 500 |
| 12 | média | Confirmado | Alerta de conciliação: divergência tem prioridade sobre "48 h"; data no fuso do app |
| 13 | média | Parcial | `owner_id` adulterado vira erro de campo; CPF do responsável validado; 23505 vira erro de campo |
| 14 | média | Confirmado | `trim`, telefone e CEP só dígitos, UF maiúscula, marca em branco barrada, e-mail em minúsculas |
| 15 | média | Confirmado | "Apagar contato" em transação com lock e revalidação; arquivar/restaurar convertem 23505/23514 em aviso |
| 16 | média | Confirmado | `Documents::escapeLike()` em todas as buscas LIKE/ILIKE próprias |
| 17 | média | Confirmado | `globalSearch(false)` no painel |
| 18 | média | Confirmado | `SchemaTest` filtrado por `current_schema()` |
| 19 | média | Parcial | Testes que faltavam, nos três lotes |
| 20 | baixa | Confirmado | `isNullable: true` no `Get::enum` |
| 21 | baixa | Confirmado | `halt` com rollback; `auth.failed` sem causer; `Roles` exige usuário ativo e não arquivado |
| 22 | baixa | Confirmado | Movimentos em ordem de id com `creator` carregado; "Pendente" do DPA-BASE só quando há pendência |
| 23 | baixa | Parcial | 23505 em dono e usuário vira erro de campo; `updated_by` ao arquivar e restaurar; `AGENTS.md` cita D1 a D15 |

Ajustes do coordenador na integração: "Estornar" e "Estornar e Duplicar" só aparecem quando o último movimento da arma é desta OS (F3-060); o widget de conciliação não consulta o banco a cada 5 s; os testes de LGPD por HTML não usam trechos curtos que podem aparecer por acaso nos tokens da página.

Suíte depois das correções: **605 testes passando** (`php artisan test`).
