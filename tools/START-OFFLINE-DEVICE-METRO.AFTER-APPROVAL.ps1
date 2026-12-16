param([Parameter(Mandatory=$true)][string]$ReviewedManifestSha256,[switch]$ExecuteApprovedOfflineDeviceRuntime)
# PREPARED ONLY. This switch records execution intent, not owner authorization.
# No APK installation, backend, account, real identity or provider operation.
$ErrorActionPreference = 'Stop'
if (-not $ExecuteApprovedOfflineDeviceRuntime) { throw 'STOP: separate device runtime approval required' }
$oroRoot = Split-Path -Parent $PSScriptRoot
$oroRepo = Split-Path -Parent (Split-Path -Parent $oroRoot)
$oroReport = Join-Path $oroRoot 'reports\module01b-native-acceptance'
$oroManifest = Join-Path $oroReport 'SHA256SUMS.txt'
if ($ReviewedManifestSha256 -notmatch '^[a-f0-9]{64}$' -or (Get-FileHash -Algorithm SHA256 -LiteralPath $oroManifest).Hash.ToLowerInvariant() -ne $ReviewedManifestSha256) { throw 'STOP: manifest pin mismatch' }
foreach ($oroLine in [IO.File]::ReadAllLines($oroManifest)) {
    $oroParts = $oroLine -split '  ',2
    if ($oroParts.Length -ne 2 -or $oroParts[0] -notmatch '^[a-f0-9]{64}$') { throw 'STOP: malformed manifest' }
    $oroTarget = [IO.Path]::GetFullPath((Join-Path $oroRepo $oroParts[1]))
    if (-not $oroTarget.StartsWith($oroRoot + '\',[StringComparison]::OrdinalIgnoreCase)) { throw 'STOP: manifest path outside development workbench' }
    if ((Get-FileHash -Algorithm SHA256 -LiteralPath $oroTarget).Hash.ToLowerInvariant() -ne $oroParts[0]) { throw 'STOP: manifested file mismatch' }
}
$oroApkEvidence = Join-Path $oroReport 'APK-VERIFICATION.json'
if (-not (Test-Path -LiteralPath $oroApkEvidence -PathType Leaf)) { throw 'STOP: no verified development APK; runtime is blocked' }
$oroApk = Get-Content -Raw -Encoding UTF8 -LiteralPath $oroApkEvidence | ConvertFrom-Json
if ($oroApk.package -ne 'com.oroconnect.mobile.kycdev' -or $oroApk.genuine_biometric_calls_authorized -ne $false -or -not $oroApk.bundled_public_configuration_verified) { throw 'STOP: development APK binding invalid' }
if ((Get-FileHash -Algorithm SHA256 -LiteralPath (Join-Path $oroRoot $oroApk.path)).Hash.ToLowerInvariant() -ne $oroApk.sha256) { throw 'STOP: development APK hash mismatch' }
$oroHost = Join-Path $oroRoot '.build\kyc-recovery-host'
if ((Get-Item -LiteralPath $oroHost).Attributes -band [IO.FileAttributes]::ReparsePoint) { throw 'STOP: host is a reparse point' }
if ((Get-Item -LiteralPath (Join-Path $oroHost 'node_modules')).Attributes -band [IO.FileAttributes]::ReparsePoint) { throw 'STOP: dependency tree is a reparse point' }
& 'C:\Users\USER\AppData\Local\Python\pythoncore-3.14-64\python.exe' (Join-Path $PSScriptRoot 'NativeAcceptanceBuild.py') verify-private-host
if ($LASTEXITCODE -ne 0) { throw 'STOP: full private dependency audit failed; no Metro launch' }
if (Get-NetTCPConnection -State Listen -LocalPort 8081 -ErrorAction SilentlyContinue) { throw 'STOP: Metro port already occupied; do not stop another process' }
$oroPrivate = Join-Path $oroRoot '.build\native-acceptance-private'
$oroEnvironment = @{
    CI='1'; EXPO_OFFLINE='1'; EXPO_NO_DOTENV='1'; EXPO_NO_TELEMETRY='1';
    OROCONNECT_KYC_DEVELOPMENT_BUILD='1'; EAS_BUILD_PROFILE='kyc-development';
    EXPO_PUBLIC_MODULE01B_SYNTHETIC_CAPTURE='1'; EXPO_PUBLIC_MODULE01B_KYC_TRANSPORT='0'; EXPO_PUBLIC_MODULE01A_INTEGRATION='0';
    TEMP=(Join-Path $oroPrivate 'tmp'); TMP=(Join-Path $oroPrivate 'tmp');
    EXPO_HOME=(Join-Path $oroPrivate 'expo'); NODE_COMPILE_CACHE=(Join-Path $oroPrivate 'node-compile');
    BABEL_CACHE_PATH=(Join-Path $oroPrivate 'babel-cache.json'); npm_config_cache=(Join-Path $oroPrivate 'npm')
}
$oroOldEnvironment = @{}; $oroLocation = Get-Location
try {
    foreach ($oroKey in @([Environment]::GetEnvironmentVariables('Process').Keys)) {
        if ($oroKey -like 'AWS_*' -or $oroKey -like 'EXPO_PUBLIC_*' -or $oroKey -like 'OROCONNECT_*' -or $oroKey -in @('NODE_OPTIONS','VSCODE_NODE_COMPILE_CACHE_ROOT')) {
            $oroOldEnvironment[$oroKey] = [Environment]::GetEnvironmentVariable($oroKey,'Process')
            [Environment]::SetEnvironmentVariable($oroKey,$null,'Process')
        }
    }
    foreach ($oroKey in $oroEnvironment.Keys) { if (-not $oroOldEnvironment.ContainsKey($oroKey)) { $oroOldEnvironment[$oroKey] = [Environment]::GetEnvironmentVariable($oroKey,'Process') }; [Environment]::SetEnvironmentVariable($oroKey,$oroEnvironment[$oroKey],'Process') }
    Set-Location -LiteralPath $oroHost
    Write-Output 'OFFLINE_SYNTHETIC_CAMERA_REHEARSAL_ONLY_NO_KYC_VERIFICATION'
    Write-Output 'Use a fictional mannequin/cartoon only. Stop with Ctrl+C; verify port8081 closes. No backend is started.'
    & node node_modules/expo/bin/cli start --dev-client --offline --localhost --port 8081 --max-workers 1
    $oroMetroExit = $LASTEXITCODE
    Write-Output "OFFLINE_DEVICE_METRO_EXIT_CODE=$oroMetroExit"
} finally {
    Set-Location -LiteralPath $oroLocation.Path
    foreach ($oroKey in $oroOldEnvironment.Keys) { [Environment]::SetEnvironmentVariable($oroKey,$oroOldEnvironment[$oroKey],'Process') }
}
