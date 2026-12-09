# Teste mensal de restauração (decisoes-arquitetura 6.4; ajustes F5-020, RT-004, RT-010, RT-011).
# Windows PowerShell 5.1, salvo em UTF-8 com BOM. Feito pelo administrador; a senha da chave privada
# e a do usuário $PgUser são digitadas quando pedidas.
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
    [int]$Porta = 5432,
    [string]$Banco = 'estoque_teste_restore',
    [string]$Temp = $env:TEMP   # fora da pasta sincronizada com a nuvem
)

$ErrorActionPreference = 'Stop'

function Confere([string]$passo) {
    if ($LASTEXITCODE -ne 0) { throw "$passo saiu com codigo $LASTEXITCODE" }
}

$t = Join-Path $Temp ('restore-' + (Get-Random))
$g = Join-Path $t 'gnupg'   # keyring descartável: a chave privada nunca fica no keyring do PC
New-Item -ItemType Directory -Force -Path $g | Out-Null
# O artisan usa o servidor do .env; a porta vem daqui para conferir o mesmo servidor do teste.
# Com config:cache (cliente) o env é ignorado, mas lá a porta é a 5432 do .env.
$env:DB_PORT = [string]$Porta
$conexao = @('-h', '127.0.0.1', '-p', [string]$Porta, '-U', $PgUser)
$falhou = $false
try {
    & (Join-Path $GpgBin 'gpg.exe') --homedir $g --import $ChavePrivada
    Confere 'gpg --import'
    & (Join-Path $GpgBin 'gpg.exe') --homedir $g --output "$t\pacote.tar" --decrypt $Arquivo
    Confere 'gpg --decrypt'
    & "$env:SystemRoot\System32\tar.exe" -xf "$t\pacote.tar" -C $t
    Confere 'tar'

    & (Join-Path $PgBin 'createdb.exe') @conexao -O estoque_user $Banco
    Confere 'createdb'
    # Objetos ficam com o estoque_user, que é quem a conciliação usa.
    & (Join-Path $PgBin 'pg_restore.exe') @conexao --no-owner --role=estoque_user -d $Banco "$t\estoque.dump"
    Confere 'pg_restore'

    Write-Host 'Registros restaurados:'
    & (Join-Path $PgBin 'psql.exe') @conexao -d $Banco -At -F ' = ' -c ("SELECT 'owners', count(*) FROM owners UNION ALL " +
        "SELECT 'firearms', count(*) FROM firearms UNION ALL SELECT 'service_orders', count(*) FROM service_orders UNION ALL " +
        "SELECT 'firearm_movements', count(*) FROM firearm_movements")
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
    & (Join-Path $PgBin 'dropdb.exe') @conexao --if-exists $Banco
    & (Join-Path $GpgBin 'gpgconf.exe') --homedir $g --kill all
    # Chave privada, dump, .env e storage\app em claro nunca ficam no disco.
    Remove-Item -Recurse -Force -LiteralPath $t
}

if ($falhou) { exit 1 }
exit 0
