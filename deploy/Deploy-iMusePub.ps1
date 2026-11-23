[CmdletBinding(DefaultParameterSetName = 'Preview')]
param(
    [Parameter(ParameterSetName = 'Preview')]
    [switch]$PreviewOnly,

    [Parameter(Mandatory, ParameterSetName = 'Deploy')]
    [switch]$Deploy,

    [Parameter(Mandatory, ParameterSetName = 'Stage')]
    [switch]$Stage,

    [Parameter(Mandatory, ParameterSetName = 'Activate')]
    [ValidatePattern('^[0-9]{14}-[0-9a-f]{12}$')]
    [string]$ActivateRelease,

    [Parameter(ParameterSetName = 'Deploy')]
    [Parameter(ParameterSetName = 'Stage')]
    [switch]$Migrate
)

$ErrorActionPreference = 'Stop'
$Project = Split-Path -Parent $PSScriptRoot
$SiteHost = '2.24.142.133'
$SiteUser = 'u709919885'
$SitePort = 65002
$DomainRoot = '/home/u709919885/domains/imusepub.com'
$SshKey = if ($env:IMUSEPUB_SSH_KEY) {
    $env:IMUSEPUB_SSH_KEY
} else {
    Join-Path $env:USERPROFILE '.ssh/id_ed25519'
}

# Take the actual working files, including new assets. List production directories
# explicitly so credentials, dumps, runtime files and previews stay local. The tools and
# the discussion unit files do ship, so a fresh release can regenerate and import content
# against the live database without a separate upload step.
$Sources = @(
    'app', 'config', 'resources', 'routes', 'bootstrap/app.php', 'bootstrap/providers.php',
    'database/migrations', 'database/factories', 'database/seeders', 'database/schema/quesvi.sql', 'artisan',
    'composer.json', 'composer.lock', 'public/.htaccess', 'public/index.php',
    'public/dashboard.css', 'public/favicon.ico', 'public/media.js', 'public/robots.txt',
    'public/sw.js', 'public/telegram-posts.js', 'public/assets/avatars', 'public/assets/css',
    'public/assets/img', 'public/assets/js', 'public/assets/vendor', 'public/images',
    'tools', 'docs/darknet-discussions', 'docs/discussion-import'
)
Write-Host "Source: $Project"
Write-Host "Hosting target: https://imusepub.com ($DomainRoot)"
$Target = "$SiteUser@$SiteHost"
$SshOptions = @('-o', 'BatchMode=yes', '-o', 'IdentitiesOnly=yes', '-o', 'ConnectTimeout=15', '-i', $SshKey)
if ($ActivateRelease) {
    $StagedRunner = "$DomainRoot/incoming/$ActivateRelease/release-imusepub.sh"
    & ssh.exe @SshOptions -p $SitePort $Target "bash '$StagedRunner' '$ActivateRelease' 'activate' 'no'"
    if ($LASTEXITCODE -ne 0) { throw "Hostinger did not activate staged release $ActivateRelease." }
    return
}

$Excluded = '(?i)(?:^|/)(?:\.git(?:/|$)|\.env(?:\.|$)|auth\.json$|Thumbs\.db$|\.DS_Store$)|\.(?:key|pem|p12|pfx|sql(?:\.gz)?|sqlite[^/]*|dump|bak|backup|log)$'
$Files = foreach ($Source in $Sources) {
    $Item = Get-Item -Force -LiteralPath (Join-Path $Project $Source)
    if (-not $Item.PSIsContainer) {
        $Source
        continue
    }
    Get-ChildItem -LiteralPath $Item.FullName -Force -Recurse -File | ForEach-Object {
        $Relative = $_.FullName.Substring($Project.Length + 1).Replace('\', '/')
        if ($Relative -notmatch $Excluded) { $Relative }
    }
}
Write-Host "Release paths ($($Files.Count) files):"
$Sources | ForEach-Object { Write-Host "  $_" }
if (-not ($Deploy -or $Stage)) {
    Write-Host 'Preview complete. Run with -Stage to prepare the release, or -Deploy to prepare and activate it.'
    return
}

foreach ($Tool in 'tar.exe', 'ssh.exe', 'scp.exe') {
    if (-not (Get-Command $Tool -ErrorAction SilentlyContinue)) { throw "Required tool missing: $Tool" }
}
if (-not (Test-Path -LiteralPath $SshKey -PathType Leaf)) {
    throw 'Hostinger SSH key not found. Set IMUSEPUB_SSH_KEY to the path of your private key.'
}
$ReleaseId = [DateTime]::UtcNow.ToString('yyyyMMddHHmmss') + '-' + [Guid]::NewGuid().ToString('N').Substring(0, 12)
$TempDir = Join-Path ([IO.Path]::GetTempPath()) "imusepub-$ReleaseId"
$null = New-Item -ItemType Directory -Path $TempDir
$Archive = Join-Path $TempDir 'release.tar.gz'
$Manifest = Join-Path $TempDir 'files'
$RemoteRunner = Join-Path $TempDir 'release-imusepub.sh'
$Incoming = "$DomainRoot/incoming/$ReleaseId"

try {
    [IO.File]::WriteAllText($Manifest, (($Files -join "`0") + "`0"), [Text.UTF8Encoding]::new($false))
    & tar.exe -czf $Archive -C $Project --null -T $Manifest
    if ($LASTEXITCODE -ne 0) { throw 'Could not package the iMusePub release.' }
    $RemoteSource = Get-Content -LiteralPath (Join-Path $PSScriptRoot 'release-imusepub.sh') -Raw
    [IO.File]::WriteAllText($RemoteRunner, $RemoteSource.Replace("`r`n", "`n"), [Text.UTF8Encoding]::new($false))

    & ssh.exe @SshOptions -p $SitePort $Target "test `"`$(realpath '$DomainRoot')`" = '$DomainRoot' && test -d '$DomainRoot/public_html' && umask 077 && mkdir -p '$Incoming'"
    if ($LASTEXITCODE -ne 0) { throw 'Could not prepare the iMusePub upload directory on Hostinger.' }
    & scp.exe @SshOptions -P $SitePort $Archive $RemoteRunner "${Target}:$Incoming/"
    if ($LASTEXITCODE -ne 0) { throw 'Could not upload the iMusePub release.' }

    $MigrationArgument = if ($Migrate) { 'yes' } else { 'no' }
    $Action = if ($Stage) { 'stage' } else { 'deploy' }
    & ssh.exe @SshOptions -p $SitePort $Target "bash '$Incoming/release-imusepub.sh' '$ReleaseId' '$Action' '$MigrationArgument'"
    if ($LASTEXITCODE -ne 0) { throw "Hostinger did not complete $Action for release $ReleaseId. Review the server output above." }
    if ($Stage) {
        Write-Host "iMusePub release $ReleaseId is staged. Activate with -ActivateRelease $ReleaseId."
    } else {
        Write-Host "iMusePub release $ReleaseId is active on Hostinger. Verify https://imusepub.com/."
    }
} finally {
    if (Test-Path -LiteralPath $Archive) { Remove-Item -LiteralPath $Archive }
    if (Test-Path -LiteralPath $Manifest) { Remove-Item -LiteralPath $Manifest }
    if (Test-Path -LiteralPath $RemoteRunner) { Remove-Item -LiteralPath $RemoteRunner }
    Remove-Item -LiteralPath $TempDir
}
