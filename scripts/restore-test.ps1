# Teste mensal de restauração (decisoes-arquitetura 6.4; ajustes F5-020, RT-004, RT-010, RT-011).
# Windows PowerShell 5.1, salvo em UTF-8 com BOM. Feito pelo administrador; a senha da chave privada
# e as do usuário $PgUser (createdb/dropdb) e do $DonoBanco (pg_restore, contagens) são digitadas quando pedidas.
# Uso: powershell.exe -NoProfile -ExecutionPolicy Bypass -File C:\apps\sistema-estoque\scripts\restore-test.ps1 `
#        -Arquivo C:\Backups\SistemaEstoque\diario\estoque_2026-12-04_1745.tar.gpg
# No desenvolvimento, os caminhos de ..\ambiente\ vão como argumentos (ver scripts\testar-backup.ps1).
param(
    [Parameter(Mandatory = $true)][string]$Arquivo,
    [string]$ChavePrivada = 'E:\chave-backup-privada.asc',
    [string]$PgBin = 'C:\Program Files\PostgreSQL\16\bin',
    [string]$GpgBin = 'C:\Program Files\GnuPG\bin',
    [string]$Php = 'C:\php84\php.exe',
    [string]$App = (Split-Path -Parent $PSScriptRoot),
    [string]$PgUser = 'postgres',
    [string]$DonoBanco = 'estoque_user',   # dono do banco de teste; o pacote (que a svc-estoque pode escrever) nunca roda como $PgUser
    [int]$Porta = 5432,
    [string]$Banco = 'estoque_teste_restore',
    [string]$Temp = $env:TEMP   # fora da pasta sincronizada com a nuvem
)

$ErrorActionPreference = 'Stop'

function Confere([string]$passo) {
    if ($LASTEXITCODE -ne 0) { throw "$passo saiu com codigo $LASTEXITCODE" }
}

# Nunca o banco de produção nem os do sistema: o finally apaga $Banco.
if (@('estoque', 'estoque_test', 'postgres', 'template0', 'template1') -contains $Banco.ToLowerInvariant()) {
    throw "Banco '$Banco' nao pode ser usado no teste de restauracao."
}
if (-not $Temp) { throw 'Pasta temporaria vazia: passe -Temp.' }

function Remove-Pasta([string]$pasta) {
    # O gpg-agent/keyboxd pode segurar arquivos por um instante depois do --kill.
    $g = Join-Path $pasta 'gnupg'
    if (Test-Path -LiteralPath $g) {
        try { & (Join-Path $GpgBin 'gpgconf.exe') --homedir $g --kill all } catch { Write-Warning "gpgconf: $($_.Exception.Message)" }
    }
    # F8: o rmdir apaga o link sem entrar nele; o Remove-Item -Recurse do 5.1 segue junctions e links plantados no tar.
    for ($i = 0; $i -lt 5 -and (Test-Path -LiteralPath $pasta); $i++) {
        try { & "$env:SystemRoot\System32\cmd.exe" /c rmdir /s /q "$pasta" 2>$null | Out-Null } catch { }
        if (Test-Path -LiteralPath $pasta) { Start-Sleep -Seconds 1 }
    }
    if (Test-Path -LiteralPath $pasta) { Write-Warning "Nao consegui apagar $pasta (pode ter chave e dados em claro): apague a mao." }
}

$t = Join-Path $Temp ('restore-estoque-' + (Get-Random))
$g = Join-Path $t 'gnupg'   # keyring descartável: a chave privada nunca fica no keyring do PC
# O artisan usa o servidor do .env; a porta vem daqui para conferir o mesmo servidor do teste.
# Com config:cache (cliente) o env é ignorado, mas lá a porta é a 5432 do .env.
$env:DB_PORT = [string]$Porta
$conexao = @('-h', '127.0.0.1', '-p', [string]$Porta, '-U', $PgUser)
$conexaoDono = @('-h', '127.0.0.1', '-p', [string]$Porta, '-U', $DonoBanco)
$falhou = $false
$bancoCriado = $false
try {
    # RT-006: sobras de um teste interrompido (queda de energia pula o finally).
    Get-ChildItem -LiteralPath $Temp -Directory -Filter 'restore-estoque-*' | ForEach-Object { Remove-Pasta $_.FullName }
    New-Item -ItemType Directory -Force -Path $g | Out-Null
    & (Join-Path $GpgBin 'gpg.exe') --homedir $g --import $ChavePrivada
    Confere 'gpg --import'
    & (Join-Path $GpgBin 'gpg.exe') --homedir $g --output "$t\pacote.tar" --decrypt $Arquivo
    Confere 'gpg --decrypt'
    # F8: o tar não tem assinatura; só arquivo e pasta comuns, em caminho relativo e sem '..' (links e dispositivos não entram).
    $tar = "$env:SystemRoot\System32\tar.exe"
    $tipos = @(& $tar -tvf "$t\pacote.tar" | ForEach-Object { $_.Substring(0, 1) })
    Confere 'tar -tvf'
    $nomes = @(& $tar -tf "$t\pacote.tar")
    Confere 'tar -tf'
    if ($tipos.Count -ne $nomes.Count -or $nomes.Count -eq 0) { throw 'listagem do pacote inconsistente' }
    for ($i = 0; $i -lt $nomes.Count; $i++) {
        if ($tipos[$i] -notin '-', 'd' -or $nomes[$i] -match '^[\\/]|:|(^|[\\/])\.\.([\\/]|$)') { throw "pacote com entrada nao permitida: $($nomes[$i])" }
    }
    & $tar -xf "$t\pacote.tar" -C $t
    Confere 'tar'
    # F5-014: o pacote tem de trazer o .env (APP_KEY) e o storage\app, não só o dump.
    if (-not (Test-Path -LiteralPath "$t\.env" -PathType Leaf) -or (Get-Item -LiteralPath "$t\.env").Length -eq 0) { throw 'pacote sem .env' }
    if (-not (Test-Path -LiteralPath "$t\storage\app" -PathType Container)) { throw 'pacote sem storage\app' }

    $bancoCriado = $true   # daqui em diante o banco é deste teste (nome já conferido acima)
    & (Join-Path $PgBin 'dropdb.exe') @conexao --if-exists $Banco
    Confere 'dropdb (sobra)'
    & (Join-Path $PgBin 'createdb.exe') @conexao -O estoque_user $Banco
    Confere 'createdb'
    # F3: como $DonoBanco (sem superusuário; o --role não impede RESET ROLE). Os objetos ficam com ele, que é quem a conciliação usa.
    & (Join-Path $PgBin 'pg_restore.exe') @conexaoDono --no-owner -d $Banco "$t\estoque.dump"
    Confere 'pg_restore'

    Write-Host 'Registros restaurados:'
    # F4: como $DonoBanco, com search_path fixo e tabelas qualificadas (um schema plantado no dump não sequestra os nomes).
    & (Join-Path $PgBin 'psql.exe') @conexaoDono -d $Banco -At -F ' = ' -c ("SET search_path = pg_catalog, public; SELECT 'owners', count(*) FROM public.owners UNION ALL " +
        "SELECT 'firearms', count(*) FROM public.firearms UNION ALL SELECT 'service_orders', count(*) FROM public.service_orders UNION ALL " +
        "SELECT 'firearm_movements', count(*) FROM public.firearm_movements")
    Confere 'psql (contagens)'

    # --dry-run sai com código diferente de zero se houver divergência.
    & $Php (Join-Path $App 'artisan') firearms:reconcile --dry-run "--database=$Banco"
    Confere 'firearms:reconcile (divergencias)'

    Write-Host 'Restauracao OK: conciliacao sem divergencias.'
}
catch {
    $falhou = $true
    Write-Error "Teste de restauracao falhou: $($_.Exception.Message)" -ErrorAction Continue
}
finally {
    # Primeiro a pasta (chave privada, dump, .env e storage\app em claro), depois o banco; cada passo isolado.
    Remove-Pasta $t
    if (Test-Path -LiteralPath $t) { $falhou = $true }
    if ($bancoCriado) {
        try {
            & (Join-Path $PgBin 'dropdb.exe') @conexao --if-exists $Banco
            if ($LASTEXITCODE -ne 0) { throw "dropdb saiu com codigo $LASTEXITCODE" }
        }
        catch { $falhou = $true; Write-Warning "Banco $Banco nao foi apagado: $($_.Exception.Message)" }
    }
}

if ($falhou) { exit 1 }
exit 0
