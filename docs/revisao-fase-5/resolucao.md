# Fase 5: resolução da revisão do agy

Data: 09/12/2026, branch `fase-5`. A primeira rodada inteira foi encerrada pelo Claude Code por falta de memória no PC. Por isso, a revisão rodou **em partes, uma de cada vez**. A parte de documentos foi encerrada uma vez e foi dividida em três:

| Parte | Escopo | Achados | Arquivo |
|---|---|---|---|
| a | `backup-db.ps1` e `restore-test.ps1` | 11 | `agy-a.md` |
| b | `testar-backup.ps1` | 10 | `agy-b.md` |
| c | aviso de backup (widget, config, `.env.example`, testes) | 10 | `agy-c.md` |
| d1 | `implantacao.md`, seções 0 a 9 | 12 | `agy-d1.md` |
| d2 | `implantacao.md`, seção 10 ao fim | 13 | `agy-d2.md` |
| d3 | treinamento, cartaz e modelos do cliente | 10 | `agy-d3.md` |

Cada achado foi conferido por um subagente antes da correção. O resultado:
- 63 achados procederam (alguns só em parte);
- 1 foi considerado falso na prática (c7: horário com `Z`, que o script nunca grava);
- 1 não exigiu mudança no roteiro, porque a correção estava no script (d2-3).

Principais correções:
- **Restauração segura:** prefixo `restore-estoque-` e limpeza de sobras no início. Bancos protegidos são recusados. O `finally` apaga a pasta com a chave antes de qualquer outro passo. O teste confere `.env` e `storage\app` no pacote.
- **Retenção GFS:** promove também períodos perdidos (PC desligado por uma semana ou um mês).
- **Testes negativos:** backup corrompido, banco protegido, sobras plantadas, conteúdo do tar, espelho OneDrive provando o `/MIR` e cultura invariante no log.
- **Chave GPG:** com `rsa4096` explícito o GnuPG não cria a subchave de cifragem. Confirmado na prática; o roteiro agora usa `--quick-add-key ... rsa4096 encr 3y`.
- **Roteiro:** `php.ini` levado no pendrive; login em `/admin/login`; `C:\Apache24\logs` fechado (D19); falha de backup provocada em 3 etapas; backup novo antes do primeiro ensaio; XML do Agendador sem `<Author>` e em UTF-8.
- **Treinamento:** sem OS de teste em produção (D19). Explica os pedidos de titular, a regra D13 e a máscara correta.
- **Aviso de backup:** leitura robusta e descrição nunca vazia, para a cor de perigo aparecer. Os testes conferem a cor, a falta de polling e o 403.

Situação final:
- **Suíte:** 706 testes passando.
- **`testar-backup.ps1`:** passa no PowerShell 5.1, seções 1 a 5.
- **Pendente:** o Codex (Fases 3 a 5), a partir de 19/12/2026.
