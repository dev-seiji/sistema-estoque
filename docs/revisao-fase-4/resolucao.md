# Fase 4: resolução da revisão

Data: 09/12/2026, branch `fase-4`.

**Revisores externos indisponíveis:**
- **Codex:** sem cota até 19/12/2026.
- **agy:** a primeira rodada parou em "Individual quota reached" (429). A rodada automática de novas tentativas foi encerrada pelo Claude Code por falta de memória no PC. Depois rodou certo (seção "Revisão do agy", no fim).

Por isso a revisão foi feita por um subagente Claude só de leitura (`revisor-claude.md`). Cada achado foi conferido por um segundo subagente antes da correção, como na Fase 3.

**Pendente:** só o Codex (a partir de 19/12/2026).

| # | Gravidade | Veredito | Correção |
|---|---|---|---|
| 1 | média | Confirmado (`Cell::fromValue` gera `FormulaCell` para `=`) | Texto que começa com `=`, `+`, `-`, `@`, tab ou CR ganha `'` na frente, num único ponto, para CSV e XLSX. Teste com `=1+1` e `- troca de mola`. |
| 2 | média | Confirmado (período sem limite) | Livro em PDF aceita no máximo 31 dias, com aviso de validação. CSV e XLSX não têm limite. A página Relatórios explica o limite. |
| 3 | baixa/média | Confirmado (`/os/abc/...` dava 22P02, erro 500) | `whereNumber('order')` nas 4 rotas de termo: agora dá 404. |
| 4 | baixa | Confirmado | Risco aceito na decisão D16 (série na query string do relatório 4). |
| 5 | baixa | Confirmado | Teste da máscara do viewer com registro SINARM/SIGMA e dono CNPJ. |
| 6 | baixa | Confirmado | CSV com separador `;` e BOM (Excel pt-BR). |
| 7 | baixa | Confirmado | Histórico por série acha também a série gravada no `firearm_snapshot`. |
| extra | — | Coordenador | CPF/CNPJ formatados (`Documents::formatDocument`) nos termos, no livro e nos relatórios completos. |

Outros ajustes do coordenador:
- `memory_limit = 512M` no `phpunit.xml`, porque os testes de PDF passam de 128M na suíte inteira.
- PDFs de exemplo gerados e conferidos a olho: termo estornado com marca d'água e motivo; livro em paisagem com rubrica e "Página X de Y".

Suíte depois das correções: **660 testes passando**.

**Para a Fase 5:** o `memory_limit` de 128M e o `max_execution_time` de 30 s do `php.ini` do cliente bastam para o livro de até 31 dias. Conferir na implantação com o volume real.

## Revisão do agy (09/12/2026, segunda rodada)

O agy rodou uma vez, em primeiro plano e sem outros processos, na primeira tentativa, sem bloqueio de cota (`agy.md`). Foram 8 achados novos, sem repetir os 7 de cima; os itens 3 e 4 completam correções anteriores. Um subagente conferiu cada um antes de corrigir: 6 confirmados, 2 parciais, nenhum falso.

| # | Gravidade | Veredito | Correção |
|---|---|---|---|
| 1 | média | Confirmado | Rotas de termos e relatórios com `auth.session`: depois da troca de senha, a sessão antiga vai para o login (D17) |
| 2 | média | Confirmado (desativado em OS inexistente recebia 404) | `EnsureUserIsActive` antes do `SubstituteBindings`: agora recebe 403 |
| 3 | média | Confirmado | `{order}` com padrão `[1-9][0-9]{0,17}`: `0` e ids acima do BIGINT dão 404, não 500 |
| 4 | média | Confirmado | Página Relatórios desabilita o livro com `até < de` e o PDF acima de 31 dias, com aviso; data adulterada vira aviso, não 500 |
| 5 | média | Parcial (`timestamptz(0)`, sem microssegundos; o risco era o fuso) | Livro por `>=` início do dia e `<` dia seguinte, com offset explícito; teste com a sessão do banco em UTC |
| 6 | baixa | Confirmado | `viewer` não vê a seção do livro nem os campos de período |
| 7 | baixa | Confirmado | Gate `export-report` do `viewer` por lista explícita (D17) |
| 8 | baixa | Parcial | Testes novos: arquivado e sem papel nos relatórios, PDF do livro com "Página 1 de 1" e rubrica, CPF mascarado nos históricos, OS estornada fora das armas presentes, termo com porte, guia não retida e validades nulas |

Os testes que faltavam (PDF dos históricos 3 e 4, entrega sem guia de retorno, botão do termo de entrega depois do estorno da saída, que continua visível e sai com a marca de estorno, e logo no cabeçalho) entraram depois, sem mudar código de produção.

Suíte depois das correções e dos testes pendentes: **675 testes passando**. O Codex continua pendente até 19/12/2026: `pwsh -File ambiente\scripts\revisar-fase.ps1 -Fase 4 -SoCodex`.
