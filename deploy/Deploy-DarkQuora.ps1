[CmdletBinding()]
param([switch]$PreviewOnly)

$ErrorActionPreference = 'Stop'
$Server = '2.24.142.133'
$Port = 65002
$User = 'u709919885'
$IdentityFile = if ($env:DARKQUORA_SSH_KEY) { $env:DARKQUORA_SSH_KEY } else { Join-Path $env:USERPROFILE '.ssh\id_ed25519' }
$ProjectRoot = Split-Path -Parent $PSScriptRoot
$RemoteScript = Join-Path $PSScriptRoot 'remote-deploy.sh'
$LogDirectory = Join-Path $PSScriptRoot 'logs'
$null = New-Item -ItemType Directory -Force -Path $LogDirectory
$LocalLog = Join-Path $LogDirectory ("deploy-{0}.log" -f (Get-Date -Format 'yyyyMMdd-HHmmss'))

function Write-Log([string]$Message) {
    $line = "[{0}] {1}" -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'), $Message
    Write-Host $line
    Add-Content -LiteralPath $LocalLog -Value $line -Encoding UTF8
}

function Invoke-Remote([string[]]$Arguments) {
    $scriptText = Get-Content -LiteralPath $RemoteScript -Raw
    # Normalize both CRLF and bare CR before piping script text to the remote shell.
    $scriptText = $scriptText.Replace("`r`n", "`n").Replace("`r", "`n")
    if (-not $scriptText.EndsWith("`n")) { $scriptText += "`n" }
    if ($scriptText.Contains("`r")) { throw 'Could not normalize remote Bash script to Unix LF line endings.' }
    # Strip a leading UTF-8 BOM on the server: Windows PowerShell can prepend one when piping
    # text to a native command's stdin, and Bash would then treat the shebang as a broken
    # command. The CR drop keeps the remote shell on Unix LF line endings.
    $sshArguments = @('-o', 'BatchMode=yes', '-o', 'IdentitiesOnly=yes', '-o', 'ConnectTimeout=15', '-i', $IdentityFile, '-p', [string]$Port, "$User@$Server", "tr -d '\015' | sed -E '1s/^(\xEF\xBB\xBF)+//' | bash -s --") + $Arguments
    $output = $scriptText | & ssh.exe @sshArguments 2>&1
    $code = $LASTEXITCODE
    $text = ($output | Out-String).TrimEnd()
    if ($text) {
        Write-Host $text
        Add-Content -LiteralPath $LocalLog -Value $text -Encoding UTF8
    }
    if ($code -ne 0) {
        if ($text -match 'Permission denied \(publickey') {
            throw "SSH public-key authentication failed for $User@$Server`:$Port. Add the matching public key to Hostinger and retry. No password or passphrase is stored by this deployment tool."
        }
        throw "Remote command failed with exit code $code. Review $LocalLog and the remote log if the server script started."
    }
    return $text
}

try {
    if (-not (Get-Command ssh.exe -ErrorAction SilentlyContinue)) { throw 'OpenSSH ssh.exe is required.' }
    if (-not (Get-Command git.exe -ErrorAction SilentlyContinue)) { throw 'git.exe is required.' }
    if (-not (Test-Path -LiteralPath $RemoteScript)) { throw "Remote script is missing: $RemoteScript" }
    if (-not (Test-Path -LiteralPath $IdentityFile)) { throw "SSH private key not found: $IdentityFile. Set DARKQUORA_SSH_KEY to your key path. The key itself and its passphrase are never copied or stored by this script." }

    $branch = (& git.exe -C $ProjectRoot branch --show-current).Trim()
    if ($branch -ne 'main') { throw "Checkout main before deploying; current branch is '$branch'." }
    $localHead = (& git.exe -C $ProjectRoot rev-parse HEAD).Trim()

    Write-Log "Previewing the server's main branch with SSH key $IdentityFile. Local uncommitted files are not included or modified."
    $preview = Invoke-Remote -Arguments @('preview')
    $commitMatch = [regex]::Match($preview, 'PREVIEW_COMMIT=([0-9a-f]{40})')
    if (-not $commitMatch.Success) { throw 'The server preview did not provide a valid commit ID.' }
    $commit = $commitMatch.Groups[1].Value
    if ($localHead -ne $commit) { throw "Local HEAD ($localHead) differs from the server main commit ($commit). Push the intended commit first." }
    Write-Log 'Preview completed. Production files and deployed marker were not changed.'
    if ($preview -match '(?m)^PREVIEW_UP_TO_DATE=true\s*$') {
        Write-Log ('Already up to date ' + [char]0x2014 + ' nothing to deploy.')
        if ($PreviewOnly) { Write-Log "Preview-only run complete. Log: $LocalLog" }
        exit 0
    }
    $deployableMatch = [regex]::Match($preview, 'PREVIEW_DEPLOYABLE_COUNT=(\d+)')
    $deployableCount = if ($deployableMatch.Success) { [int]$deployableMatch.Groups[1].Value } else { -1 }
    if ($deployableCount -eq 0) {
        if ($preview -match '(?m)^PREVIEW_MARKER_MATCHES_HEAD=true\s*$') {
            Write-Host "`nNo deployable files were found for $commit; it is already the deployed commit, so the deployed marker stays unchanged."
        } else {
            Write-Host "`nNo deployable files were found for $commit; only protected or excluded paths changed."
            Write-Host 'Review this list before the deployed marker advances.'
        }
    }
    if ($PreviewOnly) {
        Write-Log "Preview-only run complete. Log: $LocalLog"
        exit 0
    }

    $deletionMatch = [regex]::Match($preview, 'PREVIEW_DELETED_COUNT=(\d+)')
    $deletionCount = if ($deletionMatch.Success) { [int]$deletionMatch.Groups[1].Value } else { 0 }
    $migrations = @($preview -split "`r?`n" | Where-Object { $_ -match '^database/migrations/' })
    $migrationPending = $preview -match 'MIGRATION_STATUS_PENDING=true'
    $approveMigrations = 'no'

    if ($migrationPending -or $migrations.Count -gt 0) {
        Write-Host "`nThis release includes database migrations. The status appears in the preview above; they will run only after explicit approval."
        if ($migrations.Count -gt 0) {
            Write-Host 'Migration files changed in this release:'
            $migrations | ForEach-Object { Write-Host "  $_" }
        }
        if ((Read-Host 'Type APPROVE MIGRATIONS to approve proceeding with this release') -cne 'APPROVE MIGRATIONS') {
            throw 'Cancelled because pending migration changes were not approved.'
        }
        $approveMigrations = 'yes'
    }
    $approveDeletions = 'no'
    if ($deletionCount -gt 0) {
        Write-Host "`n$deletionCount tracked deletion(s) are listed above. Existing live copies will be backed up first."
        if ((Read-Host 'Type APPROVE DELETIONS to back up and remove those files') -cne 'APPROVE DELETIONS') {
            throw 'Cancelled; no deleted files were removed.'
        }
        $approveDeletions = 'yes'
    }
    Write-Host "`nReview the complete file list above. Only listed changed application files will be copied."
    $confirmation = "DEPLOY $($commit.Substring(0, 12))"
    if ((Read-Host "Type '$confirmation' to deploy this exact commit") -cne $confirmation) {
        throw 'Cancelled before production files were changed.'
    }
    # Git-ignored marketplace media must reach the server's staging checkout before the
    # remote script runs: the deploy only copies tracked files, and this directory is
    # ignored by storage/app/private/.gitignore. Ignored files do not dirty the staging
    # tree, so the script's cleanliness check still passes.
    $mediaRel = 'storage/app/private/marketplace-ads'
    $mediaLocal = Join-Path $ProjectRoot $mediaRel
    $stagingMedia = "~/domains/darkquora.com/darkquora-staging/$mediaRel"
    if (Test-Path -LiteralPath $mediaLocal) {
        & ssh.exe -o BatchMode=yes -o IdentitiesOnly=yes -o ConnectTimeout=15 -i $IdentityFile -p ([string]$Port) "$User@$Server" "mkdir -p $stagingMedia"
        if ($LASTEXITCODE -ne 0) { throw 'Could not create the remote marketplace media directory.' }
        $scpSource = Join-Path $mediaLocal '.'
        & scp.exe -o BatchMode=yes -o IdentitiesOnly=yes -o ConnectTimeout=15 -i $IdentityFile -P ([string]$Port) -r $scpSource "$User@${Server}:$stagingMedia"
        if ($LASTEXITCODE -ne 0) { throw 'Could not upload the git-ignored marketplace ad media.' }
        $mediaCount = (Get-ChildItem -LiteralPath $mediaLocal -File | Measure-Object).Count
        Write-Log "Uploaded $mediaCount git-ignored marketplace media file(s) to staging."
    } else {
        Write-Log 'No marketplace media directory found locally; skipping the media upload.'
    }

    $deployOutput = Invoke-Remote -Arguments @('deploy', $commit, $approveDeletions, $approveMigrations)
    if ($deployOutput -notmatch '(?m)^RESULT: SUCCESS\s*$') {
        throw 'Remote deployment exited without an explicit RESULT: SUCCESS; check the deployment log and marker before retrying.'
    }
    $markerUpdatedValue = if ($deployOutput -match '(?m)^MARKER_UPDATED=(true|false)\s*$') { $Matches[1] } else { 'true' }
    if ($markerUpdatedValue -eq 'true' -and $deployOutput -notmatch [regex]::Escape("Deployed marker updated to $commit")) {
        throw 'Remote deployment did not confirm the expected deployed-commit marker; inspect the remote log before retrying.'
    }
    if ($markerUpdatedValue -eq 'false') {
        Write-Log "Remote reported no deployed-marker update was required for the already-deployed commit $commit."
    }
    Write-Log "Deployment succeeded for $commit. Log: $LocalLog"
} catch {
    Write-Log "FAILED: $($_.Exception.Message)"
    exit 1
}
