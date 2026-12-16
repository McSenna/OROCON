param([Parameter(Mandatory=$true)][ValidatePattern('^[a-f0-9]{64}$')][string]$ManifestSha256)
$ErrorActionPreference='Stop'
try {
    $root=Split-Path $PSScriptRoot -Parent
    $manifest=Join-Path $root 'docs\TEXTBEE-PREPARATION-SHA256SUMS.txt'
    if((Get-FileHash -LiteralPath $manifest -Algorithm SHA256).Hash -ine $ManifestSha256){throw 'SOURCE_MANIFEST_MISMATCH'}
    foreach($line in [IO.File]::ReadAllLines($manifest)){
        $parts=$line -split '  ',2
        if($parts.Count -ne 2 -or $parts[0] -notmatch '^[a-f0-9]{64}$'){throw 'MANIFEST_INVALID'}
        $file=[IO.Path]::GetFullPath((Join-Path $root $parts[1]))
        if(-not $file.StartsWith($root+'\',[StringComparison]::OrdinalIgnoreCase) -or
           (Get-FileHash -LiteralPath $file -Algorithm SHA256).Hash -ine $parts[0]){throw 'SOURCE_CHANGED'}
    }
    $config='C:\xampp\htdocs\oroconnect\backend\config\notifications.local.php'
    $item=Get-Item -LiteralPath $config -Force
    if($item.PSIsContainer -or ($item.Attributes -band [IO.FileAttributes]::ReparsePoint) -or $item.Length -gt 16384){throw 'CONFIG_PATH_REFUSED'}
    $acl=Get-Acl -LiteralPath $config
    $me=[Security.Principal.WindowsIdentity]::GetCurrent().User.Value
    $rules=@($acl.GetAccessRules($true,$true,[Security.Principal.SecurityIdentifier]))
    $private=$acl.AreAccessRulesProtected -and $acl.GetOwner([Security.Principal.SecurityIdentifier]).Value -eq $me -and
        @($rules | Where-Object {$_.AccessControlType -eq 'Allow' -and $_.IdentityReference.Value -ne $me}).Count -eq 0
    [ordered]@{legacy_config_exists=$true;legacy_config_acl_user_only=$private;
        unified_local_config_exists=(Test-Path -LiteralPath (Join-Path $root 'backend\config\notifications.local.php'));
        existing_configuration_modified=$false;network_calls=0;sms_sent=0} | ConvertTo-Json -Compress
    $output=@(& 'C:\xampp\php\php.exe' -n -d display_errors=0 -d log_errors=0 -d zend.exception_ignore_args=1 -d allow_url_fopen=0 -d disable_functions=mail,fsockopen,pfsockopen,stream_socket_client,curl_exec,curl_multi_exec,exec,shell_exec,system,passthru,popen,proc_open (Join-Path $PSScriptRoot 'textbee-offline-preflight.php') --check-only)
    $r=$LASTEXITCODE
    if($r -ne 0){throw 'LOCAL_STRUCTURE_CHECK_FAILED'}
    # Probe emits only predefined boolean/enumerated fields, never the key/device ID.
    $output | Write-Output
    Write-Output 'TEXTBEE_PREFLIGHT_COMPLETE_NOT_SEND_READY_NO_NETWORK'
    exit 0
} catch {
    Write-Output 'TEXTBEE_PREFLIGHT_STOP_NO_NETWORK_NO_SMS'
    exit 1
}
