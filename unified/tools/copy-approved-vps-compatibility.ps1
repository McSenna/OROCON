param([switch]$CheckOnly)
$ErrorActionPreference = 'Stop'
Set-StrictMode -Version Latest
$root = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..'))
$review = 'docs/verification/vps-native-acceptance-review-20261207-r1/'
$manifestPin = '65d9946198713c2246ab2562ef1e2ed8ee5ce74e68e5112506408f2ad73ede0d'
$commandPin = '6b8e9a31388a86e6f2be037261d75cde7441907f59a373f30ea74fbad1fdf3a0'
$commandName = $review + '01-COMPATIBILITY-READONLY.COMMAND.txt'
function Get-BytesHash([byte[]]$Bytes) {
    $sha = [Security.Cryptography.SHA256]::Create()
    try { return ([BitConverter]::ToString($sha.ComputeHash($Bytes))).Replace('-', '').ToLowerInvariant() }
    finally { $sha.Dispose() }
}
function Read-ReviewedFile([string]$Name) {
    if ($Name -match '\\|:|(^|/)\.\.(/|$)' -or [IO.Path]::IsPathRooted($Name)) { throw 'REVIEW_PATH_STOP' }
    $path = [IO.Path]::GetFullPath((Join-Path $root $Name))
    if (-not $path.StartsWith($root + [IO.Path]::DirectorySeparatorChar, [StringComparison]::OrdinalIgnoreCase)) { throw 'REVIEW_PATH_STOP' }
    $item = Get-Item -LiteralPath $path -Force
    if ($item.PSIsContainer -or ($item.Attributes -band [IO.FileAttributes]::ReparsePoint) -or $item.Length -gt 16777216) { throw 'REVIEW_FILE_CUSTODY_STOP' }
    return ,([IO.File]::ReadAllBytes($path))
}
try {
    if ($args.Count -ne 0) { throw 'UNEXPECTED_ARGUMENT_STOP' }
    $manifest = Read-ReviewedFile ($review + 'SHA256SUMS.txt')
    if ((Get-BytesHash $manifest) -ne $manifestPin) { throw 'APPROVED_MANIFEST_HASH_MISMATCH' }
    $utf8 = New-Object Text.UTF8Encoding($false, $true)
    $lines = @($utf8.GetString($manifest) -split '\r?\n' | Where-Object { $_ -ne '' })
    if ($lines.Count -ne 11) { throw 'APPROVED_MEMBER_COUNT_MISMATCH' }
    $seen = @{}; $command = $null
    foreach ($line in $lines) {
        if ($line -cnotmatch '^([a-f0-9]{64})  (.+)$') { throw 'APPROVED_MANIFEST_FORMAT_STOP' }
        $pin = $Matches[1]; $name = $Matches[2]
        if ($seen.ContainsKey($name)) { throw 'APPROVED_DUPLICATE_STOP' }
        $seen[$name] = $true
        $bytes = Read-ReviewedFile $name
        if ((Get-BytesHash $bytes) -ne $pin) { throw 'APPROVED_MEMBER_HASH_MISMATCH' }
        if ($name -ceq $commandName) {
            if ($pin -ne $commandPin) { throw 'APPROVED_COMMAND_HASH_MISMATCH' }
            $command = $utf8.GetString($bytes)
        }
    }
    if (-not $command) { throw 'APPROVED_COMMAND_MISSING' }
    if ($CheckOnly) { Write-Output 'VPS_NATIVE_COMPATIBILITY_11_HASHES_VERIFIED_NO_COPY_NO_EXECUTION'; exit 0 }
    Set-Clipboard -Value $command
    Write-Output 'VPS_NATIVE_COMPATIBILITY_COMMAND_COPIED_NOT_EXECUTED'
    exit 0
} catch {
    Write-Output ('VPS_NATIVE_COPY_STOP_NO_EXECUTION error_class=' + $_.Exception.GetType().Name)
    exit 1
}
