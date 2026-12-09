# Fase 4: revisão independente (subagente Claude, só leitura)

Feita em 09/12/2026 enquanto o agy estava bloqueado pela cota e o Codex sem cota até 19/12/2026. Conferidos sem achado: Gates e middleware, `term.printed`/`book.printed` sem dado protegido, termo de entrega pelo `delivery_snapshot` (404 sem saída), marca d'água nos dois casos, campos de 5.1 e F4-019, históricos com arquivados, sem N+1 no livro, uso do dompdf e do openspout.

| # | Arquivo | Gravidade | Problema | Correção sugerida |
|---|---|---|---|---|
| 1 | `ReportExportController` / exports | média | Injeção de fórmula: o openspout transforma string que começa com `=` em `FormulaCell` no XLSX; no CSV o Excel interpreta `=`, `+`, `-`, `@` (nome do dono, quem retirou, serviços) | Prefixar `'` nessas strings ao escrever a linha; teste com `=1+1` e `-x` |
| 2 | `ReportExportController` (livro PDF) | média (suspeita) | PDF não é streaming e o período não tem limite; com `memory_limit = 128M` e `max_execution_time = 30` do cliente, um livro de um ano tende a dar erro fatal | Limitar o período do PDF na validação |
| 3 | `routes/web.php` | baixa/média (suspeita) | `{order}` sem `whereNumber`: `/os/abc/termo-recebimento` dá 22P02 (500) | `->whereNumber('order')` |
| 4 | `Filament/Pages/Reports.php` | baixa | Série vai na query string e fica no `access.log` e no histórico do navegador | Registrar o risco aceito em `DECISOES.md` |
| 5 | `RelatoriosTest.php` | baixa | Teste da máscara não confere o registro SINARM/SIGMA nem dono CNPJ | Acrescentar as asserções |
| 6 | `ReportExportController` (CSV) | baixa | CSV com vírgula abre numa coluna só no Excel pt-BR | Separador `;` |
| 7 | `FirearmHistoryExport` | baixa (regra) | Histórico por série só acha a série atual da ficha, não a do `firearm_snapshot` | Buscar também no snapshot |
