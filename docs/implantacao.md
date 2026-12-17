# Implantação no PC do cliente (Fase 5)

Roteiro conferível, na ordem em que se executa. Fontes: `decisoes-arquitetura.md` (6.2 a 6.5 e Fase 5), `DECISOES.md` (D4, D9 a D11, D18) e os ajustes F5-023 a F5-066 e RT-xxx da revisão técnica (quando divergem da arquitetura, vale o ajuste).

**Regras de todo o roteiro**

- Do passo 1 em diante, tudo roda no **PC do cliente**, no layout da arquitetura 6.2 (serviços, `C:\php84`, `C:\Apache24`, `C:\apps\sistema-estoque`, conta `svc-estoque`). Nada do ambiente portátil (D11) vale aqui.
- "PowerShell como administrador" é o **Windows PowerShell 5.1** (Iniciar, digitar `PowerShell`, "Executar como administrador"). Os comandos não usam `&&`, ternário nem `??`.
- **Senhas e chaves nunca aparecem em comando.** Quem digita é a pessoa responsável, num prompt (`Read-Host -AsSecureString`, `Get-Credential`, `\password`, pinentry do GnuPG, tela de serviços) ou no Bloco de Notas, nos dois arquivos que precisam dela (`.env` e `pgpass.conf`).
- Cada passo só termina quando a **verificação de pronto** passa. Se falhar, pare e corrija antes de seguir.
- `<IP-FIXO>` é o IP reservado no passo 1.3; `<IMPRESSAO-DIGITAL>` é a impressão digital da chave de backup (passo 0.3); `E:\` é a letra do pendrive (troque pela real).
- **Nunca commitar no cliente** (D18). O que nasce lá (XML das tarefas, registros) volta para o repositório pelo PC de desenvolvimento.

## Índice

| Seção | Cobre |
|---|---|
| 0. Antes de ir ao cliente | F5-022 (pendência D11), F5-025/D18 (código publicado), F5-031 (chave GPG), F5-061 (pergunta do Wi-Fi) |
| 1. Conferências iniciais e IP fixo | F5-023, F5-057 |
| 2. Pastas | F5-024 (6.2, item 0) |
| 3. Instalações | F5-024 (6.2, itens 1 a 4; versões D10/D11, VC++ 14.50+), RT-028 |
| 4. Código e `.env` de produção | F5-025 (D18), F5-026, GERAL-1 |
| 5. Dependências, banco e admin | F5-027 |
| 6. Conta `svc-estoque` e permissões NTFS | F5-028 (6.3, itens 1 e 2) |
| 7. Apache como serviço | F5-028 (6.2, item 6), F5-055 |
| 8. Rede, firewall e HTTPS | F5-003, F5-004, F5-058; passo 8.2 (HTTPS na rede local com CA própria) |
| 9. Contas de uso diário | F5-059 |
| 10. Backup: chave, `pgpass.conf` e tarefa | F5-032, F5-033, F5-037, F5-048 a F5-052 |
| 11. Tarefa do `schedule` e exportação | F5-037, F5-043 a F5-047, F5-053 |
| 12. Nuvem e cópia offline | F5-034, F5-035 |
| 13. Energia, Windows Update e criptografia | F5-056, F5-060, F5-061 |
| 14. Usuários do sistema e armas na bancada | F5-029, F5-063 |
| 15. Ensaio de restauração e falha provocada | F5-008, F5-009, RT-004, RT-006, RT-013 |
| 16. Cartaz e treinamento | F5-064, F5-065 |
| 17. Rotina depois da implantação | RT-002, RT-016 a RT-039 (RT-024, RT-028, RT-033 com D18) |
| 18. Pronto para uso | F5-003 a F5-009, F5-066 |

---

## 0. Antes de ir ao cliente

### 0.1. Código publicado na `main`

No PC de desenvolvimento: a branch da fase foi integrada na `main` e publicada, com a suíte passando e o `scripts\testar-backup.ps1` aprovado no `powershell.exe` 5.1 (critérios 1 e 2 do contrato).

**Pronto:** `git ls-remote https://github.com/dev-seiji/sistema-estoque.git main` devolve o mesmo hash que `git rev-parse main`.

### 0.2. Pendência da D11 (só no PC de desenvolvimento)

O instalador do Gpg4win deixou no PATH **do sistema** uma entrada que aponta para `ambiente\GnuPG\bin`. Remover (pede UAC; os scripts usam caminho completo e o `ativar.ps1` liga o PATH da sessão). PowerShell como administrador, **no PC de desenvolvimento**:

```powershell
$k = 'HKLM:\SYSTEM\CurrentControlSet\Control\Session Manager\Environment'
$p = (Get-Item $k).GetValue('Path', '', 'DoNotExpandEnvironmentNames')
$novo = ($p -split ';' | Where-Object { $_ -and $_ -notlike '*\ambiente\GnuPG\bin*' }) -join ';'
Set-ItemProperty $k -Name Path -Value $novo -Type ExpandString
```

O `GetValue(..., 'DoNotExpandEnvironmentNames')` preserva entradas como `%SystemRoot%`, que o `[Environment]::GetEnvironmentVariable` expandiria.

**Pronto:** num console novo, `(Get-Item 'HKLM:\SYSTEM\CurrentControlSet\Control\Session Manager\Environment').GetValue('Path','','DoNotExpandEnvironmentNames') -split ';' | Select-String GnuPG` não mostra nada.

### 0.3. Chave GPG de backup, gerada fora do PC do cliente (F5-031)

O PC do cliente guarda **só a chave pública** (6.4). A privada nasce num keyring descartável no PC de desenvolvimento, dentro de `<pasta-do-projeto>` (D11), e sai direto para dois pendrives: o **pendrive offline** e o do **cofre do dono**. A chave tem **validade de 3 anos**: anote a data de vencimento na Rotina (seção 17) para renovar antes, senão o `--encrypt` falha e o backup para (o widget acende).

Na pasta `sistema-estoque`, PowerShell comum (pendrive em `E:\`):

```powershell
$gpg = (Resolve-Path ..\ambiente\GnuPG\bin\gpg.exe).Path
$h = (New-Item -ItemType Directory ..\ambiente\dados\chave-backup-temp).FullName
& $gpg --homedir $h --quick-generate-key "Backup Sistema Estoque" rsa4096 default 3y
```

**RSA, não o padrão (ed25519/cv25519):** no teste dos scripts com o GnuPG 2.5, a subchave cv25519 exportada e importada num keyring novo não decifrava ("Sem chave secreta"); com RSA funcionou. O nome tem de ser exatamente `Backup Sistema Estoque`, que é o padrão do `-Destinatario` do `backup-db.ps1` (a tarefa passa a impressão digital de qualquer forma).

O GnuPG abre uma janela pedindo a **senha da chave**: o dono digita (longa, guardada no cofre dele). Com o algoritmo explícito, o GnuPG cria só a chave principal (`[SC]`), **sem subchave de cifragem**: a subchave `[E]` RSA é acrescentada à parte (o pinentry pede a mesma senha). Depois:

```powershell
$fpr = ((& $gpg --homedir $h --with-colons --list-keys | Select-String '^fpr:' | Select-Object -First 1).Line -split ':')[9]
$fpr
& $gpg --homedir $h --quick-add-key $fpr rsa4096 encr 3y
& $gpg --homedir $h --list-keys
& $gpg --homedir $h --armor --output E:\chave-backup-publica.asc --export $fpr
& $gpg --homedir $h --armor --output E:\chave-backup-privada.asc --export-secret-keys $fpr
Copy-Item "$h\openpgp-revocs.d\$fpr.rev" E:\chave-backup-revogacao.rev
```

- O `--list-keys` tem de mostrar `pub rsa4096 [SC]` **e** `sub rsa4096 [E]`, os dois com `[expira: ...]`; sem a linha `sub ... [E]`, o backup não consegue cifrar.
- `$fpr` é a `<IMPRESSAO-DIGITAL>` (40 caracteres): anote junto com a data de vencimento. Ela não é segredo.
- A privada exportada continua protegida pela senha. O certificado de revogação é o que o GnuPG gerou junto com a chave; para usar (chave vazada, `docs/lgpd.md`, incidente, item 4), apaga-se o `:` do começo da linha `-----BEGIN PGP PUBLIC KEY BLOCK-----` e importa-se.
- Repetir o `--export-secret-keys` e o `Copy-Item` para o segundo pendrive (cofre do dono). A pública vai em pelo menos um deles.
- `*.asc` e `*.rev` nunca entram no repositório (o `.gitignore` já barra `*.asc`); nunca copiar para o disco.

Apagar o keyring descartável:

```powershell
& (Join-Path (Split-Path $gpg) 'gpgconf.exe') --homedir $h --kill all
Remove-Item -Recurse -Force $h
```

**Pronto:** `Test-Path ..\ambiente\dados\chave-backup-temp` devolve `False`; os dois pendrives têm `chave-backup-privada.asc` e `chave-backup-revogacao.rev`, e um deles tem `chave-backup-publica.asc`; `& $gpg --show-keys E:\chave-backup-publica.asc` mostra a validade (`expires:`) e uma subchave `[E]`.

### 0.4. Levar no pendrive e combinar com o cliente

- Instaladores (x64): Visual C++ Redistributable v14 **mais recente** (14.50 ou mais novo; o Apache Lounge 2.4.71 é VS18), PostgreSQL 16.x (EDB), PHP 8.4.x **Thread Safe** x64 (windows.php.net), Apache 2.4.x Win64 VS18 (Apache Lounge), Composer-Setup.exe, Gpg4win 5.x e Git for Windows. Junto, uma cópia de `deploy/windows/php.ini-ajustes.cliente.ini` (o passo 3.3 usa antes do `git clone` do passo 4.1). Conferir o SHA-256 dos zips com `Get-FileHash <arquivo>` contra o publicado no site.
- Com o cliente: os valores das `COMPANY_*` (nome, CNPJ, endereço, telefone, armeiro responsável, nº do credenciamento na PF, canal do titular, logo e cor); a lista de pessoas e o papel de cada uma (`admin`, `operator`, `viewer`); a lista das armas que estarão na bancada no dia, com a data de entrada e se já foram lançadas no DPA-BASE; Google Drive ou OneDrive; e se o **Wi-Fi de visitantes é isolado** da rede dos PCs (F5-061, passo 13.4).

---

## 1. Conferências iniciais e IP fixo

### 1.1. Windows e conta administradora

O PC está com o Windows Update em dia e você está numa conta **Administrador**, que fica só para manutenção (a conta Padrão de uso diário é **criada** no passo 9).

**Pronto:** `(Get-CimInstance Win32_OperatingSystem).Caption` mostra o Windows 11; `Get-LocalGroupMember -SID S-1-5-32-544` lista a sua conta.

Fuso horário: o horário do `backup.log`, o nome dos arquivos de backup e o aviso do painel dependem do relógio do Windows estar em Brasília. Se não estiver: `Set-TimeZone -Id "E. South America Standard Time"`.

**Pronto (fuso):** `(Get-TimeZone).Id` mostra `E. South America Standard Time` e `Get-Date -Format zzz` mostra `-03:00`.

### 1.2. Nome do adaptador e MAC

```powershell
Get-NetAdapter | Where-Object Status -eq 'Up' | Select-Object Name, MacAddress, LinkSpeed
Get-NetIPAddress -AddressFamily IPv4 | Where-Object PrefixOrigin -eq 'Dhcp' | Select-Object InterfaceAlias, IPAddress
```

### 1.3. Reserva de DHCP no roteador (F5-057)

No painel do roteador, reservar um IP para o MAC acima. Este é o `<IP-FIXO>`.

**Pronto:** depois de `ipconfig /release` e `ipconfig /renew`, o `Get-NetIPAddress` acima mostra o `<IP-FIXO>`.

---

## 2. Pastas (6.2, item 0)

```powershell
New-Item -ItemType Directory -Force C:\apps, C:\ProgramData\SistemaEstoque\gnupg, C:\ProgramData\SistemaEstoque\tmp, C:\ProgramData\SistemaEstoque\php-tmp, C:\ProgramData\SistemaEstoque\logs, C:\Backups\SistemaEstoque\diario, C:\Backups\SistemaEstoque\semanal, C:\Backups\SistemaEstoque\mensal, C:\Backups\SistemaEstoque\anual | Out-Null
```

As permissões vêm no passo 6, depois que o código existir.

**Pronto:** `Get-ChildItem C:\ProgramData\SistemaEstoque, C:\Backups\SistemaEstoque -Directory | Select-Object FullName` lista as 8 subpastas, e `Test-Path C:\apps` é `True`.

---

## 3. Instalações (6.2, itens 1 a 4)

Versões de D10/D11: PHP 8.4.x TS (o desenvolvimento usa 8.4.28), Apache 2.4.71 VS18, PostgreSQL 16.x (16.16 no desenvolvimento), Gpg4win 5.x (gpg em `C:\Program Files\GnuPG\bin`). **Sem** o banco `estoque_test`, que só existe no desenvolvimento.

### 3.1. Visual C++ Redistributable v14 x64

Rodar o instalador (`E:\vc_redist.x64.exe`).

**Pronto:** `(Get-ItemProperty 'HKLM:\SOFTWARE\Microsoft\VisualStudio\14.0\VC\Runtimes\X64').Version` mostra `v14.50` ou maior.

### 3.2. PostgreSQL 16

Rodar o instalador EDB: pasta padrão (`C:\Program Files\PostgreSQL\16`), porta `5432`, **sem** o Stack Builder. A senha do `postgres` é digitada no instalador e vai para o cofre do dono.

Editar os dois arquivos (Bloco de Notas como administrador):

```powershell
notepad "C:\Program Files\PostgreSQL\16\data\postgresql.conf"
notepad "C:\Program Files\PostgreSQL\16\data\pg_hba.conf"
```

- `postgresql.conf`: `listen_addresses = 'localhost'` (o EDB grava `'*'`), `port = 5432`, `timezone = 'America/Sao_Paulo'`.
- `pg_hba.conf`: só linhas `host` com `127.0.0.1/32` e `::1/128`, método `scram-sha-256`. Apagar qualquer outra.

```powershell
Restart-Service postgresql-x64-16
Set-Service postgresql-x64-16 -StartupType Automatic
```

Criar o usuário e o banco (pede a senha do `postgres`):

```powershell
& 'C:\Program Files\PostgreSQL\16\bin\psql.exe' -h 127.0.0.1 -U postgres
```

```sql
CREATE ROLE estoque_user LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE;
\password estoque_user
CREATE DATABASE estoque OWNER estoque_user;
\q
```

A senha do `estoque_user` é digitada no `\password` (com o nome; sem ele, troca a do `postgres`). Use uma senha longa (20 ou mais) só com letras, números e `-_.!`: assim ela não precisa de escape no `.env` nem no `pgpass.conf`. Guardar no cofre; ela será digitada de novo nos passos 4.2 e 10.2.

**Pronto:**
- `Get-NetTCPConnection -LocalPort 5432 -State Listen | Select-Object LocalAddress` mostra só `127.0.0.1` e `::1`;
- `& 'C:\Program Files\PostgreSQL\16\bin\psql.exe' -h 127.0.0.1 -U estoque_user -d estoque -c "SHOW timezone" -c "SELECT current_user"` (senha do `estoque_user`) mostra `America/Sao_Paulo` e `estoque_user`;
- `Get-Service postgresql-x64-16 | Select-Object Status, StartType` mostra `Running` e `Automatic`.

### 3.3. PHP 8.4 Thread Safe em `C:\php84`

```powershell
Expand-Archive E:\php-8.4.*-Win32-vs17-x64.zip -DestinationPath C:\php84
Copy-Item C:\php84\php.ini-production C:\php84\php.ini
notepad C:\php84\php.ini
```

Aplicar os valores de `E:\php.ini-ajustes.cliente.ini` (cópia de `deploy/windows/php.ini-ajustes.cliente.ini` levada no pendrive, passo 0.4), trocando as linhas existentes, inclusive as comentadas com `;`.

`C:\php84` no PATH **do sistema** (preserva as entradas `%...%`):

```powershell
$k = 'HKLM:\SYSTEM\CurrentControlSet\Control\Session Manager\Environment'
$p = (Get-Item $k).GetValue('Path', '', 'DoNotExpandEnvironmentNames')
Set-ItemProperty $k -Name Path -Value ($p.TrimEnd(';') + ';C:\php84') -Type ExpandString
```

**Pronto:** `C:\php84\php.exe -i | findstr /C:"Thread Safety"` mostra `enabled`; `C:\php84\php.exe -m` lista `curl`, `exif`, `fileinfo`, `gd`, `intl`, `mbstring`, `openssl`, `pdo_pgsql`, `pgsql`, `zip` e `Zend OPcache`, sem avisos de DLL.

### 3.4. Composer, Gpg4win, Git e Apache (só extraído)

- `Composer-Setup.exe`: apontar para `C:\php84\php.exe`.
- Gpg4win: instalação padrão (64 bits, `C:\Program Files\GnuPG\bin`). Se a versão for 4.x, a pasta é `C:\Program Files (x86)\GnuPG\bin`: usar esse caminho nos comandos de `gpg.exe` e `gpgconf.exe` deste roteiro e passá-lo aos scripts, como **executável** no `backup-db.ps1` (`-GpgExe "C:\Program Files (x86)\GnuPG\bin\gpg.exe"`, nos argumentos da tarefa do passo 10.4) e como **pasta** no `restore-test.ps1` (`-GpgBin "C:\Program Files (x86)\GnuPG\bin"`).
- Git for Windows: instalação padrão.
- Apache, **sem configurar** (o `DocumentRoot` aponta para o código, que ainda não existe):

```powershell
Expand-Archive E:\httpd-2.4.*-win64-VS18.zip -DestinationPath $env:TEMP\apache
Move-Item $env:TEMP\apache\Apache24 C:\Apache24
Remove-Item -Recurse -Force $env:TEMP\apache
```

### 3.5. Reiniciar o Windows

O Apache precisa enxergar `C:\php84` no PATH (`libpq.dll`, ICU), e serviços só veem o PATH novo depois de reiniciar.

**Pronto:** num PowerShell como administrador **novo**, `php -v`, `composer --version`, `git --version` e `& 'C:\Program Files\GnuPG\bin\gpg.exe' --version` respondem; `Test-Path C:\Apache24\bin\httpd.exe` é `True`.

---

## 4. Código e `.env` de produção

### 4.1. `git clone` do repositório público (D18)

```powershell
git clone -b main https://github.com/dev-seiji/sistema-estoque.git C:\apps\sistema-estoque
```

**Pronto:** `git -C C:\apps\sistema-estoque status` mostra `On branch main` sem alterações, e `git -C C:\apps\sistema-estoque rev-parse HEAD` é o hash do passo 0.1.

### 4.2. `.env` (F5-026, GERAL-1)

```powershell
Copy-Item C:\apps\sistema-estoque\.env.example C:\apps\sistema-estoque\.env
notepad C:\apps\sistema-estoque\.env
```

Preencher (o resto fica como no `.env.example`):

```dotenv
APP_NAME="Sistema Estoque"
APP_ENV=production
APP_DEBUG=false
APP_URL=http://<IP-FIXO>:8080
APP_LOCALE=pt_BR
# Log com rotação e sem mensagens de depuração (QA E3)
LOG_STACK=daily
LOG_LEVEL=warning

DB_PORT=5432
DB_PASSWORD=<digitada aqui, no Bloco de Notas>

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_EXPIRE_ON_CLOSE=true
CACHE_STORE=database
QUEUE_CONNECTION=sync

BACKUP_LOG_PATH=C:\ProgramData\SistemaEstoque\logs\backup.log

COMPANY_NAME="<nome da oficina>"
# Impresso nos documentos exatamente como informado abaixo (com pontuação).
COMPANY_CNPJ="<CNPJ formatado, ex.: 00.000.000/0001-00>"
COMPANY_ADDRESS="<endereço completo>"
COMPANY_PHONE=<só números>
COMPANY_GUNSMITH_NAME="<armeiro responsável>"
COMPANY_GUNSMITH_PF_LICENSE=<nº do credenciamento na PF>
COMPANY_PRIVACY_CONTACT="<e-mail ou WhatsApp do canal do titular>"
# WhatsApp de quem libera o acesso (o admin) no aviso de "Pedir acesso" (só números, com DDI e DDD); vazio = sem o link.
# O número aparece para quem abrir "Pedir acesso" na rede da loja.
COMPANY_SUPPORT_WHATSAPP=
COMPANY_LOGO_PATH=images/logo.png
COMPANY_PRIMARY_COLOR=
```

A logo fica fora do Git (D26): copie o arquivo de logo da oficina para `C:\apps\sistema-estoque\public\images\logo.png`. Sem o arquivo, deixe `COMPANY_LOGO_PATH` vazio e aparece só o nome.

`COMPANY_PRIMARY_COLOR` vazia deixa o cinza neutro do visual preto fosco (D24). Uma cor, entre aspas, só tinge o foco, os links, a bolinha da etiqueta "aberta" e a faixa dos PDFs: o botão principal é sempre branco.

Regras de aspas (GERAL-1):
- valor **com espaço** vai entre aspas duplas (`APP_NAME`, `COMPANY_NAME`, `COMPANY_ADDRESS`...), senão o app não sobe (`unexpected whitespace`);
- **caminho com `\`** (`BACKUP_LOG_PATH`) vai **sem aspas** (ou com aspas simples): entre aspas duplas, `\P` e `\l` viram escapes inválidos;
- a cor vai entre aspas, senão o `#` vira comentário;
- a senha, sem aspas se seguir a regra do passo 3.2; se tiver outro caractere especial, entre aspas simples (e sem `'`);
- `APP_KEY` fica vazio: o passo 5 preenche.

**Pronto:** `Select-String -Path C:\apps\sistema-estoque\.env -Pattern '^(APP_ENV|APP_DEBUG|APP_URL|BACKUP_LOG_PATH|LOG_STACK|LOG_LEVEL)='` mostra `production`, `false`, o `<IP-FIXO>`, o caminho sem aspas, `daily` e `warning`, uma linha de cada (a conferência completa é no passo 5).

---

## 5. Dependências, banco e admin (F5-027)

No PowerShell como administrador, num **console interativo** (o seed pede a senha do admin):

```powershell
Set-Location C:\apps\sistema-estoque
composer install --no-dev --optimize-autoloader
php artisan key:generate --force
php artisan migrate --force
php artisan db:seed --force
php artisan optimize
```

- O `composer install` já roda `filament:upgrade`, que publica os assets do Filament.
- O `DatabaseSeeder` chama só `RolesAndPermissionsSeeder` e `AdminUserSeeder` (sem factory: o Faker não vem com `--no-dev`). O admin (nome, e-mail, senha de 12+ caracteres) é **o dono ou quem ele indicar**, e ele mesmo digita a senha.
- `php artisan optimize` **só no cliente** (nunca no desenvolvimento). **Toda mudança no `.env` exige `php artisan optimize` de novo**, senão o Laravel segue com a configuração em cache.

**Pronto:** `php artisan about` mostra `Environment: production`, `Debug Mode: OFF`, `URL: <IP-FIXO>:8080`, `Timezone: America/Sao_Paulo`, `Locale: pt_BR` e `Config: CACHED`; `php artisan migrate:status` mostra todas como `Ran`; `php artisan config:show backup` mostra o `log_path` do `.env`; `php artisan config:show company` mostra todos os dados da oficina preenchidos e `primary_color` vazio (cinza neutro) ou igual à cor combinada.

---

## 6. Conta `svc-estoque` e permissões NTFS (6.3, itens 1 e 2; F5-028)

### 6.1. Conta de serviço

```powershell
New-LocalUser -Name svc-estoque -Password (Read-Host -AsSecureString "Senha da svc-estoque") -PasswordNeverExpires -UserMayNotChangePassword -Description "Conta de servico do Sistema Estoque"
Add-LocalGroupMember -SID S-1-5-32-545 -Member svc-estoque
```

A senha é forte, digitada no prompt e guardada no cofre do dono (será pedida nos passos 7, 10 e 11). `S-1-5-32-545` é o grupo `Usuários` (o SID não depende do idioma do Windows).

**Pronto:** `Get-LocalUser svc-estoque | Select-Object Enabled, PasswordExpires, UserMayChangePassword` mostra `True`, vazio e `False`; `Get-LocalGroupMember -SID S-1-5-32-545 | Select-String svc-estoque` acha a conta; `Get-LocalGroupMember -SID S-1-5-32-544 | Select-String svc-estoque` **não** acha.

### 6.2. Permissões (tabela da 6.3)

`*S-1-5-32-544` = Administradores, `*S-1-5-18` = SYSTEM, `*S-1-5-32-545` = Usuários. Nunca usar "Negar" para `Usuários` (a `svc-estoque` está nesse grupo).

```powershell
# Código: só administradores e SYSTEM; svc-estoque lê e executa, e modifica só storage (bootstrap\cache fica só leitura: F6/F10)
icacls C:\apps /inheritance:r /grant:r "*S-1-5-32-544:(OI)(CI)F" "*S-1-5-18:(OI)(CI)F"
icacls C:\apps\sistema-estoque /grant "svc-estoque:(OI)(CI)RX"
icacls C:\apps\sistema-estoque\storage /grant "svc-estoque:(OI)(CI)M"
# bootstrap\cache: sem Modificar. O administrador roda php artisan e composer, que carregam PHP dali; se a svc-estoque
# (o Apache) escrevesse lá, um invasor dela viraria administrador. Em PC já implantado: icacls C:\apps\sistema-estoque\bootstrap\cache /remove:g svc-estoque

# PHP e Apache: ninguém altera; Usuários (e com ele a svc-estoque) só lê e executa
icacls C:\php84 /inheritance:r /grant:r "*S-1-5-32-544:(OI)(CI)F" "*S-1-5-18:(OI)(CI)F" "*S-1-5-32-545:(OI)(CI)RX"
icacls C:\Apache24 /inheritance:r /grant:r "*S-1-5-32-544:(OI)(CI)F" "*S-1-5-18:(OI)(CI)F" "*S-1-5-32-545:(OI)(CI)RX"
# Logs do Apache (o access.log tem a série do relatório 4, D16): mesma proteção dos dados, sem Usuários
icacls C:\Apache24\logs /inheritance:r /grant:r "*S-1-5-32-544:(OI)(CI)F" "*S-1-5-18:(OI)(CI)F" "svc-estoque:(OI)(CI)M"

# Dados (gnupg, tmp, php-tmp, logs, pgpass.conf): só svc-estoque, administradores e SYSTEM
icacls C:\ProgramData\SistemaEstoque /inheritance:r /grant:r "*S-1-5-32-544:(OI)(CI)F" "*S-1-5-18:(OI)(CI)F" "svc-estoque:(OI)(CI)M"

# Backups (já cifrados): Usuários só atravessa C:\Backups e lê SistemaEstoque (para o Google Drive ou o OneDrive)
icacls C:\Backups /inheritance:r /grant:r "*S-1-5-32-544:(OI)(CI)F" "*S-1-5-18:(OI)(CI)F" "*S-1-5-32-545:RX"
icacls C:\Backups\SistemaEstoque /grant "svc-estoque:(OI)(CI)M" "*S-1-5-32-545:(OI)(CI)R"
```

**Pronto** (conferir a saída de cada `icacls <pasta>`):
- `icacls C:\apps\sistema-estoque\.env`: Administradores e SYSTEM `(F)`, `svc-estoque` `(RX)` herdado, e **nenhum** `Usuários autenticados` nem `Usuários`;
- `icacls C:\apps\sistema-estoque\storage\logs`: `svc-estoque` `(M)`; `icacls C:\apps\sistema-estoque\bootstrap\cache`: `svc-estoque` só `(RX)` herdado, **sem** `(M)` (o serviço não escreve ali em produção: `packages.php` e `services.php` saem do `composer install` e os caches de configuração, rotas e eventos do `php artisan optimize`, ambos rodados pelo administrador; se faltasse um arquivo, o Laravel tentaria gravar e o erro apareceria, sem abrir a pasta);
- `icacls C:\php84` e `icacls C:\Apache24`: sem `Usuários autenticados`; `icacls C:\Apache24\logs`: só Administradores, SYSTEM e `svc-estoque` `(M)`, sem `Usuários`;
- `icacls C:\ProgramData\SistemaEstoque\tmp`: só Administradores, SYSTEM e `svc-estoque`;
- `icacls C:\Backups\SistemaEstoque\diario`: `svc-estoque` `(M)` e `Usuários` `(R)`.

---

## 7. Apache como serviço (6.2, item 6; F5-028, F5-055)

### 7.1. Configuração

```powershell
Copy-Item C:\apps\sistema-estoque\deploy\windows\apache-sistema-estoque.cliente.conf C:\Apache24\conf\extra\sistema-estoque.conf
notepad C:\Apache24\conf\httpd.conf
```

No `httpd.conf`: comentar `Listen 80` (vira `#Listen 80`) e acrescentar no **fim** a linha `Include conf/extra/sistema-estoque.conf`. O modelo já traz `Listen 8080` (todas as interfaces, não `127.0.0.1`), `ServerName`, `mod_rewrite`, `mod_headers` (cabeçalhos `X-Frame-Options`, `X-Content-Type-Options` e `Referrer-Policy`, e sem `X-Powered-By`), o módulo do PHP e o `ErrorLog` em `C:/Apache24/logs`; o `access.log` vem do `CustomLog "logs/access.log" common` que o `httpd.conf` já traz (o modelo não repete a diretiva, que é cumulativa e gravaria cada acesso duas vezes). Não descomentar o `LoadModule rewrite_module` nem o `LoadModule headers_module` do `httpd.conf` (já estão no modelo).

**Pronto:** `C:\Apache24\bin\httpd.exe -t` mostra `Syntax OK`. Depois de subir o serviço (passo 8), `curl.exe -I http://localhost:8080/admin/login` mostra os três cabeçalhos e não mostra `X-Powered-By`.

### 7.2. Serviço com a conta `svc-estoque`

```powershell
C:\Apache24\bin\httpd.exe -k install -n "Apache2.4"
Set-Service Apache2.4 -StartupType Automatic
services.msc
```

Em `services.msc`: Apache2.4 > Propriedades > Fazer logon > **Esta conta**: `.\svc-estoque` e a senha (digitada). Essa tela dá à conta o direito "Fazer logon como serviço" (o Windows 11 Home não tem `secpol.msc`).

Recuperação (F5-055), para os dois serviços:

```powershell
sc.exe failure Apache2.4 reset= 86400 actions= restart/60000/restart/60000/restart/60000
sc.exe failure postgresql-x64-16 reset= 86400 actions= restart/60000/restart/60000/restart/60000
Start-Service Apache2.4
```

**Pronto:**
- `Get-CimInstance Win32_Service -Filter "Name='Apache2.4' or Name='postgresql-x64-16'" | Select-Object Name, StartName, StartMode, State` mostra o Apache com `.\svc-estoque`, os dois `Auto` e `Running`;
- `sc.exe qfailure Apache2.4` e `sc.exe qfailure postgresql-x64-16` mostram `REINICIAR` (`RESTART` no Windows em inglês);
- `(Invoke-WebRequest http://localhost:8080/admin/login -UseBasicParsing).StatusCode` é `200`, e o login do admin funciona no navegador, com o tema carregado; no primeiro acesso o painel pede o cadastro da **verificação em dois passos (2FA)** em app autenticador (D31/D39) — escanear o QR code e guardar os códigos de recuperação no cofre do dono;
- extensões **no Apache**: `Set-Content C:\apps\sistema-estoque\public\info-temp.php '<?php phpinfo();'`, abrir `http://localhost:8080/info-temp.php`, conferir `pdo_pgsql`, `intl`, `mbstring` e `Thread Safety enabled`, e **apagar logo**: `Remove-Item C:\apps\sistema-estoque\public\info-temp.php`;
- `C:\Apache24\logs\error.log` sem erros de permissão ou de DLL;
- `curl.exe -s -o NUL -w "%{http_code}" -X TRACE http://localhost:8080/` mostra `405` (`TraceEnable Off`).

---

## 8. Rede, firewall e HTTPS (F5-058; verificações F5-003 e F5-004)

### 8.1. Firewall e conferência em HTTP

```powershell
Get-NetConnectionProfile | Select-Object InterfaceAlias, NetworkCategory
```

Se a rede da oficina aparecer como `Public`: `Set-NetConnectionProfile -InterfaceAlias "<nome do adaptador>" -NetworkCategory Private`.

```powershell
New-NetFirewallRule -DisplayName "Sistema Estoque 8080" -Direction Inbound -Protocol TCP -LocalPort 8080 -RemoteAddress LocalSubnet -Program "C:\Apache24\bin\httpd.exe" -Profile Private -Action Allow
```

A porta 5432 **não** é liberada.

**Pronto:**
- `Get-NetConnectionProfile` mostra `Private`;
- `Get-NetFirewallProfile | Select-Object Name, Enabled` mostra `True` nos três perfis (com o firewall desligado, a regra abaixo não limita nada);
- `Get-NetFirewallApplicationFilter -Program "C:\Apache24\bin\httpd.exe" | Get-NetFirewallRule | Select-Object DisplayName, Action, Profile, Enabled` mostra só a regra acima (se aparecer uma regra `Block` criada pelo Windows para o `httpd.exe`, apagar);
- de **outro PC** da rede: `http://<IP-FIXO>:8080/admin/login` abre o login, e `Test-NetConnection <IP-FIXO> -Port 5432` dá `TcpTestSucceeded : False`.

### 8.2. HTTPS na rede local

Com o Apache já funcionando em HTTP, ligar HTTPS usando o `mod_ssl` e o `openssl.exe` que já vêm no Apache Lounge, com uma **autoridade certificadora (CA) própria da oficina**.

**Por que porta `8443` (e redirecionamento na `8080`):** evita disputar a `443` com outros programas do Windows e mantém a `8080` só para redirecionar (`301`) quem abrir `http://<IP-FIXO>:8080` para `https://<IP-FIXO>:8443`, em vez de mostrar erro de HTTP em porta SSL.

**1. Criar a CA da oficina (uma única vez, com a chave fora do PC)**

PowerShell como administrador, com o pendrive do cofre do dono em `E:\`:

```powershell
$openssl = 'C:\Apache24\bin\openssl.exe'
$env:OPENSSL_CONF = 'C:\Apache24\conf\openssl.cnf'
$t = (New-Item -ItemType Directory -Force (Join-Path $env:TEMP 'ca-oficina-temp')).FullName

# Chave privada da CA (4096 bits, cifrada com AES-256). O dono digita a senha no prompt (nunca em comando).
& $openssl genrsa -aes256 -out "$t\ca-oficina.key" 4096

# Certificado raiz da CA (10 anos). Pede a mesma senha da chave.
& $openssl req -x509 -new -key "$t\ca-oficina.key" -sha256 -days 3650 `
    -subj "/CN=CA Local - Sistema Estoque" `
    -addext "basicConstraints=critical,CA:TRUE,pathlen:0" `
    -addext "keyUsage=critical,keyCertSign,cRLSign" `
    -out "$t\ca-oficina.crt"

Move-Item "$t\ca-oficina.key" E:\ca-oficina.key
Copy-Item "$t\ca-oficina.crt" E:\ca-oficina.crt
```

- Copiar `E:\ca-oficina.key` e `E:\ca-oficina.crt` também para o **segundo pendrive** (junto da chave de backup do passo 0.3) e guardar a senha da CA no cofre do dono.
- **A chave privada `ca-oficina.key` nunca fica no disco do PC.** Quem tiver essa chave pode emitir certificados aceitos por todos os PCs da oficina.

**2. Gerar a chave e o certificado do servidor (`subjectAltName = IP:<IP-FIXO>`, 825 dias)**

Na mesma sessão do PowerShell (com `$openssl`, `$env:OPENSSL_CONF`, `$t` e o pendrive em `E:\`; trocar `<IP-FIXO>` pelo IP reservado no passo 1.3):

```powershell
$ip = '<IP-FIXO>'
$sslDir = 'C:\ProgramData\SistemaEstoque\ssl'
New-Item -ItemType Directory -Force $sslDir | Out-Null
# Restringe a pasta antes de a chave nascer, para nenhum outro usuário do PC chegar a lê-la (o item 3 confere).
icacls $sslDir /inheritance:r /grant:r "*S-1-5-32-544:(OI)(CI)F" "*S-1-5-18:(OI)(CI)F" "svc-estoque:(OI)(CI)R" | Out-Null

# Chave do servidor sem senha para o serviço Apache2.4 subir no boot sem intervenção; a proteção é o NTFS abaixo.
& $openssl genrsa -out "$sslDir\servidor.key" 2048
& $openssl req -new -key "$sslDir\servidor.key" -subj "/CN=$ip" -out "$t\servidor.csr"

@"
authorityKeyIdentifier=keyid,issuer
basicConstraints=CA:FALSE
keyUsage=digitalSignature,keyEncipherment
extendedKeyUsage=serverAuth
subjectAltName=IP:$ip
"@ | Set-Content -Path "$t\servidor.ext" -Encoding Ascii

# Assina o certificado do servidor com a CA do pendrive (pede a senha da CA).
& $openssl x509 -req -in "$t\servidor.csr" `
    -CA E:\ca-oficina.crt -CAkey E:\ca-oficina.key -CAcreateserial -CAserial "$t\ca-oficina.srl" `
    -out "$sslDir\servidor.crt" -days 825 -sha256 -extfile "$t\servidor.ext"

Remove-Item -Recurse -Force $t
Remove-Item Env:OPENSSL_CONF
```

- Anotar a data de vencimento do certificado do servidor (825 dias) na Rotina (passo 17) e **retirar o pendrive** com `ca-oficina.key` ao terminar.
- O certificado fica em `C:\ProgramData\SistemaEstoque\ssl\` (fora de `C:\Apache24`), então sobrevive às atualizações do Apache (passo 17).

**Pronto (certificados):**
- `Test-Path (Join-Path $env:TEMP 'ca-oficina-temp')` devolve `False`;
- `Get-ChildItem C:\ProgramData\SistemaEstoque\ssl | Select-Object Name` mostra só `servidor.crt` e `servidor.key` (nenhum `ca-oficina.key`);
- `& C:\Apache24\bin\openssl.exe x509 -in C:\ProgramData\SistemaEstoque\ssl\servidor.crt -noout -dates -ext subjectAltName` mostra `IP Address:<IP-FIXO>` e validade de 825 dias.

**3. Permissões NTFS da chave do servidor**

Só administradores, SYSTEM e `svc-estoque` (somente leitura) acessam `C:\ProgramData\SistemaEstoque\ssl`:

```powershell
icacls C:\ProgramData\SistemaEstoque\ssl /inheritance:r /grant:r "*S-1-5-32-544:(OI)(CI)F" "*S-1-5-18:(OI)(CI)F" "svc-estoque:(OI)(CI)R"
```

**Pronto (permissões):** `icacls C:\ProgramData\SistemaEstoque\ssl\servidor.key` mostra só Administradores `(F)`, SYSTEM `(F)` e `svc-estoque` `(R)`, sem `Usuários` nem `Usuários autenticados`.

**4. Ativar no Apache, `.env` e firewall**

- Em `notepad C:\Apache24\conf\extra\sistema-estoque.conf`: descomentar o bloco `HTTPS na rede local` (módulos `ssl_module` e `socache_shmcb_module`, `Listen 8443`, `SSLSessionCache`, `<VirtualHost *:8080>` e `<VirtualHost *:8443>`) e trocar `<IP-FIXO>` pelo IP real.
- Em `notepad C:\apps\sistema-estoque\.env`: atualizar `APP_URL` e ligar o cookie seguro:

```dotenv
APP_URL=https://<IP-FIXO>:8443
SESSION_SECURE_COOKIE=true
```

- Recriar o cache do Laravel, conferir a sintaxe do Apache, liberar a porta `8443` e reiniciar o serviço:

```powershell
Set-Location C:\apps\sistema-estoque
php artisan optimize
C:\Apache24\bin\httpd.exe -t
New-NetFirewallRule -DisplayName "Sistema Estoque 8443" -Direction Inbound -Protocol TCP -LocalPort 8443 -RemoteAddress LocalSubnet -Program "C:\Apache24\bin\httpd.exe" -Profile Private -Action Allow
Restart-Service Apache2.4
```

- A regra da porta `8080` (passo 8.1) continua ativa só para o redirecionamento `http://...:8080` → `https://...:8443` (se preferir bloquear HTTP de vez, remover a regra `Sistema Estoque 8080`).

**5. Instalar a CA como raiz confiável em cada PC que usa o sistema (inclusive no servidor)**

**Atenção:** copiar para os PCs **somente o certificado público `ca-oficina.crt`** — nunca a chave privada `ca-oficina.key`.

Em cada PC Windows (PowerShell como administrador):

```powershell
Import-Certificate -FilePath E:\ca-oficina.crt -CertStoreLocation Cert:\LocalMachine\Root
```

(Equivalente: `certutil.exe -addstore -f Root E:\ca-oficina.crt`.) Chrome e Edge confiam automaticamente no repositório do Windows; se algum PC usar Firefox, abrir `about:config` e definir `security.enterprise_roots.enabled` como `true` (ou importar `ca-oficina.crt` em Configurações > Privacidade e Segurança > Certificados > Autoridades).

**Pronto (HTTPS funcionando):**
- `php artisan about` mostra `URL: https://<IP-FIXO>:8443` e `Config: CACHED`;
- `curl.exe -I https://<IP-FIXO>:8443/admin/login` (no servidor e em outro PC com a CA instalada; se o Windows reclamar de revogação por não haver CRL interna, acrescentar `--ssl-no-revoke`) devolve `HTTP/1.1 200 OK` sem erro de certificado, com `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: same-origin` e sem `X-Powered-By`;
- `curl.exe -I http://<IP-FIXO>:8080/admin/login` devolve `301 Moved Permanently` para `https://<IP-FIXO>:8443/admin/login`;
- no navegador (Chrome ou Edge) de **outro PC** da rede, abrir `https://<IP-FIXO>:8443/admin/login`: cadeado válido, **sem aviso de certificado**, e login funcionando.

**6. Renovar o certificado do servidor antes de vencer**

Uns 30 dias antes do vencimento (825 dias), **não** é preciso recriar a CA nem reinstalar `ca-oficina.crt` nos PCs (a CA vale 10 anos). No servidor (PowerShell como administrador), plugar o pendrive do cofre (`E:\ca-oficina.key` e `E:\ca-oficina.crt`), definir `$openssl`, `$env:OPENSSL_CONF` e `$t` (três primeiras linhas do item 1) e repetir os comandos do item 2 acima (gerando novos `servidor.key` e `servidor.crt` com mais 825 dias e o mesmo `<IP-FIXO>` no SAN), reaplicar o `icacls` do item 3, rodar `Restart-Service Apache2.4`, retirar o pendrive e anotar a nova data de vencimento no passo 17.

**Pronto (renovação):** `& C:\Apache24\bin\openssl.exe x509 -in C:\ProgramData\SistemaEstoque\ssl\servidor.crt -noout -dates` mostra a nova validade, e `curl.exe -I https://<IP-FIXO>:8443/admin/login` responde `200 OK` sem erro.

---

## 9. Contas de uso diário (F5-059)

Quem usa o PC no balcão entra numa conta **Padrão**. A conta administradora fica só para manutenção, com senha no cofre do dono.

```powershell
New-LocalUser -Name balcao -FullName "Balcao" -Password (Read-Host -AsSecureString "Senha da conta do balcao") -PasswordNeverExpires
Add-LocalGroupMember -SID S-1-5-32-545 -Member balcao
```

(Se o cliente preferir conta Microsoft no balcão, criar por Configurações > Contas > Outros usuários e manter como Padrão.) Na conta do balcão: senha do Windows e bloqueio de tela (Configurações > Contas > Opções de entrada > "Se você estiver ausente": quando o PC despertar; e Personalização > Tela de bloqueio > Proteção de tela: escolher **(Em branco)**, 10 minutos, e marcar a caixa "exibir tela de logon", que fica desabilitada enquanto a proteção for "(Nenhum)". Como o passo 13.1 tira a suspensão, é essa proteção que bloqueia a tela.) O `-PasswordNeverExpires` evita que o Windows force a troca de senha em 42 dias.

**Pronto:** `Get-LocalGroupMember -SID S-1-5-32-544` **não** lista a conta do balcão; `Get-LocalUser balcao | Select-Object PasswordExpires` mostra vazio; entrando nela, `Get-Content C:\apps\sistema-estoque\.env` e `Get-ChildItem C:\ProgramData\SistemaEstoque` dão "Acesso negado", e `Get-ChildItem C:\Backups\SistemaEstoque\diario` funciona.

---

## 10. Backup: chave, `pgpass.conf` e tarefa

### 10.1. Chave pública no keyring do servidor (F5-032)

O administrador **nunca roda `gpg` dentro de `C:\ProgramData\SistemaEstoque\gnupg`**: a `svc-estoque` escreve ali, e um `gpg.conf`, `common.conf` ou `gpg-agent.conf` plantado pode nomear programas que o `gpg` executaria como administrador. A importação é feita numa pasta só do administrador, e só os dois arquivos de dados são copiados:

```powershell
$h = Join-Path $env:TEMP 'gnupg-importar'   # %TEMP% do administrador
New-Item -ItemType Directory -Force $h, C:\ProgramData\SistemaEstoque\gnupg | Out-Null
& 'C:\Program Files\GnuPG\bin\gpg.exe' --homedir $h --import E:\chave-backup-publica.asc
& 'C:\Program Files\GnuPG\bin\gpgconf.exe' --homedir $h --kill all
Copy-Item $h\pubring.kbx, $h\trustdb.gpg C:\ProgramData\SistemaEstoque\gnupg
Remove-Item -Recurse -Force $h
```

O `--kill all` (na pasta do administrador) não deixa processos e travas do gpg. Se `pubring.kbx` não existir em `$h` (Gpg4win com `keyboxd`), não copiar nada à mão: pedir ao dono para rodar a importação como `svc-estoque` (`runas`, ou uma tarefa única do Agendador), sem `gpg` do administrador na pasta.

**Pronto (F5-006):** conferir **sem rodar `gpg` na pasta do serviço**: `Get-ChildItem C:\ProgramData\SistemaEstoque\gnupg -Force -Filter *.conf` volta **vazio** (um `.conf` ali é suspeito: apagar e investigar); `(Get-ChildItem C:\ProgramData\SistemaEstoque\gnupg\private-keys-v1.d -File -ErrorAction SilentlyContinue).Count` é `0` (nenhuma chave privada); e, numa cópia só dos dois arquivos de dados: `$h = Join-Path $env:TEMP 'gnupg-conferir'; New-Item -ItemType Directory -Force $h | Out-Null; Copy-Item C:\ProgramData\SistemaEstoque\gnupg\pubring.kbx, C:\ProgramData\SistemaEstoque\gnupg\trustdb.gpg $h; & 'C:\Program Files\GnuPG\bin\gpg.exe' --homedir $h --list-keys` mostra a `<IMPRESSAO-DIGITAL>` e `... --list-secret-keys` volta **vazio**; depois `gpgconf.exe --homedir $h --kill all` e `Remove-Item -Recurse -Force $h`.

### 10.2. `pgpass.conf` (F5-033)

```powershell
notepad C:\ProgramData\SistemaEstoque\pgpass.conf
```

Uma linha só (o Bloco de Notas do Windows 11 salva em UTF-8 **sem BOM**):

```text
127.0.0.1:5432:estoque:estoque_user:<senha do estoque_user>
```

Se a senha tiver `:` ou `\`, escrever `\:` e `\\` (a `libpq` exige o escape). O arquivo herda as permissões fechadas da pasta; a `libpq` no Windows não confere permissões, quem protege é o NTFS.

**Pronto:**
- `[IO.File]::ReadAllBytes('C:\ProgramData\SistemaEstoque\pgpass.conf')[0..2]` **não** é `239 187 191` (BOM);
- `$env:PGPASSFILE = 'C:\ProgramData\SistemaEstoque\pgpass.conf'; & 'C:\Program Files\PostgreSQL\16\bin\psql.exe' -w -h 127.0.0.1 -U estoque_user -d estoque -c "SELECT 1"; Remove-Item Env:PGPASSFILE` devolve `1` **sem pedir senha** (`-w` falha em vez de pedir);
- `icacls C:\ProgramData\SistemaEstoque\pgpass.conf` mostra só Administradores, SYSTEM e `svc-estoque`.

### 10.3. Histórico do Agendador

```powershell
wevtutil set-log Microsoft-Windows-TaskScheduler/Operational /enabled:true
```

**Pronto:** `wevtutil get-log Microsoft-Windows-TaskScheduler/Operational | Select-String enabled` mostra `true`.

### 10.4. Tarefa `SistemaEstoque - backup` (F5-037, F5-048 a F5-052)

`scripts\backup-db.ps1` (Windows PowerShell 5.1, UTF-8 com BOM) tem `param()` com o padrão do cliente: `$PgBin`, `$GpgExe` (o executável `gpg.exe`), `$GpgHome` (vazio: `$Dados\gnupg`), `$Dados` (`C:\ProgramData\SistemaEstoque`), `$Backups` (`C:\Backups\SistemaEstoque`), `$App` (`C:\apps\sistema-estoque`), `$Destinatario` e `$OneDrive` (opcional). No cliente só se passa `-Destinatario` (e `-OneDrive`, se for o caso, passo 12); `$Agora` é só para o teste da retenção e nunca vai na tarefa.

```powershell
$cred = Get-Credential -UserName "$env:COMPUTERNAME\svc-estoque" -Message "Senha da conta svc-estoque"
$cfg = New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 30) -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -StartWhenAvailable
$gat = @((New-ScheduledTaskTrigger -Daily -At '12:30'), (New-ScheduledTaskTrigger -Daily -At '17:45'))
$acao = New-ScheduledTaskAction -Execute 'powershell.exe' -Argument '-NoProfile -ExecutionPolicy Bypass -File C:\apps\sistema-estoque\scripts\backup-db.ps1 -Destinatario <IMPRESSAO-DIGITAL>'
Register-ScheduledTask -TaskName 'SistemaEstoque - backup' -Action $acao -Trigger $gat -Settings $cfg -User $cred.UserName -Password $cred.GetNetworkCredential().Password -RunLevel Limited
Remove-Variable cred
```

- A senha é digitada na janela do `Get-Credential`; registrar a tarefa com senha armazenada dá à conta o direito "Fazer logon como trabalho em lotes" e faz a tarefa rodar **com ou sem login** (sem "Não armazenar senha").
- Sem "Iniciar em" (F5-052): o script usa só caminhos completos.
- Equivalente pela tela (`taskschd.msc`), se preferir: as opções da 6.3, item 4.

Primeira execução **pelo Agendador** (nunca rodar o script como administrador: deixa travas do gpg no keyring):

```powershell
Start-ScheduledTask -TaskName 'SistemaEstoque - backup'
```

**Pronto** (esperar 1 a 2 minutos):
- `Get-ScheduledTaskInfo -TaskName 'SistemaEstoque - backup' | Select-Object LastRunTime, LastTaskResult, NextRunTime` mostra o horário de agora, `0` e o próximo 12:30 ou 17:45;
- `Get-Content C:\ProgramData\SistemaEstoque\logs\backup.log -Tail 1` mostra `<data-hora> OK estoque_AAAA-MM-DD_HHMM.tar.gpg`;
- o arquivo está em `C:\Backups\SistemaEstoque\diario\`, e `Get-ChildItem C:\ProgramData\SistemaEstoque\tmp` volta vazio (nada em claro);
- `(Get-ScheduledTask 'SistemaEstoque - backup').Settings | Select-Object MultipleInstances, ExecutionTimeLimit, DisallowStartIfOnBatteries, StopIfGoingOnBatteries, StartWhenAvailable` mostra `IgnoreNew`, `PT30M`, `False`, `False`, `True`;
- no painel, como `admin`, o widget de backup mostra "Último backup: dd/mm/aaaa hh:mm".

---

## 11. Tarefa do `schedule` e exportação (F5-037, F5-043 a F5-047, F5-053)

```powershell
$cred = Get-Credential -UserName "$env:COMPUTERNAME\svc-estoque" -Message "Senha da conta svc-estoque"
$cfg = New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 5) -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries
$gat = New-ScheduledTaskTrigger -AtStartup
$gat.Repetition = (New-ScheduledTaskTrigger -Once -At (Get-Date) -RepetitionInterval (New-TimeSpan -Minutes 1)).Repetition
$acao = New-ScheduledTaskAction -Execute 'C:\php84\php.exe' -Argument 'C:\apps\sistema-estoque\artisan schedule:run' -WorkingDirectory 'C:\apps\sistema-estoque'
Register-ScheduledTask -TaskName 'SistemaEstoque - schedule' -Action $acao -Trigger $gat -Settings $cfg -User $cred.UserName -Password $cred.GetNetworkCredential().Password -RunLevel Limited
Remove-Variable cred
```

O Laravel dispara o `firearms:reconcile` todo dia às 12:00 a partir desta tarefa.

**Pronto (antes de reiniciar):** `(Get-ScheduledTask 'SistemaEstoque - schedule').Triggers[0].Repetition | Select-Object Interval, Duration` mostra `PT1M` e `Duration` **vazio** (por tempo indeterminado). Se aparecer uma duração, corrigir em `taskschd.msc` (gatilho > "por: Indefinidamente").

### 11.1. Exportar o XML das duas tarefas (F5-053)

```powershell
(Export-ScheduledTask -TaskName 'SistemaEstoque - schedule') -replace 'encoding="UTF-16"', 'encoding="UTF-8"' | Out-File -Encoding UTF8 E:\tarefa-schedule.cliente.xml
(Export-ScheduledTask -TaskName 'SistemaEstoque - backup') -replace 'encoding="UTF-16"', 'encoding="UTF-8"' | Out-File -Encoding UTF8 E:\tarefa-backup.cliente.xml
```

O `-replace` acerta a declaração: o arquivo é gravado em UTF-8, e um XML que se declara UTF-16 não abre nem importa. O XML não tem senha (só a conta). **No PC de desenvolvimento**, copiar os dois para `deploy/windows/`, trocar o nome do PC, o SID da conta, o `<Author>` (conta do administrador, que pode ter nome ou e-mail do cliente), a impressão digital e qualquer caminho de perfil por marcadores (`<PC>`, `svc-estoque`, `<PC>\<ADMIN>`, `<IMPRESSAO-DIGITAL>`, `<pasta-OneDrive>`) e reler o XML inteiro antes do commit, porque o repositório é público, e fazer commit numa branch. **Nunca commitar no cliente.**

### 11.2. Reiniciar o Windows

O gatilho "Ao iniciar o sistema" só passa a valer depois de um reinício.

**Pronto:** depois do reinício, **sem ninguém logar** (testar de outro PC que `https://<IP-FIXO>:8443/admin/login` abre sem aviso de certificado, F5-003); depois, logado como administrador, `Get-ScheduledTaskInfo -TaskName 'SistemaEstoque - schedule' | Select-Object LastRunTime, LastTaskResult, NextRunTime` mostra `0` e a próxima execução no máximo 1 minuto à frente.

---

## 12. Nuvem e cópia offline (F5-034, F5-035)

A nuvem só recebe arquivos **já cifrados**, e os dois clientes de sincronização só enviam com a **conta do balcão logada** (o backup é gerado sem login e sobe quando o expediente abre a sessão; envio sem login exigiria `rclone`, fora da v1).

**Google Drive para computador** (na conta do balcão): Preferências > Meu computador > Adicionar pasta > `C:\Backups\SistemaEstoque`, "Sincronizar com o Google Drive". O Drive guarda versões dos arquivos.

**OneDrive** (na conta do balcão, entrando com a conta Microsoft do dono): ele só sincroniza a própria pasta. Como administrador:

```powershell
New-Item -ItemType Directory "C:\Users\balcao\OneDrive\Backups-SistemaEstoque"
icacls "C:\Users\balcao\OneDrive\Backups-SistemaEstoque" /grant "svc-estoque:(OI)(CI)M"
```

**Preferir o Google Drive** (acima), que lê direto `C:\Backups\SistemaEstoque` e não precisa de espelho. O OneDrive fica dentro do perfil do `balcao`, que pode trocar a pasta por uma junction; o script recusa destino que seja (ou esteja dentro de) link e usa `/XJ`, mas sobra uma janela entre a conferência e a cópia. Se o OneDrive for mesmo necessário, o ideal é o cliente aceitar a pasta dele **fora do perfil** do `balcao` (escolhida ao configurar o OneDrive, com `icacls` só para o `balcao` e a `svc-estoque`); nesse caso, usar essa pasta no `-OneDrive` em vez de `C:\Users\balcao\OneDrive\...`. Se o script recusar o destino por um link legítimo, o erro aparece no `backup.log`.

e acrescentar `-OneDrive "C:\Users\balcao\OneDrive\Backups-SistemaEstoque"` aos argumentos da tarefa de backup (`taskschd.msc` > `SistemaEstoque - backup` > Ações > Editar; a senha da `svc-estoque` é pedida ao salvar). O script espelha a pasta de backups lá **depois da retenção** (`robocopy /MIR /XJ`), para a retenção valer também na nuvem. Exportar de novo o XML (11.1). Logo depois de salvar, testar: `Start-ScheduledTask -TaskName 'SistemaEstoque - backup'`.

**Pronto:** `LastTaskResult` `0` e linha `OK` nova no `backup.log` (como no passo 10.4); o `.tar.gpg` está em `C:\Users\balcao\OneDrive\Backups-SistemaEstoque` (no OneDrive) e, com a conta do balcão logada, aparece no site do Google Drive ou do OneDrive, e na pasta da nuvem só existem arquivos `.tar.gpg`.

**Cópia 3, offline (F5-035):** combinar com o dono uma cópia semanal ou mensal para um HD externo guardado desligado (HD em `F:\`, como administrador):

```powershell
robocopy C:\Backups\SistemaEstoque F:\SistemaEstoque /E /R:2 /W:5
```

**Pronto:** `$LASTEXITCODE` menor que 8, e `Get-ChildItem F:\SistemaEstoque -Recurse -Filter *.tar.gpg` lista os backups. Anotar a data da primeira cópia.

---

## 13. Energia, Windows Update e criptografia

### 13.1. Energia sem suspensão nem hibernação (F5-056)

```powershell
powercfg /change standby-timeout-ac 0
powercfg /change hibernate-timeout-ac 0
powercfg /hibernate off
```

O `/hibernate off` também desliga a **Inicialização rápida**, que transformaria "desligar" em hibernar e impediria o gatilho "Ao iniciar o sistema" do `schedule` de disparar no dia seguinte.

**Pronto:** `powercfg /a` diz que a hibernação e a Inicialização rápida **não estão disponíveis**; `powercfg /q SCHEME_CURRENT SUB_SLEEP STANDBYIDLE` mostra `Índice de Configurações de Correntes Alternadas Atuais: 0x00000000` (`Current AC Power Setting Index` no Windows em inglês).

### 13.2. Windows Update

Configurações > Windows Update > Opções avançadas > **Horário ativo**: manual, cobrindo o expediente.

**Pronto:** a tela mostra o horário combinado.

### 13.3. Criptografia do dispositivo (F5-060)

Configurações > Privacidade e segurança > **Criptografia do dispositivo** > Ativar (só aparece se o hardware suportar). A chave de recuperação vai para a conta Microsoft de quem ativou: ativar logado com a conta Microsoft do **dono**.

**Pronto:** `manage-bde -status C:` mostra a proteção ativada; `manage-bde -protectors -get C: -Type RecoveryPassword` mostra um ID que é o mesmo listado em account.microsoft.com/devices/recoverykey, e a chave também está anotada no cofre do dono. Sem ela, troca de placa-mãe ou de TPM tranca o disco.

**Se o hardware não suportar:** o cliente aceita o risco "PC roubado" por escrito. O termo assinado fica arquivado com o cliente, **fora do Git**; em `docs/lgpd.md` (pelo PC de desenvolvimento, com commit) entra só o registro impessoal "risco aceito pelo cliente em DD/MM/AAAA", sem nome, CNPJ nem identificação da oficina (o repositório é público).

### 13.4. Wi-Fi de visitantes (F5-061)

Conferir com o cliente que o Wi-Fi de visitantes está isolado da rede dos PCs (ou não existe). Mesmo com HTTPS ligado (passo 8.2), visitantes não devem alcançar o servidor na rede local.

**Pronto:** um celular no Wi-Fi de visitantes **não** abre `https://<IP-FIXO>:8443` nem `http://<IP-FIXO>:8080`.

---

## 14. Usuários do sistema e armas na bancada

### 14.1. Um login por pessoa (F5-029)

No painel, como `admin`: **Usuários > Novo usuário**, um para cada pessoa, com o papel combinado (`admin`, `operator` ou `viewer`). Login individual, nunca compartilhado (o DPA-BASE também exige). A própria pessoa digita a senha (mínimo 12 caracteres, D31). No primeiro acesso, o sistema exige o cadastro da **verificação em dois passos (2FA)** em app autenticador — inclusive para abrir termos e relatórios (D31/D39) — e gera códigos de recuperação que a pessoa deve guardar em local seguro. Se alguém perder o celular e os códigos, o `admin` usa **"Desligar verificação em dois passos"** na ficha do usuário.

Quem usar o **"Não tem login? Faça aqui"** do login chega em Usuários como conta **desativada e sem papel** (D22): o admin confirma a pessoa, marca "Ativo", escolhe o papel e define a senha. Não há "Esqueci a senha" (D23): quem esquecer pede ao admin, que troca a senha em Usuários.

**Pronto:** cada pessoa entra com o próprio login (o mascaramento do `viewer` se confere no passo 14.2, quando já há dados).

### 14.2. Armas que já estão na bancada (F5-063, decisão 10)

Para cada arma: **Registrar entrada** normal, com "**Em custódia desde DD/MM/AAAA.**" no começo do serviço solicitado (a data de entrada no sistema é sempre a de hoje). Nas que a oficina **já lançou no DPA-BASE** antes da implantação, abrir a OS e marcar **"Lançado no DPA-BASE (entrada)"** (com o protocolo, se houver), senão o operador lança de novo.

**Pronto:** o relatório 1 ("Armas presentes agora") tem o mesmo número de armas que a bancada; o widget de pendências do DPA-BASE lista só as que ainda não foram lançadas na PF; se houver `viewer`, ele entra e vê CPF e série mascarados nessas armas e donos.

### 14.3. Memória do livro em PDF (QA, 09/12/2026)

O livro em PDF é montado inteiro na memória. No teste, 31 dias com 300 movimentos levaram 3,9 s e uns 84 MB a mais no pico; o `memory_limit` padrão do `php.ini-production` é 128M.

1. Perguntar ao dono quantas armas entram e saem num mês cheio. Cada arma conta 2 movimentos (entrada e saída).
2. Em **Relatórios**, gerar o livro em PDF do período mais longo que já tenha movimento (até 31 dias).
3. Se o mês cheio passar de **300 movimentos**, ou se o PDF do passo 2 der página branca ou erro: no PowerShell **como administrador**, no `C:\php84\php.ini`, trocar a linha por `memory_limit = 256M`, reiniciar o serviço do Apache (`Restart-Service Apache2.4`) e gerar o PDF de novo.
4. Na primeira virada de mês com o volume real, gerar o livro do mês inteiro e repetir o passo 3 se falhar.

**Pronto:** o livro em PDF de 31 dias abre sem erro; o valor do `memory_limit` usado fica anotado em `docs/atualizacoes.md` (passo 17), junto com a data da implantação.

---

## 15. Ensaio de restauração e falha provocada

### 15.1. Primeiro teste de restauração, com o dono (F5-008)

`scripts\restore-test.ps1` (5.1, UTF-8 com BOM) tem `param()` com o padrão do cliente. Só `-Arquivo` (o backup) é obrigatório; `-ChavePrivada` tem o padrão `E:\chave-backup-privada.asc`, e os demais também: `-PgBin` (pasta `bin` do PostgreSQL), `-GpgBin` (a **pasta** `C:\Program Files\GnuPG\bin`, não o `gpg.exe` como no `-GpgExe` do `backup-db.ps1`), `-Php`, `-App`, `-PgUser postgres` (só `createdb`/`dropdb`), `-DonoBanco estoque_user` (o `pg_restore` e a contagem rodam como ele, nunca como `postgres`, porque o pacote é cifrado só com a chave pública e a `svc-estoque` pode gerar um pacote falso; **a senha do `postgres` e a do `estoque_user` são digitadas no prompt do PostgreSQL, nunca em comando nem em `pgpass.conf`**; a do `postgres` é pedida 3 vezes (`dropdb`, `createdb` e `dropdb` final) e a do `estoque_user` 2 vezes (`pg_restore` e `psql`)), `-Porta 5432`, `-Banco estoque_teste_restore`, `-Temp`. Ele limpa no início as sobras de testes anteriores (pastas `%TEMP%\restore-estoque-*` e o banco `estoque_teste_restore`), trabalha numa pasta temporária `restore-estoque-<aleatório>`, fora da pasta sincronizada, com keyring descartável, antes de extrair, lista o `tar` e recusa o pacote com link, dispositivo, caminho absoluto ou com `..`, confere o código de saída de cada programa e, num `finally`, apaga o banco de teste, mata o gpg e remove a pasta (a chave privada e o dump em claro nunca ficam no disco).

O último backup tem de ter as armas do passo 14.2 (o do passo 10.4 foi feito com o banco vazio). Primeiro, um backup novo **pelo Agendador**, esperando `LastTaskResult` `0` e uma linha `OK` **desta** execução no `backup.log` (como no passo 10.4):

```powershell
Start-ScheduledTask -TaskName 'SistemaEstoque - backup'
```

Depois, com o pendrive da chave privada em `E:\`, PowerShell como administrador:

```powershell
$ultimo = (Get-ChildItem C:\Backups\SistemaEstoque\diario\*.tar.gpg | Sort-Object LastWriteTime | Select-Object -Last 1).FullName
powershell.exe -NoProfile -ExecutionPolicy Bypass -File C:\apps\sistema-estoque\scripts\restore-test.ps1 -Arquivo $ultimo -ChavePrivada E:\chave-backup-privada.asc
```

O dono digita a senha da chave privada (pinentry) e a do `postgres` e a do `estoque_user` quando pedidas (a do `postgres` 3 vezes, a do `estoque_user` 2 vezes; digite com calma, QA E4). Depois, **retirar o pendrive** e guardá-lo no cofre.

Este primeiro ensaio é obrigatório antes de confiar nos backups: prova que a privada exportada no passo 0.3 decifra de verdade.

**Pronto:** o script termina com código 0, mostra a contagem de `owners`, `firearms`, `service_orders` e `firearm_movements` igual à do banco de produção e a conciliação **sem divergências**; `Get-ChildItem $env:TEMP -Directory -Filter 'restore-estoque*'` volta vazio; `& 'C:\Program Files\PostgreSQL\16\bin\psql.exe' -h 127.0.0.1 -U postgres -l` não lista `estoque_teste_restore`.

**Restauração de verdade** (incidente ou perda do banco), dois passos a mais:
- **Antes**, em caso de incidente: copiar `C:\apps\sistema-estoque\storage\logs`, o `C:\Apache24\logs\access.log` e uma cópia do banco atual para um pendrive, como prova (`docs/lgpd.md`, Incidente). Restaurar apaga o rastro.
- **Depois:** reaplicar os apagamentos de contato do registro de pedidos dos titulares, que fica fora do sistema (`docs/lgpd.md`, Direitos do titular).

### 15.2. Falha de backup provocada (F5-009)

Com o banco parado o painel não abre (sessão e cache ficam no PostgreSQL), então são três etapas:

1. Provocar a falha e esperar a tarefa terminar:

   ```powershell
   Stop-Service postgresql-x64-16
   Start-ScheduledTask -TaskName 'SistemaEstoque - backup'
   ```

   Conferir: `Get-Content C:\ProgramData\SistemaEstoque\logs\backup.log -Tail 1` mostra uma linha `ERRO` e `LastTaskResult` é `1`.
2. Religar só o banco (`Start-Service postgresql-x64-16`), **sem** rodar o backup, e abrir o painel como `admin`: o widget **acende** (a última linha do log continua `ERRO`).
3. Voltar ao normal: `Start-ScheduledTask -TaskName 'SistemaEstoque - backup'`, esperar terminar e recarregar o painel.

**Pronto:** a etapa 1 deixou `ERRO` e `LastTaskResult` `1`; na etapa 2 o widget acendeu; depois da etapa 3, a última linha é `OK`, `LastTaskResult` é `0` e o widget volta a mostrar "Último backup".

---

## 16. Cartaz e treinamento (F5-064, F5-065)

- Imprimir o cartaz de `docs/cartaz-privacidade.md`, com os marcadores trocados pelos dados da oficina (o canal é o mesmo de `COMPANY_PRIVACY_CONTACT`), e fixar no balcão.
- Treinar cada pessoa pelo roteiro de `docs/treinamento.md` (entrada, entrega, estorno, DPA-BASE, relatórios e o que o `viewer` vê), no próprio sistema.

**Nada de OS de teste no banco de produção:** o livro da PF é imutável e o estorno não apaga nada (estornar uma entrega reabre a OS, e a arma fictícia passaria a constar como presente). A prática é feita nas operações reais: as entradas das armas da bancada (passo 14.2) e as próximas entradas e entregas do balcão, cada operador acompanhado. O estorno é explicado ao `admin` na tela, sem executar; só se usa quando houver um registro errado de verdade.

**Pronto:** cartaz visível no balcão; cada operador fez ao menos uma entrada real acompanhado (e uma entrega, na primeira que aparecer); o `admin` sabe onde ficam **Estornar**, **Estornar e Duplicar** e **Apagar contato**, e quando usar cada um.

---

## 17. Rotina depois da implantação

Resumo; o detalhe está na arquitetura 6.4 e 6.5.

- **Todo mês:** teste de restauração (passo 15.1) e conferência de versões novas de PHP, Apache e PostgreSQL (RT-002). Cópia para o HD externo na frequência combinada (passo 12).
- **Certificado HTTPS do servidor:** renovar uns 30 dias antes do vencimento de 825 dias anotado no passo 8.2 (item 6 daquele passo), usando `ca-oficina.key` do pendrive do cofre. Os PCs não precisam reinstalar `ca-oficina.crt`.
- **Chave de backup:** renovar uns 2 meses antes do vencimento anotado no passo 0.3, no PC de desenvolvimento, como no passo 0.3 (pasta `sistema-estoque`, PowerShell comum, pendrive do cofre em `E:\`; o pinentry pede a senha da chave):

  ```powershell
  $gpg = (Resolve-Path ..\ambiente\GnuPG\bin\gpg.exe).Path
  $h = (New-Item -ItemType Directory ..\ambiente\dados\chave-backup-temp).FullName
  & $gpg --homedir $h --import E:\chave-backup-privada.asc
  & $gpg --homedir $h --quick-set-expire <IMPRESSAO-DIGITAL> 3y
  & $gpg --homedir $h --quick-set-expire <IMPRESSAO-DIGITAL> 3y '*'
  & $gpg --homedir $h --armor --output E:\chave-backup-publica.asc --export <IMPRESSAO-DIGITAL>
  & $gpg --homedir $h --armor --output E:\chave-backup-privada.asc --export-secret-keys <IMPRESSAO-DIGITAL>
  & (Join-Path (Split-Path $gpg) 'gpgconf.exe') --homedir $h --kill all
  Remove-Item -Recurse -Force $h
  ```

  Repetir o `--export-secret-keys` para o pendrive offline (antes do `--kill all`), reimportar a pública no servidor (passo 10.1) e anotar o novo vencimento. A impressão digital não muda. **Pronto:** `Test-Path ..\ambiente\dados\chave-backup-temp` é `False`.

**Antes de qualquer atualização (RT-016 a RT-018):**
1. Backup **pelo Agendador** (`Start-ScheduledTask -TaskName 'SistemaEstoque - backup'`); esperar `LastTaskResult` `0` e conferir que o horário e a linha `OK` no `backup.log` são **desta** execução.
2. `Disable-ScheduledTask -TaskName 'SistemaEstoque - schedule'` e `Disable-ScheduledTask -TaskName 'SistemaEstoque - backup'`.
3. `Stop-Service Apache2.4`.

**Atualizar:**

| O quê | Como | Atenção |
|---|---|---|
| Código (Laravel e pacotes, RT-033, D18) | `composer update` só no desenvolvimento, com os testes passando e publicado na `main`. No cliente: `git -C C:\apps\sistema-estoque pull --ff-only`, depois, em `C:\apps\sistema-estoque`, `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force` e `php artisan optimize` | Conferir as permissões de `storage\` (M) e `bootstrap\cache\` (só leitura para a `svc-estoque`; passo 6.2). Nunca commitar no cliente |
| PHP 8.4.x (RT-024) | Antes, instalar o Visual C++ v14 x64 mais recente (RT-028). Apagar o `C:\php84-anterior` da atualização passada; renomear `C:\php84` para `C:\php84-anterior`; extrair o zip TS novo em `C:\php84`; copiar de volta o `php.ini`; `C:\php84\php.exe -m` | Reaplicar `icacls C:\php84 ...` do passo 6.2. Suporte do 8.4 até 31/12/2028 |
| Apache 2.4.x (RT-028) | Antes, instalar o Visual C++ v14 x64 mais recente. Mesmo rito de pastas, preservando `conf\httpd.conf` e `conf\extra\sistema-estoque.conf` (o certificado HTTPS fica em `C:\ProgramData\SistemaEstoque\ssl`); `C:\Apache24\bin\httpd.exe -t` | Reaplicar `icacls C:\Apache24 ...` e o Modificar em `logs\` (passo 6.2) |
| PostgreSQL 16.x | Instalador EDB novo por cima | Versão principal (17) fica fora da v1. Suporte do 16 até nov/2028 |

**Depois (RT-036 a RT-039):** `Enable-ScheduledTask` nas duas tarefas; **reiniciar o Windows**; conferir que a próxima execução do `schedule` está no máximo 1 minuto à frente e testar o login; registrar data e versões em `docs/atualizacoes.md` (no PC de desenvolvimento; criar o arquivo na primeira atualização).

---

## 18. Pronto para uso

A Fase 5 termina quando **todas** estas verificações passam no PC do cliente (F5-066):

- [ ] **F5-003:** depois de reiniciar o PC, **sem ninguém logar**, outro PC da rede abre `https://<IP-FIXO>:8443/admin/login` sem aviso de certificado (e `http://<IP-FIXO>:8080` redireciona para HTTPS).
- [ ] **F5-004:** de outro PC, `Test-NetConnection <IP-FIXO> -Port 5432` falha.
- [ ] `APP_RUNNING_IN_CONSOLE` não existe no ambiente do servidor web (com ela ligada, por exemplo `true` ou `1`, o `public/index.php` recusa toda página com erro 500): `[Environment]::GetEnvironmentVariable('APP_RUNNING_IN_CONSOLE', 'Machine')` vazio, `(Get-ItemProperty HKLM:\SYSTEM\CurrentControlSet\Services\Apache2.4).Environment` sem ela e `Select-String -Path C:\Apache24\conf\httpd.conf, C:\Apache24\conf\extra\*.conf -Pattern APP_RUNNING_IN_CONSOLE` sem resultado.
- [ ] **F5-005:** os backups das 12:30 e das 17:45 aparecem em `C:\Backups\SistemaEstoque\diario\`, cifrados (`.tar.gpg`), com linhas `OK` no `backup.log`, e chegam na nuvem.
- [ ] **F5-006:** repetir a conferência do passo 10.1 (sem `gpg` do administrador na pasta do serviço): nenhum `*.conf` e nenhum arquivo em `private-keys-v1.d`; `--list-secret-keys` vazio na cópia dos dois arquivos de dados.
- [ ] **F5-007:** o `firearms:reconcile` das 12:00 rodou: `$env:PGPASSFILE = 'C:\ProgramData\SistemaEstoque\pgpass.conf'; & 'C:\Program Files\PostgreSQL\16\bin\psql.exe' -w -h 127.0.0.1 -U estoque_user -d estoque -c "SELECT ran_at, status, discrepancies_found FROM firearm_reconciliations ORDER BY ran_at DESC LIMIT 1"; Remove-Item Env:PGPASSFILE` mostra uma linha de hoje, depois das 12:00.
- [ ] **F5-008:** o primeiro teste de restauração passou sem divergências, feito junto com o dono (passo 15.1).
- [ ] **F5-009:** a falha de backup provocada acendeu o aviso para o `admin`, e ele apagou depois do backup seguinte (passo 15.2).
- [ ] Serviços `Apache2.4` (como `svc-estoque`) e `postgresql-x64-16` em Automático, com recuperação (passo 7).
- [ ] Tarefas `SistemaEstoque - schedule` e `SistemaEstoque - backup` como `svc-estoque`, com `LastTaskResult` `0`; XML exportado e levado ao repositório (passo 11.1).
- [ ] `php artisan about`: `production`, `Debug Mode: OFF`, `Config: CACHED` (passo 5).
- [ ] Permissões NTFS conferidas; a conta do balcão é Padrão e não lê `.env`, `pgpass.conf` nem `tmp\` (passos 6 e 9).
- [ ] Energia sem suspensão nem hibernação, Inicialização rápida desligada, horário ativo do Windows Update (passo 13).
- [ ] Criptografia do dispositivo ativa com a chave de recuperação no cofre, ou aceite de risco registrado em `docs/lgpd.md` (passo 13.3).
- [ ] Wi-Fi de visitantes isolado (passo 13.4).
- [ ] Chave privada, certificado de revogação e senha da chave de backup no cofre do dono e no pendrive offline; vencimento anotado (passo 0.3).
- [ ] Chave privada da CA (`ca-oficina.key`) fora do PC (só nos pendrives), `ca-oficina.crt` instalada como raiz confiável nos PCs da oficina, e vencimento do certificado do servidor (825 dias) anotado (passo 8.2).
- [ ] Usuários individuais criados; armas da bancada registradas e as já lançadas marcadas no DPA-BASE (passo 14).
- [ ] Cartaz de privacidade no balcão e treinamento feito (passo 16).
