# Backup cifrado do banco (decisoes-arquitetura 6.4; ajustes F5-011 a F5-019 de docs/revisao-guia/relatorio.md).
# Windows PowerShell 5.1 (o powershell.exe do Agendador), salvo em UTF-8 com BOM.
# Agendador: powershell.exe -NoProfile -ExecutionPolicy Bypass -File C:\apps\sistema-estoque\scripts\backup-db.ps1
# No desenvolvimento, os caminhos de ..\ambiente\ vão como argumentos (ver scripts\testar-backup.ps1); não editar os padrões.
param(
    [string]$PgBin = 'C:\Program Files\PostgreSQL\16\bin',
    [string]$GpgExe = 'C:\Program Files\GnuPG\bin\gpg.exe',
    [string]$GpgHome = 'C:\ProgramData\SistemaEstoque\gnupg',
    [string]$Dados = 'C:\ProgramData\SistemaEstoque',
    [string]$Backups = 'C:\Backups\SistemaEstoque',
    [string]$App = (Split-Path -Parent $PSScriptRoot),
    [string]$Destinatario = 'Backup Sistema Estoque',
    [string]$OneDrive = '',
    [datetime]$Agora = (Get-Date)
)

$ErrorActionPreference = 'Stop'
$tmp = Join-Path $Dados 'tmp'
$log = Join-Path $Dados 'logs\backup.log'
$dump = Join-Path $tmp 'estoque.dump'
$pacote = Join-Path $tmp 'pacote.tar'
$nome = 'estoque_' + $Agora.ToString('yyyy-MM-dd_HHmm') + '.tar.gpg'
$cifrado = Join-Path $tmp $nome
$env:PGPASSFILE = Join-Path $Dados 'pgpass.conf'   # a conta de serviço não tem %APPDATA%
$padraoNome = '^estoque_\d{4}-\d{2}-\d{2}_\d{4}\.tar\.gpg$'

# No 5.1, um .exe que falha não dispara o catch: conferir o código de saída de cada um.
function Confere([string]$passo) {
    if ($LASTEXITCODE -ne 0) { throw "$passo saiu com codigo $LASTEXITCODE" }
}

function Get-Backups([string]$pasta) {
    Get-ChildItem -LiteralPath $pasta -File | Where-Object { $_.Name -match $padraoNome }
}

function Get-DataBackup($arquivo) {
    [datetime]::ParseExact($arquivo.Name.Substring(8, 15), 'yyyy-MM-dd_HHmm', $null)
}

# Copia para $destino o último backup de [$inicio, $fim), se ainda não estiver lá.
# Roda a cada execução, então a promoção acontece na primeira execução do período novo.
function Copy-Promocao([string]$destino, [datetime]$inicio, [datetime]$fim) {
    $ultimo = $todos | Where-Object { $d = Get-DataBackup $_; $d -ge $inicio -and $d -lt $fim } |
        Sort-Object Name | Select-Object -Last 1
    $alvo = Join-Path $Backups $destino
    if ($ultimo -and -not (Test-Path -LiteralPath (Join-Path $alvo $ultimo.Name))) {
        Copy-Item -LiteralPath $ultimo.FullName -Destination $alvo
    }
}

function Remove-Excedentes([string]$pasta, [int]$manter) {
    Get-Backups (Join-Path $Backups $pasta) | Sort-Object Name -Descending | Select-Object -Skip $manter | Remove-Item -Force
}

$movido = $false
$falhou = $false
try {
    foreach ($p in @($tmp, (Split-Path -Parent $log), "$Backups\diario", "$Backups\semanal", "$Backups\mensal", "$Backups\anual")) {
        New-Item -ItemType Directory -Force -Path $p | Out-Null
    }

    # F5-013: só as sobras do próprio backup (uma queda de energia pula o finally); tmp\ pode ter arquivos de outros.
    Remove-Item -Force -ErrorAction SilentlyContinue -Path $dump, $pacote, (Join-Path $tmp 'estoque_*.tar.gpg')

    # -w: sem pgpass.conf válido, falha em vez de esperar uma senha que ninguém digita.
    & (Join-Path $PgBin 'pg_dump.exe') -Fc -Z 6 -w -h 127.0.0.1 -U estoque_user -d estoque -f $dump
    Confere 'pg_dump'

    # estoque.dump, .env e storage\app na raiz do pacote (o restore-test.ps1 espera essa estrutura).
    & "$env:SystemRoot\System32\tar.exe" -cf $pacote -C $tmp estoque.dump -C $App .env storage/app
    Confere 'tar'

    & $GpgExe --homedir $GpgHome --batch --yes --trust-model always --auto-key-locate local --encrypt --recipient $Destinatario --output $cifrado $pacote
    Confere 'gpg'

    # Move pronto (o sincronizador nunca pega arquivo pela metade) e devolve a herança da pasta de destino.
    $destino = Join-Path $Backups "diario\$nome"
    Move-Item -LiteralPath $cifrado -Destination $destino
    $movido = $true
    & icacls.exe $destino /reset | Out-Null
    Confere 'icacls'

    # Retenção GFS: 7 dias úteis no diário, 4 semanais, 3 mensais, anuais sem expiração.
    $hoje = $Agora.Date
    $segunda = $hoje.AddDays(-(([int]$hoje.DayOfWeek + 6) % 7))
    $mes = New-Object DateTime $hoje.Year, $hoje.Month, 1
    $ano = New-Object DateTime $hoje.Year, 1, 1
    $todos = @('diario', 'semanal', 'mensal') | ForEach-Object { Get-Backups (Join-Path $Backups $_) }
    Copy-Promocao 'semanal' $segunda.AddDays(-7) $segunda
    Copy-Promocao 'mensal' $mes.AddMonths(-1) $mes
    Copy-Promocao 'anual' $ano.AddYears(-1) $ano

    $corte = $hoje
    $uteis = 0
    while ($true) {
        if ($corte.DayOfWeek -ne 'Saturday' -and $corte.DayOfWeek -ne 'Sunday') {
            $uteis++
            if ($uteis -eq 7) { break }
        }
        $corte = $corte.AddDays(-1)
    }
    Get-Backups (Join-Path $Backups 'diario') | Where-Object { (Get-DataBackup $_) -lt $corte } | Remove-Item -Force
    Remove-Excedentes 'semanal' 4
    Remove-Excedentes 'mensal' 3

    # F5-016: o OneDrive só sincroniza a própria pasta; espelhar depois da retenção para ela valer lá também.
    if ($OneDrive) {
        & robocopy.exe $Backups $OneDrive /MIR /R:2 /W:5 /NP /NFL /NDL /NJH /NJS | Out-Null
        if ($LASTEXITCODE -ge 8) { throw "robocopy saiu com codigo $LASTEXITCODE" }
    }

    Add-Content -LiteralPath $log -Encoding UTF8 -Value ((Get-Date -Date $Agora -Format 'yyyy-MM-ddTHH:mm:sszzz') + " OK $nome")
}
catch {
    $falhou = $true
    # O widget lê a mensagem: só ASCII, numa linha.
    $msg = $_.Exception.Message.Normalize([Text.NormalizationForm]::FormD) -replace '\s+', ' ' -replace '[^\x20-\x7E]', ''
    Add-Content -LiteralPath $log -Encoding UTF8 -Value ((Get-Date -Date $Agora -Format 'yyyy-MM-ddTHH:mm:sszzz') + " ERRO $msg")
    Write-Error "Backup falhou: $msg" -ErrorAction Continue
}
finally {
    # F5-017: nada em claro fica em tmp\, nem o .tar.gpg que não chegou a ser movido.
    Remove-Item -Force -ErrorAction SilentlyContinue -LiteralPath $dump, $pacote
    if (-not $movido) { Remove-Item -Force -ErrorAction SilentlyContinue -LiteralPath $cifrado }
}

if ($falhou) { exit 1 }
exit 0
