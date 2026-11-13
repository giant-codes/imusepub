<#
.SYNOPSIS
    Regenerate the static sitemaps and fail loudly if coverage is short.

.DESCRIPTION
    The sitemaps are generated artefacts: `.gitignore` excludes /public/sitemap*.xml, so a
    code deploy ships the generator and this script is what produces the files. It must run
    AFTER the pull, because it reads the server's own database and the server's own APP_URL
    (the host in every <loc> comes from there).

    Always runs `sitemap:generate --strict --timeout=120`:
      --strict      fails when the written reply count does not equal the eligible row count
      --timeout=120 gives sitemap:verify room on a slow shared host

    Logs to storage/logs/sitemap.log and exits non-zero on any failure.

.PARAMETER Remote
    Run on the production host over SSH instead of the local checkout.

.PARAMETER Root
    Project root for the local run. Defaults to this script's parent directory.

.EXAMPLE
    .\refresh-sitemap.ps1
    .\refresh-sitemap.ps1 -Remote
#>
[CmdletBinding()]
param(
    [switch]$Remote,
    [string]$Root = (Split-Path -Parent $PSScriptRoot)
)

$ErrorActionPreference = 'Stop'

$Server = '2.24.142.133'
$Port = 65002
$User = 'u709919885'
$LivePath = '/home/u709919885/domains/darkquora.com/public_html'
$IdentityFile = if ($env:DARKQUORA_SSH_KEY) { $env:DARKQUORA_SSH_KEY } else { Join-Path $env:USERPROFILE '.ssh\id_ed25519' }
$LogDirectory = Join-Path $PSScriptRoot 'logs'
$null = New-Item -ItemType Directory -Force -Path $LogDirectory
$LocalLog = Join-Path $LogDirectory ("sitemap-{0}.log" -f (Get-Date -Format 'yyyyMMdd-HHmmss'))
$Command = 'sitemap:generate --strict --timeout=120'

function Write-Log([string]$Message) {
    $line = "[{0}] {1}" -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'), $Message
    Write-Host $line
    Add-Content -LiteralPath $LocalLog -Value $line -Encoding UTF8
}

try {
    if ($Remote) {
        if (-not (Get-Command ssh.exe -ErrorAction SilentlyContinue)) { throw 'OpenSSH ssh.exe is required.' }
        if (-not (Test-Path -LiteralPath $IdentityFile)) { throw "SSH private key not found: $IdentityFile" }

        Write-Log "Regenerating sitemaps on $User@$Server`:$Port ($Command)"
        $output = & ssh.exe -o BatchMode=yes -o IdentitiesOnly=yes -o ConnectTimeout=15 -i $IdentityFile -p ([string]$Port) "$User@$Server" "cd $LivePath && php artisan $Command 2>&1" 2>&1
        $code = $LASTEXITCODE
    } else {
        $php = if ($env:PHP_CLI) { $env:PHP_CLI } else { 'C:\tools\php84\php.exe' }
        if (-not (Test-Path -LiteralPath $php)) { throw "PHP CLI not found: $php" }

        Write-Log "Regenerating sitemaps locally in $Root ($Command)"
        $output = & $php (Join-Path $Root 'artisan') ($Command -split ' ') 2>&1
        $code = $LASTEXITCODE
    }

    $text = ($output | Out-String).TrimEnd()
    if ($text) {
        Write-Host $text
        Add-Content -LiteralPath $LocalLog -Value $text -Encoding UTF8
    }

    if ($code -ne 0) { throw "sitemap:generate exited $code. Review $LocalLog." }

    # The coverage line is the whole point: a green exit with a short tail is still a bug.
    $coverage = ($output | Select-String -Pattern 'reply coverage:' | Select-Object -Last 1)
    if (-not $coverage) { throw "No 'reply coverage' line in the output; the run did not report coverage. Review $LocalLog." }
    if ($coverage -match 'content moved during the run') {
        Write-Log "WARNING: $($coverage.Line.Trim())"
    } else {
        Write-Log $coverage.Line.Trim()
    }

    Write-Log 'Sitemaps refreshed.'
} catch {
    Write-Log "FAILED: $($_.Exception.Message)"
    exit 1
}
