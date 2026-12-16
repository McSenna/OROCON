param([ValidateSet('backend','frontend','mobile','accounts','otp')][string]$Service='backend',[string]$Email='',[string]$LanIp='172.20.10.2')
$ErrorActionPreference='Stop'
$projectRoot=Split-Path (Split-Path $PSScriptRoot -Parent) -Parent
$privateRoot=Join-Path $env:TEMP 'oroconnect-unified-local-demo'
$configPath=Join-Path $privateRoot 'configuration.json'
if (!(Test-Path -LiteralPath $configPath)) { throw 'Run php tools/localhost-demo/setup.php first.' }
$env:OROCONNECT_UNIFIED_CONFIG=$configPath
$env:OROCONNECT_UNIFIED_CONFIG_SHA256=(Get-FileHash -LiteralPath $configPath -Algorithm SHA256).Hash.ToLowerInvariant()
switch($Service) {
 'backend' {
  # Renew the explicit LAN window at startup; no provider or production settings.
  $config=Get-Content -LiteralPath $configPath -Raw | ConvertFrom-Json
  $config | Add-Member -Force NoteProperty lan_development @{enabled=$true;fictional_only=$true;host=$LanIp;prefix=28;api_port=33939;expires_at=[DateTimeOffset]::UtcNow.ToUnixTimeSeconds()+43200}
  $config | ConvertTo-Json -Depth 20 | Set-Content -LiteralPath $configPath -Encoding UTF8
  # Windows PowerShell adds a BOM; PHP's JSON parser requires BOM-free UTF-8.
  $bytes=[System.Text.UTF8Encoding]::new($false)
  [System.IO.File]::WriteAllText($configPath, (Get-Content -LiteralPath $configPath -Raw).TrimStart([char]0xFEFF), $bytes)
  $env:OROCONNECT_UNIFIED_CONFIG_SHA256=(Get-FileHash -LiteralPath $configPath -Algorithm SHA256).Hash.ToLowerInvariant()
  $env:OROCONNECT_LOCAL_LAN_ENABLED='1'
  Set-Location $projectRoot
  & 'C:\xampp\php\php.exe' -c tools/localhost-demo/php.ini -d "session.save_path=$privateRoot/sessions" -S 0.0.0.0:33939 backend/unified-router.php
 }
 'frontend' { $env:VITE_API_BASE_URL='http://127.0.0.1:33939/api/index.php'; Set-Location (Join-Path $projectRoot 'frontend'); & npm.cmd run dev -- --host 127.0.0.1 --port 33940 --strictPort --mode unified }
 'mobile' {
  foreach($key in @('OROCONNECT_OFFICIAL_RELEASE_BUILD','EXPO_PUBLIC_REGISTRATION_MODE','EXPO_PUBLIC_RELEASE_SCOPE','EXPO_PUBLIC_RELEASE_APPROVAL_SHA256','OROCONNECT_KYC_DEVELOPMENT_BUILD','OROCONNECT_GENUINE_DEVELOPMENT_BUILD','EAS_BUILD_PROFILE')) { Remove-Item -LiteralPath "Env:$key" -ErrorAction SilentlyContinue }
  $env:OROCONNECT_LOCAL_EXPO_GO='1';$env:EXPO_PUBLIC_LOCAL_EXPO_GO='1';$env:EXPO_PUBLIC_UNIFIED_LAB='1';$env:EXPO_PUBLIC_UNIFIED_API_BASE="http://${LanIp}:33939/api/index.php"
  Set-Location (Join-Path $projectRoot 'mobile'); & npm.cmd start -- --go --lan --port 8082
 }
 'accounts' { Get-Content -LiteralPath (Join-Path $privateRoot 'LOCAL-ACCOUNTS.PRIVATE.txt') }
 'otp' {
  if (!$Email) {throw 'Pass -Email with the local test account email.'}
  Get-ChildItem -LiteralPath (Join-Path $privateRoot 'inbox') -Filter '*.json' | Sort-Object LastWriteTime -Descending | ForEach-Object { $message=Get-Content -LiteralPath $_.FullName -Raw | ConvertFrom-Json; if ($message.email -eq $Email) { Write-Output $message.code; break } }
 }
}
