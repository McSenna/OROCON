$ErrorActionPreference='Stop'
$oroWorkspaceRoot=Split-Path (Split-Path $PSScriptRoot -Parent) -Parent
$oroState=Get-Content -LiteralPath (Join-Path $oroWorkspaceRoot 'docs/verification/local-development-20261210/LOCAL-SERVICES.json') -Raw | ConvertFrom-Json
$oroPrivateRoot=[IO.Path]::GetFullPath($oroState.private_root)
$oroTempRoot=[IO.Path]::GetFullPath([IO.Path]::GetTempPath()).TrimEnd('\')
if ((Split-Path $oroPrivateRoot -Parent) -ne $oroTempRoot -or (Split-Path $oroPrivateRoot -Leaf) -notmatch '^oroconnect-unified-local-[a-f0-9]{16}$') { throw 'LOCAL_PRIVATE_ROOT_REQUIRED' }
$oroAccounts=Join-Path $oroPrivateRoot 'LOCAL-ACCOUNTS.PRIVATE.txt'
if ((Get-Item -LiteralPath $oroAccounts).Attributes -band [IO.FileAttributes]::ReparsePoint) { throw 'REGULAR_PRIVATE_ACCOUNTS_FILE_REQUIRED' }
& "$env:SystemRoot/System32/notepad.exe" $oroAccounts
