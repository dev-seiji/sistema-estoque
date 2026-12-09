# Fase 5: contrato (backup e implantação)

Data: 09/12/2026, branch `fase-5` (a partir da `main` limpa publicada). **Estado em 09/12/2026:** partes A, B e C prontas e revisadas pelo agy (em partes; `docs/revisao-fase-5/resolucao.md`); 706 testes passando; `testar-backup.ps1` passa no PowerShell 5.1. **Pendente:** Codex (depois de 19/12/2026) e a execução do roteiro no PC do cliente. Fonte da verdade: `decisoes-arquitetura.md` (seções 6.2 a 6.5 e Fase 5) e os ajustes F5-xxx e RT-004 de `docs/revisao-guia/relatorio.md`; quando um ajuste e a arquitetura divergem, vale o ajuste.

O que roda **no PC do cliente** (IP fixo, firewall, serviços, conta `svc-estoque`, Agendador, energia, criptografia, treinamento) não se executa aqui: sai como roteiro conferível e scripts prontos. **Nenhum script desta fase é executado com efeito no PC de desenvolvimento fora de `<pasta-do-projeto>`.**

## Formato do `backup.log` (fixo: o script escreve, o widget lê)

Uma linha por execução, UTF-8 (o widget ignora BOM), só ASCII na mensagem:

```
2026-12-09T12:30:05-03:00 OK estoque_2026-12-09_1230.tar.gpg
2026-12-09T17:45:02-03:00 ERRO pg_dump saiu com codigo 1
```

## Parte A: Laravel (agente A)

- `config/backup.php`: `'log_path' => env('BACKUP_LOG_PATH', 'C:\ProgramData\SistemaEstoque\logs\backup.log')`. O código lê só `config('backup.log_path')`, nunca `env()` (produção roda `optimize`).
- `app/Filament/Widgets/BackupStatusWidget.php`: só para `admin` (`canView`), no painel. **Acende (perigo)** quando: o log não existe ou não abre; não há linha `OK`; a última linha é `ERRO`; ou o último `OK` é anterior ao início do dia útil anterior (seg a sex; segunda olha a sexta). Senão mostra "Último backup: dd/mm/aaaa hh:mm". Sem polling.
- `.env.example`: `APP_NAME="Sistema Estoque"` e `BACKUP_LOG_PATH=` com comentário (caminho sem aspas duplas, GERAL-1).
- `DatabaseSeeder` (F5-027): não usa factory nem Faker; chama só o que roda com `--no-dev` (papéis/permissões). O `AdminUserSeeder` continua interativo e separado.
- Testes Pest em `tests/Feature/Fase5/`.

## Parte B: scripts de backup (agente B)

- `scripts/backup-db.ps1` e `scripts/restore-test.ps1`: **Windows PowerShell 5.1** (sem `&&`, ternário, `??`), salvos em **UTF-8 com BOM**; `.editorconfig` ganha `[*.ps1] charset = utf-8-bom`.
- `param(...)` com o padrão do cliente (6.2) e os caminhos do portátil passados no teste (F5-012, F5-020, RT-004): `$PgBin`, `$GpgExe`, `$GpgHome`, `$Dados` (`tmp\`, `logs\`), `$Backups`, `$App`, `$Destinatario`, `$OneDrive` (opcional), `$Agora` (só para teste da retenção).
- Sequência da 6.4 com F5-013/014/016/017/019: limpa só as próprias sobras em `tmp\`; caminhos sempre completos; confere `$LASTEXITCODE` de cada `.exe`; `estoque.dump`, `.env` e `storage\app` na raiz do tar; cifra em `tmp\`; `Move-Item` + `icacls /reset`; `finally` apaga o que ficou em claro (e o `.tar.gpg` não movido); retenção GFS 7 dias úteis / 4 semanais / 3 mensais / anuais sem expiração, promovendo na primeira execução do período; espelha no OneDrive depois da retenção; grava `OK`/`ERRO` com `Add-Content -Encoding UTF8`; código de saída 1 no erro.
- `scripts/testar-backup.ps1`: roda os dois scripts com `powershell.exe` 5.1 no ambiente portátil, com uma chave GPG de teste descartável gerada em `ambiente\dados\` e apagada no fim, e simula semanas/meses/viradas de ano com `-Agora` para conferir a retenção. Tudo dentro de `<pasta-do-projeto>`.

## Parte C: roteiro de implantação (agente C)

- `docs/implantacao.md`: passo a passo no PC do cliente, em ordem e com verificação de pronto em cada passo, aplicando F5-023 a F5-063 (pastas e permissões, PostgreSQL, PHP, Apache, `.env` de produção, `composer install --no-dev`, migrations e seed, `pgpass.conf` com escape de `:` e `\`, chave GPG gerada **fora** do PC com validade e certificado de revogação, tarefas do Agendador, firewall, energia sem hibernação/Inicialização rápida, criptografia e chave de recuperação, nuvem, ensaio de restauração, cadastro das armas já na bancada).
- Código no cliente: `git clone` do repositório público, branch `main` (decisão D18, substitui o bundle por pendrive de F5-025).
- `deploy/windows/`: modelos do cliente (`httpd` com `Listen 8080` em todas as interfaces e caminhos da 6.2, ajustes do `php.ini` com `C:/php84` e `C:/ProgramData/SistemaEstoque/php-tmp`), mantendo os do portátil com nome próprio.
- `docs/treinamento.md` (entrada, entrega, estorno, DPA-BASE, relatórios) e `docs/cartaz-privacidade.md` (texto do cartaz do balcão, conforme `docs/lgpd.md`).

## Critérios de pronto

1. Suíte inteira passando (testes novos do widget e do seeder).
2. `testar-backup.ps1` passa em `powershell.exe` 5.1: backup cifrado, restauração com conciliação sem divergência, retenção simulada correta, log `OK` e `ERRO`.
3. Roteiro de implantação completo e conferível, sem caminho do portátil nos modelos do cliente.
4. Revisão pelo agy aplicada; nenhum dado pessoal no repositório (publicação pública).
