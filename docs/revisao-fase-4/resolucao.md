# Fase 4: resolução da revisão

Data: 09/12/2026, branch `fase-4`.

**Revisores externos indisponíveis:**
- **Codex:** sem cota até 19/12/2026.
- **agy:** a primeira rodada parou em "Individual quota reached" (429). A rodada automática de novas tentativas foi encerrada pelo Claude Code por falta de memória no PC.

Por isso a revisão foi feita por um subagente Claude só de leitura (`revisor-claude.md`). Cada achado foi conferido por um segundo subagente antes da correção, como na Fase 3.

**Pendente:** rodar `pwsh -File ambiente\scripts\revisar-fase.ps1 -Fase 4` quando o agy e o Codex tiverem cota, e aplicar o que eles confirmarem.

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
