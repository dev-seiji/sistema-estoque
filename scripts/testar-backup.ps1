# Testa backup-db.ps1 e restore-test.ps1 no ambiente portátil (F5-022), com o powershell.exe 5.1 do Agendador.
# Uso (de sistema-estoque\): powershell.exe -NoProfile -ExecutionPolicy Bypass -File scripts\testar-backup.ps1
# Pré-requisito: PostgreSQL do ambiente ligado (..\ambiente\iniciar.ps1), com o banco estoque migrado.
# Tudo fica em ..\ambiente\dados\teste-backup\ e é apagado no fim: chave GPG de teste (sem senha, descartável),
# pgpass.conf montado do .env (a senha não aparece em comando nem na tela) e um cluster PostgreSQL temporário
# na porta 5433, com autenticação trust só em 127.0.0.1, onde o restore-test cria e apaga o banco como 'postgres'
# (o estoque_user não tem CREATEDB e a senha do postgres do ambiente não é digitada no teste automatizado).
$ErrorActionPreference = 'Stop'
$App = Split-Path -Parent $PSScriptRoot
$Amb = Join-Path (Split-Path -Parent $App) 'ambiente'
$T = Join-Path $Amb 'dados\teste-backup'
$PgBin = "$Amb\pgsql\bin"
$GpgBin = "$Amb\GnuPG\bin"
$Php = "$Amb\php84\php.exe"
$Dados = "$T\dados"
$Backups = "$T\backups"
$GpgPub = "$T\gnupg-pub"     # como no cliente: só a chave pública
$GpgGera = "$T\gnupg-gera"   # onde o par é gerado (no cliente, fora do PC: F5-031)
$Chave = "$T\chave-privada.asc"
$Cluster = "$T\pgdata"
$PortaTeste = 5433
$Email = 'backup-teste@example.invalid'
$script:falhas = 0
$LwDir = "$App\storage\app\private\livewire-tmp"   # no storage do projeto: a limpeza tem de remover o que o teste plantar
$LwArq = "$LwDir\teste-backup.tmp"
$script:lwCriado = $false

function Test-Item([bool]$ok, [string]$o) {
    if ($ok) { Write-Host "  ok    $o" } else { Write-Host "  FALHA $o" -ForegroundColor Red; $script:falhas++ }
}

# Caminhos do portátil; $mudar troca ou acrescenta parâmetros (o script recusa parâmetro repetido).
function Invoke-Backup([hashtable]$mudar) {
    $p = @{ PgBin = $PgBin; GpgExe = "$GpgBin\gpg.exe"; GpgHome = $GpgPub; Dados = $Dados; Backups = $Backups; App = $App; Destinatario = $Email }
    foreach ($k in $mudar.Keys) { $p[$k] = $mudar[$k] }
    $argumentos = @()
    foreach ($k in $p.Keys) { $argumentos += @("-$k", $p[$k]) }
    & powershell.exe -NoProfile -ExecutionPolicy Bypass -File "$App\scripts\backup-db.ps1" @argumentos | Out-Host
    return $LASTEXITCODE
}

function Get-Nomes([string]$pasta) {
    ,@(Get-ChildItem -LiteralPath $pasta -File | ForEach-Object { $_.Name } | Sort-Object)   # a vírgula impede de virar string com 1 item
}

function Get-UltimaLinhaLog { Get-Content -LiteralPath "$Dados\logs\backup.log" -Encoding UTF8 | Select-Object -Last 1 }
function Get-LinhasLog { if (Test-Path -LiteralPath "$Dados\logs\backup.log") { @(Get-Content -LiteralPath "$Dados\logs\backup.log" -Encoding UTF8).Count } else { 0 } }

function Get-SobrasTmp {
    ,@(Get-ChildItem -LiteralPath "$Dados\tmp" -File | Where-Object { $_.Name -match '^(estoque\.dump|pacote\.tar|.*\.tar\.gpg)$' })
}

function Clear-LivewireTmp {
    if (Test-Path -LiteralPath $LwArq) { Remove-Item -Force -LiteralPath $LwArq }
    if ($script:lwCriado -and (Test-Path -LiteralPath $LwDir)) { Remove-Item -Force -LiteralPath $LwDir }
}

function Stop-Cluster {
    if (Test-Path "$Cluster\postmaster.pid") { & "$PgBin\pg_ctl.exe" stop -D $Cluster -m fast -w | Out-Null }
}

function Stop-Agentes {
    $homes = @($GpgGera, $GpgPub) + @(Get-ChildItem -Path "$T\restore-estoque-*\gnupg" -Directory -ErrorAction SilentlyContinue | ForEach-Object { $_.FullName })
    foreach ($h in $homes) { if (Test-Path $h) { & "$GpgBin\gpgconf.exe" --homedir $h --kill all } }
}

# Cada passo isolado: um erro num deles não impede de apagar a senha (pgpass.conf) e a chave privada.
function Clear-Teste {
    foreach ($passo in @({ Stop-Cluster }, { Stop-Agentes })) {
        try { & $passo } catch { Write-Warning "limpeza: $($_.Exception.Message)" }
    }
    foreach ($f in @("$Dados\pgpass.conf", $Chave)) {
        try { if (Test-Path -LiteralPath $f) { Remove-Item -Force -LiteralPath $f } } catch { Write-Warning "limpeza: $($_.Exception.Message)" }
    }
    try { Clear-LivewireTmp } catch { Write-Warning "limpeza: $($_.Exception.Message)" }
    for ($i = 0; $i -lt 5 -and (Test-Path -LiteralPath $T); $i++) {
        try { Remove-Item -Recurse -Force -LiteralPath $T } catch { Start-Sleep -Seconds 1 }
    }
}

# Sobras de uma execução anterior interrompida.
Clear-Teste
if (Test-Path -LiteralPath $T) { Write-Host "RESULTADO: nao consegui apagar $T de uma execucao anterior" -ForegroundColor Red; exit 1 }

$temps = $env:TEMP, $env:TMP
try {
    # Temporários implícitos dos filhos dentro da pasta de teste; diretório atual fora de sistema-estoque\,
    # como no Agendador (System32), para provar que os scripts não dependem de "Iniciar em".
    New-Item -ItemType Directory -Force -Path "$T\tmp-env" | Out-Null
    $env:TEMP = "$T\tmp-env"; $env:TMP = "$T\tmp-env"
    Push-Location -LiteralPath $T
    foreach ($p in @("$Dados\tmp", "$Dados\logs", $GpgPub, $GpgGera)) { New-Item -ItemType Directory -Force -Path $p | Out-Null }

    Write-Host '== Preparação'
    # pgpass.conf a partir do DB_PASSWORD do .env, com o escape de ':' e '\' da libpq (F5-033).
    $linha = [IO.File]::ReadAllLines("$App\.env") | Where-Object { $_ -match '^DB_PASSWORD=' } | Select-Object -First 1
    if (-not $linha) { throw 'DB_PASSWORD nao encontrado no .env' }
    $v = $linha.Substring(12)
    if ($v -match '^"(.*)"$') { $v = [regex]::Replace($Matches[1], '\\(.)', '$1') }
    elseif ($v -match "^'(.*)'$") { $v = $Matches[1] }
    [IO.File]::WriteAllText("$Dados\pgpass.conf", "127.0.0.1:5432:estoque:estoque_user:" + $v.Replace('\', '\\').Replace(':', '\:') + "`n",
        (New-Object Text.UTF8Encoding $false))
    $v = $null; $linha = $null
    $env:PGPASSFILE = "$Dados\pgpass.conf"   # para comparar as contagens com o banco estoque

    # Par de chaves de teste sem senha; a pública vai para o keyring do backup, a privada para um .asc do restore-test.
    $param = "$T\chave.txt"
    [IO.File]::WriteAllText($param, "%no-protection`nKey-Type: RSA`nKey-Length: 2048`nSubkey-Type: RSA`nSubkey-Length: 2048`nName-Real: Backup Teste`nName-Email: $Email`nExpire-Date: 0`n%commit`n")
    & "$GpgBin\gpg.exe" --homedir $GpgGera --batch --quiet --gen-key $param
    if ($LASTEXITCODE -ne 0) { throw 'gpg --gen-key falhou' }
    & "$GpgBin\gpg.exe" --homedir $GpgGera --batch --armor --output "$T\publica.asc" --export $Email
    if ($LASTEXITCODE -ne 0) { throw 'gpg --export falhou' }
    & "$GpgBin\gpg.exe" --homedir $GpgGera --batch --armor --output $Chave --export-secret-keys $Email
    if ($LASTEXITCODE -ne 0) { throw 'gpg --export-secret-keys falhou' }
    & "$GpgBin\gpg.exe" --homedir $GpgPub --batch --quiet --import "$T\publica.asc"
    if ($LASTEXITCODE -ne 0) { throw 'gpg --import (publica) falhou' }

    # Cluster temporário (trust, só 127.0.0.1) para o restore-test criar e apagar o banco como superusuário.
    & "$PgBin\initdb.exe" -D $Cluster -U postgres -A trust -E UTF8 --locale=C | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'initdb falhou' }
    # Processo separado e oculto: o postgres herdaria a saída desta sessão e a prenderia (como no iniciar.ps1).
    $pc = Start-Process -FilePath "$PgBin\pg_ctl.exe" -WindowStyle Hidden -PassThru -ArgumentList 'start', '-D', "`"$Cluster`"",
        '-l', "`"$T\postgresql.log`"", '-w', '-o', "`"-p $PortaTeste -c listen_addresses=127.0.0.1`""
    if (-not $pc.WaitForExit(90000) -or $pc.ExitCode -ne 0) {
        if (-not $pc.HasExited) { $pc.Kill() }
        # O finally apaga $T: mostrar o log antes.
        if (Test-Path "$T\postgresql.log") { Get-Content -LiteralPath "$T\postgresql.log" -Tail 20 | Out-Host }
        throw 'cluster de teste nao subiu (log acima)'
    }
    & "$PgBin\psql.exe" -h 127.0.0.1 -p $PortaTeste -U postgres -d postgres -q -c 'CREATE ROLE estoque_user LOGIN' | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'CREATE ROLE no cluster de teste falhou' }

    Write-Host '== 1. Backup normal'
    'sobra' | Set-Content "$Dados\tmp\estoque.dump"     # sobra de queda de energia: deve sumir
    'outro' | Set-Content "$Dados\tmp\outro-processo.txt" # de outro processo: deve ficar (F5-013)
    # Cifrado de uma execução antiga: o finally não toca nele, só a limpeza inicial (F5-013) apaga.
    'sobra' | Set-Content "$Dados\tmp\estoque_2025-01-01_1230.tar.gpg"
    $script:lwCriado = -not (Test-Path -LiteralPath $LwDir)
    New-Item -ItemType Directory -Force -Path $LwDir | Out-Null
    'sobra' | Set-Content $LwArq   # temporário de upload do Livewire: não vai para o pacote
    $rc = Invoke-Backup @{}
    Clear-LivewireTmp
    $gerados = Get-Nomes "$Backups\diario"
    Test-Item ($rc -eq 0) "saiu com 0 (saiu com $rc)"
    Test-Item ($gerados.Count -eq 1 -and $gerados[0] -match '^estoque_\d{4}-\d{2}-\d{2}_\d{4}\.tar\.gpg$') "um .tar.gpg em diario\ ($gerados)"
    if ($gerados.Count -ne 1) { throw 'o backup normal nao gerou um arquivo; o resto depende dele' }
    $bytes = [IO.File]::ReadAllBytes("$Backups\diario\$($gerados[0])")
    Test-Item ($bytes.Length -ge 5 -and (-join [char[]]$bytes[0..4]) -ne 'PGDMP' -and [Text.Encoding]::ASCII.GetString($bytes) -notmatch 'ustar') 'arquivo cifrado (nem dump nem tar em claro)'
    # Conteúdo do pacote (F5-014): só os nomes das entradas, nunca o conteúdo do .env.
    & "$GpgBin\gpg.exe" --homedir $GpgGera --batch --quiet --output "$T\conteudo.tar" --decrypt "$Backups\diario\$($gerados[0])"
    if ($LASTEXITCODE -ne 0) { throw 'gpg --decrypt do backup falhou' }
    $entradas = @(& "$env:SystemRoot\System32\tar.exe" -tf "$T\conteudo.tar")
    Remove-Item -Force -LiteralPath "$T\conteudo.tar"
    Test-Item (@($entradas | Where-Object { $_ -match 'livewire-tmp' }).Count -eq 0) 'livewire-tmp fica fora do pacote'
    Test-Item (($entradas -contains 'estoque.dump') -and ($entradas -contains '.env') -and @($entradas | Where-Object { $_ -match '^storage/app/' }).Count -gt 0) 'pacote tem estoque.dump, .env e storage/app na raiz'
    $raw = [IO.File]::ReadAllBytes("$Dados\logs\backup.log")
    Test-Item (($raw -notcontains 0) -and -not ($raw.Length -ge 2 -and (($raw[0] -eq 0xFF -and $raw[1] -eq 0xFE) -or ($raw[0] -eq 0xFE -and $raw[1] -eq 0xFF)))) 'backup.log em UTF-8 (sem UTF-16)'
    Test-Item ((Get-UltimaLinhaLog) -match ('^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2} OK ' + [regex]::Escape($gerados[0]) + '$')) "log OK: $(Get-UltimaLinhaLog)"
    Test-Item ((Get-SobrasTmp).Count -eq 0) 'nada em claro em tmp\'
    Test-Item (Test-Path "$Dados\tmp\outro-processo.txt") 'arquivo de outro processo em tmp\ preservado'

    Write-Host '== 2. Erros forçados'
    $antes = (Get-Nomes "$Backups\diario").Count
    $linhas = Get-LinhasLog
    $rc = Invoke-Backup @{ Destinatario = 'ninguem@example.invalid' }
    $l = Get-UltimaLinhaLog
    Test-Item ($rc -eq 1) "gpg sem chave: saiu com 1 (saiu com $rc)"
    Test-Item ((Get-LinhasLog) -eq $linhas + 1) 'uma linha nova no log'
    Test-Item ($l -match '^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2} ERRO gpg saiu com codigo \d+$') "log ERRO: $l"
    Test-Item ((Get-SobrasTmp).Count -eq 0) 'nada em claro em tmp\ (dump e tar gerados antes do erro)'
    Test-Item ((Get-Nomes "$Backups\diario").Count -eq $antes) 'nenhum backup novo em diario\'
    $linhas = Get-LinhasLog
    $rc = Invoke-Backup @{ PgBin = "$T\nao-existe" }
    $l = Get-UltimaLinhaLog
    Test-Item ($rc -eq 1) "pg_dump inexistente: saiu com 1 (saiu com $rc)"
    Test-Item ((Get-LinhasLog) -eq $linhas + 1) 'uma linha nova no log'
    Test-Item ($l -match '^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2} ERRO [\x20-\x7E]+$') "log ERRO em ASCII: $l"
    Test-Item ((Get-SobrasTmp).Count -eq 0) 'nada em claro em tmp\'

    Write-Host '== 3. Restauração com conciliação'
    function Invoke-Restore([string]$arquivo, [string[]]$mais = @()) {
        & powershell.exe -NoProfile -ExecutionPolicy Bypass -File "$App\scripts\restore-test.ps1" -Arquivo $arquivo `
            -ChavePrivada $Chave -PgBin $PgBin -GpgBin $GpgBin -Php $Php -App $App -Porta $PortaTeste -Temp $T @mais
    }
    function Test-RestoreLimpo([string]$o) {
        Test-Item (@(Get-ChildItem -LiteralPath $T -Directory -Filter 'restore-*').Count -eq 0) "pasta temporaria do restore apagada ($o)"
        $resto = & "$PgBin\psql.exe" -h 127.0.0.1 -p $PortaTeste -U postgres -d postgres -At -c "SELECT count(*) FROM pg_database WHERE datname = 'estoque_teste_restore'"
        Test-Item ("$resto".Trim() -eq '0') "banco de teste apagado ($o)"
    }
    $sql = "SELECT 'owners', count(*) FROM owners UNION ALL SELECT 'firearms', count(*) FROM firearms UNION ALL " +
        "SELECT 'service_orders', count(*) FROM service_orders UNION ALL SELECT 'firearm_movements', count(*) FROM firearm_movements"
    # Sobras de um teste interrompido (RT-006): só a limpeza inicial do restore-test as apaga.
    New-Item -ItemType Directory -Force -Path "$T\restore-estoque-sobra\gnupg" | Out-Null
    'sobra' | Set-Content "$T\restore-estoque-sobra\estoque.dump"
    & "$PgBin\psql.exe" -h 127.0.0.1 -p $PortaTeste -U postgres -d postgres -q -c 'CREATE DATABASE estoque_teste_restore' | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'CREATE DATABASE (sobra) falhou' }
    $saida = @(Invoke-Restore "$Backups\diario\$($gerados[0])")
    $rc = $LASTEXITCODE
    $saida | Out-Host
    Test-Item ($rc -eq 0) "restore-test saiu com 0, sem divergencias (saiu com $rc)"
    $origem = @(& "$PgBin\psql.exe" -w -h 127.0.0.1 -p 5432 -U estoque_user -d estoque -At -F ' = ' -c $sql)
    if ($LASTEXITCODE -ne 0) { throw 'contagem no banco estoque falhou' }
    Test-Item ($origem.Count -eq 4 -and @($origem | Where-Object { $saida -notcontains $_ }).Count -eq 0) "contagens restauradas iguais as do estoque ($($origem -join '; '))"
    Test-RestoreLimpo 'com sobras plantadas'

    # -DonoBanco chega ao createdb: papel só do cluster de teste (um papel inexistente não distingue, o pg_restore também falharia).
    # O artisan conecta como estoque_user (.env), que precisa herdar os objetos do novo dono.
    & "$PgBin\psql.exe" -h 127.0.0.1 -p $PortaTeste -U postgres -d postgres -q -c 'CREATE ROLE estoque_dono_teste LOGIN; GRANT estoque_dono_teste TO estoque_user' | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'CREATE ROLE estoque_dono_teste falhou' }
    Invoke-Restore "$Backups\diario\$($gerados[0])" @('-DonoBanco', 'estoque_dono_teste') | Out-Host
    $rc = $LASTEXITCODE
    Test-Item ($rc -eq 0) "-DonoBanco estoque_dono_teste: restore-test saiu com 0 (saiu com $rc)"
    Test-RestoreLimpo '-DonoBanco'

    # Teste negativo (RT-004): backup corrompido sai com 1 e limpa tudo mesmo assim.
    'nao sou um backup' | Set-Content "$T\corrompido.tar.gpg"
    Invoke-Restore "$T\corrompido.tar.gpg" | Out-Host
    $rc = $LASTEXITCODE
    Test-Item ($rc -eq 1) "backup corrompido: restore-test saiu com 1 (saiu com $rc)"
    Test-RestoreLimpo 'backup corrompido'
    # Banco protegido: recusado antes de tocar em qualquer coisa (o 'estoque' do cluster de teste continua lá).
    & "$PgBin\psql.exe" -h 127.0.0.1 -p $PortaTeste -U postgres -d postgres -q -c 'CREATE DATABASE estoque' | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'CREATE DATABASE estoque (cluster de teste) falhou' }
    Invoke-Restore "$Backups\diario\$($gerados[0])" @('-Banco', 'estoque') | Out-Host
    $rc = $LASTEXITCODE
    $resto = & "$PgBin\psql.exe" -h 127.0.0.1 -p $PortaTeste -U postgres -d postgres -At -c "SELECT count(*) FROM pg_database WHERE datname = 'estoque'"
    Test-Item ($rc -eq 1 -and "$resto".Trim() -eq '1') "-Banco estoque recusado e o banco intacto (saiu com $rc)"

    Write-Host '== 4. Retenção simulada (01/09/2026 a 15/01/2027)'
    foreach ($p in 'diario', 'semanal', 'mensal', 'anual') { Get-ChildItem -LiteralPath "$Backups\$p" -File | Remove-Item -Force }
    'x' | Set-Content "$Backups\anual\estoque_2025-12-31_1745.tar.gpg"   # anual antigo: nunca é apagado
    # Execução real na primeira de cada semana e na última; nas demais, arquivo de mentira com o nome do horário.
    $slots = @()
    for ($d = [datetime]'2026-09-01'; $d -le [datetime]'2027-01-15'; $d = $d.AddDays(1)) {
        if ($d.DayOfWeek -ne 'Saturday' -and $d.DayOfWeek -ne 'Sunday') { $slots += $d.AddHours(12.5); $slots += $d.AddHours(17.75) }
    }
    $reais = 0
    for ($i = 0; $i -lt $slots.Count; $i++) {
        $s = $slots[$i]
        $primeiraDaSemana = ($i -eq 0) -or ($s.DayOfWeek -eq 'Monday' -and $s.Hour -eq 12)
        if ($primeiraDaSemana -or $i -eq $slots.Count - 1) {
            $extra = @{ Agora = $s.ToString('yyyy-MM-ddTHH:mm:ss') }
            if ($i -eq $slots.Count - 1) {
                # Um backup que a retenção já apagou: só o /MIR o tira do espelho (F5-016).
                New-Item -ItemType Directory -Force -Path "$T\onedrive\diario" | Out-Null
                'x' | Set-Content "$T\onedrive\diario\estoque_2020-01-06_1230.tar.gpg"
                $extra['OneDrive'] = "$T\onedrive\"   # barra final: o script tem de tirá-la
            }
            $rc = Invoke-Backup $extra
            $reais++
            if ($rc -ne 0) { Test-Item $false "execucao em $s saiu com $rc"; break }
        } else {
            'x' | Set-Content ("$Backups\diario\estoque_" + $s.ToString('yyyy-MM-dd_HHmm') + '.tar.gpg')
        }
    }
    Write-Host "  ($reais execucoes reais)"
    $esperado = @{
        diario  = @(foreach ($dia in '2027-01-07', '2027-01-08', '2027-01-11', '2027-01-12', '2027-01-13', '2027-01-14', '2027-01-15') {
                "estoque_${dia}_1230.tar.gpg"; "estoque_${dia}_1745.tar.gpg" })
        semanal = @('estoque_2026-12-18_1745.tar.gpg', 'estoque_2026-12-25_1745.tar.gpg', 'estoque_2027-01-01_1745.tar.gpg', 'estoque_2027-01-08_1745.tar.gpg')
        mensal  = @('estoque_2026-10-30_1745.tar.gpg', 'estoque_2026-11-30_1745.tar.gpg', 'estoque_2026-12-31_1745.tar.gpg')
        anual   = @('estoque_2025-12-31_1745.tar.gpg', 'estoque_2026-12-31_1745.tar.gpg')
    }
    foreach ($p in 'diario', 'semanal', 'mensal', 'anual') {
        $tem = (Get-Nomes "$Backups\$p") -join ', '
        Test-Item ($tem -eq (($esperado[$p] | Sort-Object) -join ', ')) "$p\: $tem"
    }
    if (-not (Test-Path -LiteralPath "$T\onedrive")) { throw 'espelho do OneDrive nao foi criado' }
    Test-Item (-not (Test-Path -LiteralPath "$T\onedrive\diario\estoque_2020-01-06_1230.tar.gpg")) 'backup expirado apagado do espelho (/MIR)'
    $espelho = @(Get-ChildItem -LiteralPath "$T\onedrive" -Recurse -File | ForEach-Object { $_.FullName.Substring("$T\onedrive".Length) } | Sort-Object) -join ','
    $origem = @(Get-ChildItem -LiteralPath $Backups -Recurse -File | ForEach-Object { $_.FullName.Substring($Backups.Length) } | Sort-Object) -join ','
    Test-Item ($espelho -eq $origem) 'OneDrive espelha a pasta de backups depois da retencao'
    # Espelho por junction (F5): recusado, e o /MIR não chega a apagar nada no alvo.
    New-Item -ItemType Directory -Force -Path "$T\alvo-junction" | Out-Null
    'x' | Set-Content "$T\alvo-junction\intocado.txt"
    New-Item -ItemType Junction -Path "$T\onedrive-link" -Target "$T\alvo-junction" | Out-Null
    $rc = Invoke-Backup @{ OneDrive = "$T\onedrive-link" }
    & "$env:SystemRoot\System32\cmd.exe" /c rmdir "$T\onedrive-link" | Out-Null   # só o link; o Remove-Item -Recurse do 5.1 entraria nele
    Test-Item (($rc -eq 1) -and (Test-Path -LiteralPath "$T\alvo-junction\intocado.txt")) "espelho por junction recusado (saiu com $rc) e o alvo intacto"

    Write-Host '== 5. Promocao depois de PC desligado (volta em 23/11/2026)'
    # Parado de 07/11 a 22/11 e sem backup em outubro: semana, mes e ano perdidos ainda sao promovidos.
    $parada = "$T\backups-parada"
    New-Item -ItemType Directory -Force -Path "$parada\diario" | Out-Null
    foreach ($n in '2024-12-31_1745', '2026-09-30_1745', '2026-11-06_1745') { 'x' | Set-Content "$parada\diario\estoque_$n.tar.gpg" }
    $rc = Invoke-Backup @{ Backups = $parada; Agora = '2026-11-23T12:30:00' }
    Test-Item ($rc -eq 0) "saiu com 0 (saiu com $rc)"
    Test-Item (((Get-Nomes "$parada\semanal") -join ',') -eq 'estoque_2026-11-06_1745.tar.gpg') 'semana antes da parada promovida'
    Test-Item (((Get-Nomes "$parada\mensal") -join ',') -eq 'estoque_2026-09-30_1745.tar.gpg') 'mes antes do mes sem backup promovido'
    Test-Item (((Get-Nomes "$parada\anual") -join ',') -eq 'estoque_2024-12-31_1745.tar.gpg') 'ano anterior ao ultimo promovido'
}
catch {
    Test-Item $false "erro no teste: $($_.Exception.Message)"
}
finally {
    try { Pop-Location } catch { }   # sair de $T antes de apagá-la
    $env:TEMP, $env:TMP = $temps
    Clear-Teste
    Test-Item (-not (Test-Path $T)) 'chave de teste, pgpass.conf, cluster e pastas de teste apagados'
}

if ($script:falhas -gt 0) { Write-Host "RESULTADO: $($script:falhas) falha(s)" -ForegroundColor Red; exit 1 }
Write-Host 'RESULTADO: todos os testes passaram' -ForegroundColor Green
exit 0
