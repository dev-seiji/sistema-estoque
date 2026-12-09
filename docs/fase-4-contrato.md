# Fase 4: plano e contrato entre os subagentes (termos, livro e relatórios)

Data: 09/12/2026, branch `fase-4` (a partir de `fase-3`). **Estado: concluída em 09/12/2026, 660 testes; revisão em `docs/revisao-fase-4/resolucao.md`.** Fonte da verdade: `decisoes-arquitetura.md` 4.1, 4.2, 5.1 e 5.4; `docs/lgpd.md`; `DECISOES.md` (D8, D15); blocos F4-001 a F4-025 de `docs/revisao-guia/blocos.md` com os ajustes F4-004, F4-017, F4-018, F4-019 e F4-025 de `docs/revisao-guia/relatorio.md`.

## A fase só termina quando (testes automatizados)
1. Termo de recebimento, termo de entrega e livro geram PDF A4 com todos os campos de 5.1 e do F4-019.
2. OS estornada (entrada) sai com "DOCUMENTO ESTORNADO" e o motivo nos dois termos; o termo de entrega de uma saída estornada também.
3. Cada impressão grava `term.printed` (só id e código da OS) ou `book.printed` (só o período).
4. `viewer` recebe 403 em termos, livro (qualquer formato) e PDFs; as exportações CSV/XLSX dele (relatórios 1, 3 e 4) saem mascaradas.
5. Usuário desativado ou arquivado recebe 403 nas rotas fora do painel; visitante vai para o login do Filament.
6. Os relatórios históricos incluem armas e donos arquivados.

Depois: revisão do agy, conferência (Codex se houver cota; senão subagentes, como na Fase 3), correções, commit.

## Já pronto (fundação do coordenador; não mudar sem avisar)
| Peça | Onde |
|---|---|
| Rotas | `routes/web.php`, grupo `['auth', 'active']`: `terms.receipt`, `terms.receipt.pdf`, `terms.delivery`, `terms.delivery.pdf` (`TermController@receipt`/`@delivery`, parâmetro `bool $pdf = false` vindo de `->defaults('pdf', true)`); `reports.export` = `relatorios/{report}.{format}` (`ReportExportController@export`), `report` ∈ `armas-presentes`, `livro`, `historico-proprietario`, `historico-serie`; `format` ∈ `csv`, `xlsx`, `pdf` |
| Middleware | `active` = `App\Http\Middleware\EnsureUserIsActive` (403); visitante → `route('filament.admin.auth.login')` (`bootstrap/app.php`) |
| Permissão | `Gate::define('print-documents')` (admin e operator: termos e qualquer PDF); `Gate::define('export-report', $report, $format)` (staff tudo; viewer só não-livro e não-PDF) |
| Cabeçalho legal | `resources/views/documents/header.blade.php` (`@include('documents.header', ['pdf' => true])` no PDF) |
| Máscara | `App\Support\Mask` (Fase 3): `Mask::active()`, `field()`, `snapshot()` |
| PDF | `Barryvdh\DomPDF\Facade\Pdf::loadView(...)->setPaper('a4')`; numeração "Página X de Y" pelo canvas (`$pdf->getDomPDF()->getCanvas()->page_text(...)` depois de `render()`), sem `enable_php` |
| Planilha | `openspout/openspout` 4.33 em streaming (`response()->streamDownload` + writer `openToFile('php://output')`), lendo com `lazyById()` |

## Regras comuns
- Controller checa a permissão com `Gate::authorize(...)` (403) logo no começo.
- Dados dos documentos vêm dos **snapshots** e dos movimentos, não do cadastro atual. Históricos com `withTrashed()`.
- Datas no fuso do app (`->timezone(config('app.timezone'))`), formato `d/m/Y H:i`.
- Eventos de auditoria só com ids, código e período: nada da lista única de `docs/lgpd.md`.
- Nada de `env()` fora de `config/`. Não instalar pacote. Textos em português.
- Testes Pest em `tests/Feature/Fase4/<Agente>/`; rodar com `$env:DB_SEARCH_PATH='agente_X'`. Para conferir o conteúdo do PDF, testar a view HTML (mesmos dados) e, no PDF, o `Content-Type` e o começo `%PDF`.

## Divisão
### Agente A: termos
- `app/Http/Controllers/TermController.php` (`receipt`, `delivery`), views `resources/views/terms/receipt-term.blade.php` e `delivery-term.blade.php` (layout A4 imprimível; a rota sem `.pdf` devolve o HTML para imprimir pelo navegador).
- Termo de recebimento: cabeçalho legal, código, data e hora de entrada, dono (`owner_snapshot`), arma (`firearm_snapshot`: tipo, marca, modelo, calibre, série, registro SINARM/SIGMA), CRAF (número e validade), guia ou porte (tipo, número, emissor, validade, "guia retida / cópia do porte arquivada: sim/não"), serviço solicitado, assinaturas do cliente e do operador, rodapé de privacidade em 2 linhas com `config('company.privacy_contact')`. Documentos completos (é documento legal).
- Termo de entrega: tudo do recebimento + serviço realizado, data e hora de saída, quem retirou (nome, CPF, documento), guia de retorno se houver, assinaturas. Dados da saída **do `delivery_snapshot` e `occurred_at` do último movimento `out` não estorno da OS** (F4-017); sem esse movimento, 404.
- Marca d'água "DOCUMENTO ESTORNADO" + motivo (`reversal_reason` do movimento de estorno), `position: fixed`: nos dois termos quando `status = reversed`; no termo de entrega quando o `out` mostrado foi estornado (F4-018).
- `term.printed` em toda impressão (HTML e PDF), só `service_order_id` e `code`.
- Botões "Termo de recebimento" e "Termo de entrega" (abre em nova aba, PDF) na `ViewServiceOrder`, visíveis só com `can('print-documents')`; o de entrega só quando há `out` normal.
- Testes: campos, marca d'água nos 2 casos, 404, eventos sem dado protegido, 403 para viewer, desativado e arquivado, visitante redirecionado.

### Agente B: livro e relatórios
- `app/Exports/{FirearmsPresentExport,CustodyBookExport,OwnerHistoryExport,FirearmHistoryExport}.php`: cada um com cabeçalhos e linhas (gerador com `lazyById`), recebendo os filtros e um `bool $mask`; e `app/Http/Controllers/ReportExportController.php` (`export`) que escolhe CSV, XLSX ou PDF.
- 1 Armas presentes agora: OS, entrada, dias na oficina, dono, arma, série, CRAF e guia.
- 2 Livro por período (`de`, `ate`, obrigatórios): um movimento por linha em ordem `occurred_at, id`, com data e hora, tipo (entrada, saída ou estorno com motivo), código da OS, dono (nome e CPF/CNPJ do snapshot), arma (tipo, marca, modelo, calibre, série e registro do snapshot), CRAF, guia ou porte e, na saída, quem retirou e a guia de retorno (do `delivery_snapshot`). PDF A4 paisagem com "Página X de Y" e espaço para rubrica; grava `book.printed` só com o período (em qualquer formato do livro).
- 3 Histórico por proprietário (`owner` = id, inclui arquivado): todas as OS do dono.
- 4 Histórico por série (`serie`, normalizada com `Documents::normalizeSerial`): todas as passagens, de todas as fichas com essa série, arquivadas inclusive.
- Viewer: linhas passam pela `Mask` (inclusive campos de snapshot); só relatórios 1, 3 e 4 e só CSV/XLSX (o Gate já barra o resto).
- Página Filament `app/Filament/Pages/Reports.php` ("Relatórios", todos os papéis): formulário com período, dono e série e links para cada relatório/formato que o usuário pode baixar (`can('export-report', ...)`).
- Testes: conteúdo de cada relatório, ordem do livro, arquivados nos históricos, máscara do viewer no CSV e XLSX (ler o XLSX com o reader do openspout), 403 do viewer no livro e nos PDFs, `book.printed`, validação dos parâmetros (422 ou redirect com erro, nunca 500).
