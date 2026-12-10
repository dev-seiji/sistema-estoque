# QA geral — resolução (09/12/2026)

Branch `qa`, a partir da `fase-5`. Antes: 706 testes passando. Depois do QA: 725. Depois da revisão em duas camadas: 751. Com os testes de concorrência: **754 passando** (3.007 asserções).

## Como o QA rodou

Cinco subagentes em paralelo, um por área, só procurando e provando (testes que falhavam hoje). Os testes rodavam um de cada vez no `estoque_test`, por uma trava, porque não dá para criar bancos separados sem a senha do `postgres`. As correções vieram depois, pela opção mais simples, e as decisões estão na **D20**.

| Área | Modelo | O que cobriu | Achados |
|---|---|---|---|
| A. Custódia | Opus | entrada, saída, estorno, numeração, virada de ano, triggers, conciliação, CPF/CNPJ | 4 |
| B. Permissões e LGPD | Opus | matriz 4.1, Livewire por fora do botão, IDOR em termos e relatórios, máscara do viewer, activity_log, usuário desativado | 1 confirmado + 1 risco |
| C. Telas | Sonnet | todas as páginas para os 3 papéis, formulários, fluxo completo, widgets, arquivar e restaurar | 4 (idioma e usabilidade) |
| D. Documentos | Opus | termos, livro em PDF, 4 relatórios em CSV/XLSX/PDF, injeção de fórmula, máscara | 3 |
| E. Operação | Sonnet | `testar-backup.ps1` (passou), roteiro, `php -l`, `composer audit` (limpo), smoke do Apache, arquivos sensíveis | 5 (baixos) |

## Corrigidos

| ID | Sev. | Problema | Correção |
|---|---|---|---|
| A1 | alto | Série `-`, `.` ou `/` era aceita e juntava todas as armas "sem série" da marca numa ficha só | `Documents::isValidSerial` exige uma letra ou dígito |
| A2 | médio | Com ficha arquivada e ficha ativa de mesma marca e série, a entrada pegava a arquivada e recusava | `orderByDesc('deleted_at')` na busca da ficha (a ativa vem primeiro) |
| A3 | baixo | `TRUNCATE firearm_movements` apagava o livro sem passar pelo trigger | migration `2026_12_09_000001`: trigger `BEFORE TRUNCATE` |
| A4 | baixo | Dono arquivado entre a validação e a transação ficava com OS aberta | dono conferido de novo, travado, dentro da transação |
| B1 | médio | Busca parcial deixava o viewer reconstruir série e CPF mascarados | viewer busca só pelo valor inteiro (D20) |
| C1 | médio | Mensagens de validação em inglês | `lang/pt_BR/validation.php` |
| C2 | baixo | Sigla com a primeira letra minúscula na mensagem ("cPF", "uF") | `validationAttribute` nos campos com sigla |
| C3 | baixo | Auditoria mostrava `created`, `custody.entry` etc. | rótulos em português no evento e na descrição |
| C4 | baixo | Relatório 3 listava homônimos sem distinção | opção "Nome (CPF/CNPJ)", mascarada para o viewer |
| D1 | alto | `?de=0000-01-01` dava erro 500 no PDF e arquivo cortado no CSV/XLSX | `after_or_equal:2000-01-01` na data inicial |
| D3 | baixo | Erro de validação do relatório não aparecia na página | `Reports::mount` mostra a notificação |
| E1 | baixo | Apache respondia a TRACE | `TraceEnable Off` nos dois `.conf` |
| E3 | baixo | `.env` do cliente herdava log `debug` num arquivo só | roteiro 4.2: `LOG_STACK=daily`, `LOG_LEVEL=warning` |
| E4 | baixo | Roteiro não avisava que a senha do `postgres` é pedida várias vezes no ensaio | nota no passo 15.1 |
| E5 | baixo | Roteiro citava `docs/atualizacoes.md`, que não existe | "criar na primeira atualização" |

Um teste da Fase 3 mudou junto com a B1: o viewer buscava `abc 123` (parcial); agora busca `abc 12345` (espaço e minúscula, série inteira).

## Revisão em duas camadas

1. **agy**, em duas partes seguidas (`agy-a.md`: custódia, banco e busca do viewer; `agy-b.md`: o resto e os riscos aceitos): 24 achados.
2. **Codex: não rodou.** A conta bateu o limite de uso até 19/12/2026, 9h33 ("You've hit your usage limit"). No lugar, como nas Fases 3 e 4, um subagente Claude (Opus) fez a segunda camada com o mesmo pedido (`segunda-revisao.md`): julgou os achados do agy em custódia e banco e achou 3 pontos novos. O usuário aceitou o subagente como segunda camada no lugar do Codex (09/12/2026). Em 10/12/2026 o usuário dispensou o Codex (ver "Revisão no lugar do Codex").

Os achados foram conferidos no código antes de qualquer correção; cada correção tem teste em `tests/Feature/QA/` ou no teste que ela reforça. No Git ficam só os de custódia e de busca do viewer (`QA/Custodia/`, `QA/Permissoes/` e `QA/Revisao/RevisaoCustodiaTest.php`); os outros ficam só no PC de desenvolvimento (`.gitignore`).

| Achado | Veredito | O que foi feito |
|---|---|---|
| agy a1: o viewer ainda adivinha CPF (3 dígitos ocultos) e série curta pela busca exata | parcial | Risco residual que a D15 já aceita (o viewer busca por CPF e série); registrado na D20, sem mudança |
| agy a2: deadlock entre duas entradas de armas novas do mesmo dono (FOR KEY SHARE da FK × FOR UPDATE no dono) | confirmado (2ª revisão: gravidade média) | Dono relido com `FOR SHARE` (a forma mais simples da 2ª revisão, sem mudar a ordem de locks) |
| agy a3: estorno de saída lê o dono sem lock e corre com o arquivamento | confirmado no estorno; parcial no `deleting` | `FOR SHARE` no dono no estorno; o `deleting` só é chamado pelo `ArchiveActions`, que já trava antes |
| agy a4: a edição da arma cria a segunda ficha que a D13 proíbe | parcial (a ordem de NULL é o padrão do PostgreSQL) | A edição recusa marca e série de uma ficha arquivada |
| agy a5: o CHECK do banco não acompanhou a regra da série | confirmado | Migration `2026_12_09_000002` (sem `NOT VALID`) |
| agy a6: testes de `%` e `_` rodavam como viewer e não testavam mais o `LIKE` | confirmado | Esses testes rodam como operator; o teste da busca cobre admin, lista de OS, CPF com máscara e um registro distrator |
| agy a7: testes A3 e A4 com `catch` vazio | confirmado (baixa) | Conferem `P0001`, a chave `owner_id`, o rollback da ficha e o dono desativado |
| agy a8: mensagem da série contraditória; `$` aceita `\n` no fim | confirmado (baixa) | Mensagens pedem "ao menos uma letra ou número"; regex com `\z` |
| agy a9: o viewer não sabe que a busca é pelo valor inteiro | confirmado (baixa) | Texto de busca para o viewer; seção 5.3 da arquitetura atualizada |
| agy a10: documentos e `SchemaTest` sem o trigger de TRUNCATE | confirmado | `modelo-de-dados.md`, arquitetura 3.4 e `SchemaTest` |
| agy b1: o termo buscado vai para a URL (`?search=`), e o navegador do balcão é compartilhado | confirmado | A busca das 3 tabelas não vai mais para a URL (a B2 deixa de ser risco) |
| agy b2: a busca da auditoria não acha pelo rótulo em português | confirmado | Busca pelo rótulo e pelo nome gravado |
| agy b3: faltam `enum`, `prohibited` e os nomes dos campos do relatório | confirmado | Chaves e `attributes` em `lang/pt_BR/validation.php` |
| agy b4: as opções de dono carregam todos os donos a cada render | parcial | Já era assim antes do QA; numa oficina pequena não pesa. Sem mudança |
| agy b5: nenhum teste confere a máscara do viewer nas opções de dono | confirmado | Teste novo |
| agy b6: o erro do relatório volta ao "previous", que pode ser outra tela; a tela não tinha o piso de 2000 | confirmado | O erro volta sempre à página Relatórios; datas limitadas na tela também |
| agy b7: dispensar `X-Frame-Options`/`nosniff` tem justificativa frágil | discordância registrada | Mantido como risco aceito, por decisão do usuário |
| agy b8: 4 eventos sem rótulo na auditoria | confirmado | Rótulos de DPA-BASE, contato apagado e papel alterado |
| agy b9: sem teto de data (ano 9999 no livro) | confirmado | Período entre 2000 e 2100 |
| agy b10: testes C1, C2 e C3 fracos | confirmado | Exigem os erros e as mensagens certas; o teste antigo da auditoria procura "Criado" |
| agy b11: o teste D3 injeta a sessão | parcial | Mantido: na sessão de teste o erro fica em array (o pedido real recarrega a sessão), e a mesma página é testada agora pelo b6 |
| agy b12: o "Pronto" do roteiro não confere o log | confirmado | Passo 4.2 confere `LOG_STACK` e `LOG_LEVEL` |
| agy b13: o patch ficou desatualizado; 14.3 sem "como administrador"; 7.2 sem o TRACE | confirmado | Patch regenerado; roteiro ajustado |
| agy b14: o CPF do responsável dizia "CPF ou CNPJ"; regra repetida | parcial | Mensagem genérica; a regra não era repetida (é ela que barra letras), então ficou |
| 2ª revisão, novo 1: o Laravel só repete a transação no deadlock em inglês | confirmado no `vendor` | O SQLSTATE `40P01` também conta, em qualquer idioma do PostgreSQL |
| 2ª revisão, novo 2: troca de dono na entrada | sem falha | Nada a fazer |
| 2ª revisão, novo 3: o trigger barra também `TRUNCATE ... CASCADE` e pode ser desligado pelo dono das tabelas | confirmado (baixa) | Escrito no `modelo-de-dados.md`; o teste cobre o `CASCADE` |

## Concorrência real (grupo `concorrencia`)

Os locks da revisão foram provados com dois processos PHP e duas conexões PostgreSQL ao mesmo tempo, em `tests/Feature/QA/Concorrencia/` (fora do Git, só no PC de desenvolvimento; rodam na suíte normal e sozinhos com `--group=concorrencia`):

- **Duas entradas de armas novas do mesmo dono:** as duas param depois de criar a arma, até a outra também criar, e só então leem o dono. Sem deadlock no `pg_stat_database` e sem repetição da transação. Com o `FOR UPDATE` antigo, o PostgreSQL registra 1 deadlock e uma das entradas é repetida (o `attempts: 3` escondia o problema).
- **Estorno de saída × arquivamento do dono, nas duas ordens:** o segundo processo fica bloqueado em `Lock` (conferido no `pg_stat_activity`) e é recusado depois do commit do primeiro. Nenhum dono arquivado fica com OS aberta. Sem o `FOR SHARE`, os dois testes falham (no estorno primeiro, o dono fica arquivado com a OS aberta).

Os testes não usam `RefreshDatabase` (o outro processo precisa ver os dados), então rodam `migrate:fresh` antes e depois.

## Revisões finais (10/12/2026)

Feitas por subagentes Claude, só leitura, sobre o diff `fase-5...qa`: uma revisão de qualidade (ponytail-review), três de segurança (custódia e banco; telas e permissões; relatórios e implantação) e as 18 skills de LGPD em três partes. Depois, com a ferramenta Workflow ligada (`enableWorkflows` nas configurações deste PC), rodou a varredura do plugin Claude Security sobre as mudanças da `qa` contra a `fase-5` (6 commits, 46 arquivos, até o commit `5944bd1`, esforço médio): **0 achados**, status `verified`, 3 de 3 pesquisadores voltaram. O relatório fica fora do repositório, na pasta do projeto (`CLAUDE-SECURITY-20261210-044821/`). A primeira tentativa, numa sessão sem interface (`claude -p`), parou antes de analisar: um comando da varredura pedia aprovação e esse modo não tem como pedir.

- **Segurança:** nenhuma falha no código. Corrigido: a busca de Usuários também ia para a URL (`ListUsers`).
- **Qualidade:** a edição da arma recusava qualquer mudança numa ficha com par arquivado; agora só recusa quando a marca ou a série mudam. O aviso de busca do viewer ficou certo por tabela (série em Armas e OS; CPF/CNPJ em Proprietários).
- **LGPD:** a exportação dos relatórios 1, 3 e 4 passa a ser registrada (`report.exported`, sem série nem documento). Documentos completados: mapa de dados, roteiro de incidente (prazo, conteúdo, provas antes de restaurar), restauração e apagamentos, treinamento e cartaz.
- **Decisões do usuário (10/12/2026):**
  1. Os testes de custódia e de busca do viewer voltam ao Git; os de concorrência ficam fora.
  2. A série do relatório 4 continua na URL, como risco aceito (D16). Sem mudança.
  3. O Codex foi dispensado; a revisão de custódia e migrations foi feita por agentes Claude.
  4. **Travas do banco: risco aceito por ora.** O `activity_log` é imutável só pela aplicação (sem trigger), e o usuário do sistema (`estoque_user`) é dono das tabelas, então quem tem a senha do `.env` consegue desligar os triggers do livro. Para o futuro: uma migration com triggers `BEFORE UPDATE OR DELETE OR TRUNCATE` no `activity_log` e um usuário dono das tabelas separado do usuário da aplicação (que fica só com SELECT, INSERT e UPDATE).
- **Dependem do cliente ou do advogado (não bloqueiam o fechamento):** termo de sigilo do desenvolvedor; canal do titular; responsável pelo incidente e por quem faz a rotina mensal; backup em conta pessoal de nuvem; prazos de guarda (livro, backups anuais, contato depois da entrega, logs); encarregado e porte; validar com advogado o prazo do incidente, o cartaz e as portarias da PF; acesso do contador; aprovar o ROPA e a análise de legítimo interesse dos logs (rascunhos fora do repositório); CNPJ alfanumérico.

## Revisão no lugar do Codex (10/12/2026)

O usuário dispensou o Codex e pediu a revisão por agentes Claude. Dois subagentes revisaram o commit `a592cab`, só leitura: um a custódia, outro as duas migrations e o banco. Cada achado foi corrigido com teste, e cada teste foi visto falhando sem a correção.

| Achado | O que foi feito |
|---|---|
| Série que cresce ao normalizar (`ß` vira `SS`) passava de 40 caracteres e dava erro 500 (SQLSTATE 22001) | `Documents::isValidSerial` limita a 40; a entrada e a edição recusam com a mensagem de validação |
| Corrida da edição com o arquivamento: a checagem de ficha arquivada rodava fora da transação e sem lock, e podia criar a segunda ficha (D13) | A checagem roda dentro da transação da edição, com `withTrashed` e `FOR UPDATE` |
| O estorno de uma entrada não desfazia a troca de dono feita por ela; a ficha ficava num dono que nunca teve a arma, sem como corrigir pela tela | O estorno devolve a ficha ao dono da última OS não estornada da arma; se a ficha nasceu nessa entrada, nada muda |

As duas migrations foram conferidas e estão corretas: `up` e `down` repetíveis, rodam em transação, o CHECK é equivalente ao `isValidSerial` e o trigger não atrapalha `migrate:fresh` nem `pg_dump`/`pg_restore`.

## Riscos aceitos (aprovados pelo usuário em 09/12/2026, D20)

- **D2:** PDF dos relatórios em Helvetica troca letras fora do Windows-1252 por "?" (o português sai certo). A DejaVu resolve, mas pesa na memória do livro e o texto do PDF deixa de ser conferível nos testes.
- **E2:** sem `X-Frame-Options`/`nosniff`. Rede local, risco aceito como o HTTP sem TLS.

## Pendências antes da implantação

- **Codex:** dispensado pelo usuário em 10/12/2026; a revisão de custódia e migrations foi feita por agentes Claude (seção acima).
- **CNPJ alfanumérico [confirmar com o cliente]:** a Receita emite desde jul/2026, e o cadastro só aceita 14 dígitos (CHECK em `owners.document`, `Documents::isValidCnpj`, `CpfCnpj`). Não muda até o cliente confirmar se atende pessoa jurídica com CNPJ novo.
- **Memória do livro em PDF:** 31 dias com 300 movimentos levou 3,9 s e uns 84 MB a mais no pico. O limite continua 128M; o roteiro ganhou o passo 14.3, que mede com o volume real e sobe para 256M se precisar.
- **CSV com série só de números:** o Excel corta zero à esquerda. Orientar a usar o XLSX.

## Apache local

`TraceEnable Off` verificado depois de reiniciar o Apache portátil: `curl -X TRACE http://localhost:8080/` deu 200 antes e **405 Method Not Allowed** depois; o login seguiu em 200.
