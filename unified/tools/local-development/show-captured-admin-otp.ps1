$ErrorActionPreference='Stop'
$oroWorkspaceRoot=Split-Path (Split-Path $PSScriptRoot -Parent) -Parent
$oroState=Get-Content -LiteralPath (Join-Path $oroWorkspaceRoot 'docs/verification/local-development-20261210/LOCAL-SERVICES.json') -Raw | ConvertFrom-Json
$oroPrivateRoot=[IO.Path]::GetFullPath($oroState.private_root)
$oroTempRoot=[IO.Path]::GetFullPath([IO.Path]::GetTempPath()).TrimEnd('\')
if ((Split-Path $oroPrivateRoot -Parent) -ne $oroTempRoot -or (Split-Path $oroPrivateRoot -Leaf) -notmatch '^oroconnect-unified-local-[a-f0-9]{16}$') { throw 'LOCAL_PRIVATE_ROOT_REQUIRED' }
$oroCaptured=Get-ChildItem -LiteralPath (Join-Path $oroPrivateRoot 'inbox') -File -Filter '*.json' | Sort-Object LastWriteTimeUtc -Descending | ForEach-Object {
    if ($_.Attributes -band [IO.FileAttributes]::ReparsePoint) { throw 'REGULAR_LOCAL_INBOX_FILE_REQUIRED' }
    $oroMessage=Get-Content -LiteralPath $_.FullName -Raw | ConvertFrom-Json
    if ($oroMessage.email -eq 'admin@fixture.invalid' -and $oroMessage.code -match '^\d{6}$') { $oroMessage; break }
}
if (-not $oroCaptured) { throw 'SIGN_IN_TO_LOCAL_ADMIN_FIRST_NO_CAPTURED_OTP' }
Write-Output ('LOCAL FICTIONAL ADMIN OTP (keep private): '+$oroCaptured.code)
