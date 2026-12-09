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

function Get-SobrasTmp {
    ,@(Get-ChildItem -LiteralPath "$Dados\tmp" -File | Where-Object { $_.Name -match '^(estoque\.dump|pacote\.tar|.*\.tar\.gpg)$' })
}

function Stop-Cluster {
    if (Test-Path "$Cluster\postmaster.pid") { & "$PgBin\pg_ctl.exe" stop -D $Cluster -m fast -w | Out-Null }
}

function Stop-Agentes {
    foreach ($h in @($GpgGera, $GpgPub)) { if (Test-Path $h) { & "$GpgBin\gpgconf.exe" --homedir $h --kill all } }
}

# Sobras de uma execução anterior interrompida.
if (Test-Path $T) { Stop-Cluster; Stop-Agentes; Remove-Item -Recurse -Force -LiteralPath $T }

try {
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
    if (-not $pc.WaitForExit(90000) -or $pc.ExitCode -ne 0) { throw "cluster de teste nao subiu; veja $T\postgresql.log" }
    & "$PgBin\psql.exe" -h 127.0.0.1 -p $PortaTeste -U postgres -d postgres -q -c 'CREATE ROLE estoque_user LOGIN' | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'CREATE ROLE no cluster de teste falhou' }

    Write-Host '== 1. Backup normal'
    'sobra' | Set-Content "$Dados\tmp\estoque.dump"     # sobra de queda de energia: deve sumir
    'outro' | Set-Content "$Dados\tmp\outro-processo.txt" # de outro processo: deve ficar (F5-013)
    $rc = Invoke-Backup @{}
    $gerados = Get-Nomes "$Backups\diario"
    Test-Item ($rc -eq 0) "saiu com 0 (saiu com $rc)"
    Test-Item ($gerados.Count -eq 1 -and $gerados[0] -match '^estoque_\d{4}-\d{2}-\d{2}_\d{4}\.tar\.gpg$') "um .tar.gpg em diario\ ($gerados)"
    $bytes = [IO.File]::ReadAllBytes("$Backups\diario\$($gerados[0])")
    Test-Item ((-join [char[]]$bytes[0..4]) -ne 'PGDMP' -and [Text.Encoding]::ASCII.GetString($bytes) -notmatch 'ustar') 'arquivo cifrado (nem dump nem tar em claro)'
    Test-Item ((Get-UltimaLinhaLog) -match ('^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2} OK ' + [regex]::Escape($gerados[0]) + '$')) "log OK: $(Get-UltimaLinhaLog)"
    Test-Item ((Get-SobrasTmp).Count -eq 0) 'nada em claro em tmp\'
    Test-Item (Test-Path "$Dados\tmp\outro-processo.txt") 'arquivo de outro processo em tmp\ preservado'

    Write-Host '== 2. Erros forçados'
    $antes = (Get-Nomes "$Backups\diario").Count
    $rc = Invoke-Backup @{ Destinatario = 'ninguem@example.invalid' }
    $l = Get-UltimaLinhaLog
    Test-Item ($rc -eq 1) "gpg sem chave: saiu com 1 (saiu com $rc)"
    Test-Item ($l -match '^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2} ERRO gpg saiu com codigo \d+$') "log ERRO: $l"
    Test-Item ((Get-SobrasTmp).Count -eq 0) 'nada em claro em tmp\ (dump e tar gerados antes do erro)'
    Test-Item ((Get-Nomes "$Backups\diario").Count -eq $antes) 'nenhum backup novo em diario\'
    $rc = Invoke-Backup @{ PgBin = "$T\nao-existe" }
    $l = Get-UltimaLinhaLog
    Test-Item ($rc -eq 1) "pg_dump inexistente: saiu com 1 (saiu com $rc)"
    Test-Item ($l -match '^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2} ERRO [\x20-\x7E]+$') "log ERRO em ASCII: $l"
    Test-Item ((Get-SobrasTmp).Count -eq 0) 'nada em claro em tmp\'

    Write-Host '== 3. Restauração com conciliação'
    & powershell.exe -NoProfile -ExecutionPolicy Bypass -File "$App\scripts\restore-test.ps1" -Arquivo "$Backups\diario\$($gerados[0])" `
        -ChavePrivada $Chave -PgBin $PgBin -GpgBin $GpgBin -Php $Php -App $App -Porta $PortaTeste -Temp $T | Out-Host
    $rc = $LASTEXITCODE
    Test-Item ($rc -eq 0) "restore-test saiu com 0, sem divergencias (saiu com $rc)"
    Test-Item (@(Get-ChildItem -LiteralPath $T -Directory -Filter 'restore-*').Count -eq 0) 'pasta temporaria do restore apagada'
    $resto = & "$PgBin\psql.exe" -h 127.0.0.1 -p $PortaTeste -U postgres -d postgres -At -c "SELECT count(*) FROM pg_database WHERE datname = 'estoque_teste_restore'"
    Test-Item ("$resto".Trim() -eq '0') 'banco de teste apagado'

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
            if ($i -eq $slots.Count - 1) { $extra['OneDrive'] = "$T\onedrive" }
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
    $espelho = @(Get-ChildItem -LiteralPath "$T\onedrive" -Recurse -File | ForEach-Object { $_.FullName.Substring("$T\onedrive".Length) } | Sort-Object) -join ','
    $origem = @(Get-ChildItem -LiteralPath $Backups -Recurse -File | ForEach-Object { $_.FullName.Substring($Backups.Length) } | Sort-Object) -join ','
    Test-Item ($espelho -eq $origem) 'OneDrive espelha a pasta de backups depois da retencao'
}
catch {
    Test-Item $false "erro no teste: $($_.Exception.Message)"
}
finally {
    Stop-Cluster
    Stop-Agentes
    if (Test-Path $T) { Remove-Item -Recurse -Force -LiteralPath $T }
    Test-Item (-not (Test-Path $T)) 'chave de teste, pgpass.conf, cluster e pastas de teste apagados'
}

if ($script:falhas -gt 0) { Write-Host "RESULTADO: $($script:falhas) falha(s)" -ForegroundColor Red; exit 1 }
Write-Host 'RESULTADO: todos os testes passaram' -ForegroundColor Green
exit 0
