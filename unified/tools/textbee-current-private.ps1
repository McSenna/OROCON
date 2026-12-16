param(
    [ValidateSet('Store','VerifyReadOnly','GatewayHealth')][string]$Action='Store',
    [Parameter(Mandatory=$true)][ValidatePattern('\A[A-Za-z0-9_-]{8}\z')][string]$ExpectedPrefix,
    [ValidatePattern('^[a-f0-9]{64}$')][string]$BindingSha256
)
Set-StrictMode -Version Latest
$ErrorActionPreference='Stop'
# Private owner input or two fixed GETs only. No send, account change or production binding.
function Assert-TextBeeKeyBytes([byte[]]$Bytes,[string]$Prefix) {
    if(-not [Text.RegularExpressions.Regex]::IsMatch($Prefix,'\A[A-Za-z0-9_-]{8}\z') -or $Bytes.Length -lt 16 -or $Bytes.Length -gt 512){throw 'KEY_FORMAT_REQUIRED'}
    foreach($b in $Bytes){if($b -lt 33 -or $b -gt 126){throw 'KEY_FORMAT_REQUIRED'}}
    # The prefix is public dashboard metadata. The full token stays in bytes.
    if([Text.Encoding]::ASCII.GetString($Bytes,0,8) -cne $Prefix){throw 'KEY_PREFIX_MISMATCH'}
    if($Bytes[0] -eq 116 -and $Bytes[1] -eq 120 -and $Bytes[2] -eq 98 -and $Bytes[3] -eq 95){
        # Official generator: txb_ plus32 ASCII alphanumerics. Preserve case.
        if($Bytes.Length -ne 36){throw 'KEY_FORMAT_REQUIRED'}
        for($i=4;$i -lt $Bytes.Length;$i++){$b=$Bytes[$i];if(-not (($b -ge 48 -and $b -le 57) -or ($b -ge 65 -and $b -le 90) -or ($b -ge 97 -and $b -le 122))){throw 'KEY_FORMAT_REQUIRED'}}
    }
    # Older tokens remain opaque printable ASCII within the existing bounds.
}
function ConvertTo-TextBeeKeyBytes([Security.SecureString]$Value,[string]$Prefix) {
    if($null -eq $Value -or $Value.Length -lt 16 -or $Value.Length -gt 512){throw 'KEY_FORMAT_REQUIRED'}
    $pointer=[IntPtr]::Zero;$converted=$null;$accepted=$false
    try{
        $pointer=[Runtime.InteropServices.Marshal]::SecureStringToBSTR($Value);$converted=New-Object byte[] $Value.Length
        for($i=0;$i -lt $Value.Length;$i++){$c=[Runtime.InteropServices.Marshal]::ReadInt16($pointer,2*$i);if($c -lt 33 -or $c -gt 126){throw 'KEY_FORMAT_REQUIRED'};$converted[$i]=[byte]$c}
        Assert-TextBeeKeyBytes $converted $Prefix;$accepted=$true;return ,$converted
    }finally{
        if($pointer -ne [IntPtr]::Zero){[Runtime.InteropServices.Marshal]::ZeroFreeBSTR($pointer)}
        if(-not $accepted -and $null -ne $converted){[Array]::Clear($converted,0,$converted.Length)}
    }
}
function Assert-TextBeePrivate([string]$Path,[Security.Principal.SecurityIdentifier]$Sid) {
    $item=Get-Item -LiteralPath $Path -Force
    if($item.Attributes -band [IO.FileAttributes]::ReparsePoint){throw 'PRIVATE_PATH_REQUIRED'}
    $acl=Get-Acl -LiteralPath $Path
    if(-not $acl.AreAccessRulesProtected -or $acl.GetOwner([Security.Principal.SecurityIdentifier]).Value -ne $Sid.Value){throw 'PRIVATE_ACL_REQUIRED'}
    foreach($rule in $acl.GetAccessRules($true,$true,[Security.Principal.SecurityIdentifier])){
        if($rule.AccessControlType -eq 'Allow' -and $rule.IdentityReference.Value -ne $Sid.Value){throw 'PRIVATE_ACL_REQUIRED'}
    }
}
function Set-TextBeePrivate([string]$Path,[Security.Principal.SecurityIdentifier]$Sid) {
    $item=Get-Item -LiteralPath $Path -Force
    $acl=if($item.PSIsContainer){[Security.AccessControl.DirectorySecurity]::new()}else{[Security.AccessControl.FileSecurity]::new()}
    $acl.SetOwner($Sid);$acl.SetAccessRuleProtection($true,$false)
    $flags=if($item.PSIsContainer){[Security.AccessControl.InheritanceFlags]'ContainerInherit,ObjectInherit'}else{[Security.AccessControl.InheritanceFlags]::None}
    $acl.AddAccessRule([Security.AccessControl.FileSystemAccessRule]::new($Sid,'FullControl',$flags,[Security.AccessControl.PropagationFlags]::None,'Allow'))
    Set-Acl -LiteralPath $Path -AclObject $acl;Assert-TextBeePrivate $Path $Sid
}
function Write-TextBeeExclusive([string]$Path,[byte[]]$Bytes,[Security.Principal.SecurityIdentifier]$Sid) {
    $f=[IO.FileStream]::new($Path,[IO.FileMode]::CreateNew,[IO.FileAccess]::Write,[IO.FileShare]::None)
    try{$f.Write($Bytes,0,$Bytes.Length);$f.Flush($true)}finally{$f.Dispose()}
    Set-TextBeePrivate $Path $Sid
}
function Read-TextBeeJson([Net.Http.HttpClient]$Client,[string]$Route,[string]$Key) {
    if($Route -cnotin @('/api/v1/gateway/devices/6a6d640525b54ad14b3948a5','/api/v1/billing/usage')){throw 'FIXED_GET_REQUIRED'}
    $request=[Net.Http.HttpRequestMessage]::new([Net.Http.HttpMethod]::Get,('https://api.textbee.dev'+$Route));$response=$null;$cancel=[Threading.CancellationTokenSource]::new()
    try {
        $request.Headers.Add('x-api-key',$Key);$request.Headers.UserAgent.ParseAdd('OroConnect-ReadOnly-DeviceCheck/1.1');$cancel.CancelAfter(15000)
        $response=$Client.SendAsync($request,[Net.Http.HttpCompletionOption]::ResponseHeadersRead,$cancel.Token).GetAwaiter().GetResult()
        if([int]$response.StatusCode -ne 200){return @{status=[int]$response.StatusCode;json=$null}}
        if($response.Content.Headers.ContentType.MediaType -cne 'application/json'){throw 'FIXED_JSON_RESPONSE_REQUIRED'}
        $stream=$response.Content.ReadAsStreamAsync().GetAwaiter().GetResult();$memory=[IO.MemoryStream]::new();$buffer=New-Object byte[] 4096
        try{do{$n=$stream.ReadAsync($buffer,0,$buffer.Length,$cancel.Token).GetAwaiter().GetResult();if($memory.Length+$n -gt 65536){throw 'RESPONSE_BOUND_REQUIRED'};if($n){$memory.Write($buffer,0,$n)}}while($n);$json=[Text.UTF8Encoding]::new($false,$true).GetString($memory.ToArray())|ConvertFrom-Json}finally{$stream.Dispose();$memory.Dispose()}
        return @{status=200;json=$json}
    }finally{if($null -ne $response){$response.Dispose()};$request.Dispose();$cancel.Dispose()}
}
function Get-TextBeeGatewayHealth($Device,[DateTimeOffset]$Now) {
    $heartbeat=[DateTimeOffset]::MinValue;$age=$null;$state='NOT_REPORTED';$interval=$null
    if($null -ne $Device.PSObject.Properties['heartbeatIntervalMinutes'] -and $Device.heartbeatIntervalMinutes -is [int] -and $Device.heartbeatIntervalMinutes -gt 0 -and $Device.heartbeatIntervalMinutes -le 1440){$interval=$Device.heartbeatIntervalMinutes}
    if($null -ne $Device.PSObject.Properties['lastHeartbeat'] -and [DateTimeOffset]::TryParse([string]$Device.lastHeartbeat,[ref]$heartbeat)){
        $elapsed=($Now-$heartbeat).TotalMinutes
        if($elapsed -lt 0){$state='FUTURE_CLOCK_REQUIRES_CHECK'}else{$age=[Math]::Floor($elapsed);$grace=if($null -eq $interval){45}else{[Math]::Max(45,1.5*$interval)};$state=if($elapsed -le $grace){'WITHIN_REPORTING_WINDOW'}else{'STALE_REQUIRES_PHONE_CHECK'}}
    }
    $enabled=$null;if($null -ne $Device.PSObject.Properties['heartbeatEnabled'] -and $Device.heartbeatEnabled -is [bool]){$enabled=$Device.heartbeatEnabled}
    if($enabled -eq $false){$state='REPORTING_DISABLED_CONNECTIVITY_UNCONFIRMED'}
    $network='NOT_REPORTED';if($null -ne $Device.PSObject.Properties['networkInfo'] -and $null -ne $Device.networkInfo -and $null -ne $Device.networkInfo.PSObject.Properties['networkType'] -and $Device.networkInfo.networkType -cin @('wifi','cellular','none')){$network=$Device.networkInfo.networkType}
    $power=[ordered]@{battery_exemption_reported=$null;idle_mode_reported=$null;power_save_reported=$null}
    if($null -ne $Device.PSObject.Properties['powerInfo'] -and $null -ne $Device.powerInfo){foreach($pair in @(@('isIgnoringBatteryOptimizations','battery_exemption_reported'),@('isDeviceIdleMode','idle_mode_reported'),@('isPowerSaveMode','power_save_reported'))){if($null -ne $Device.powerInfo.PSObject.Properties[$pair[0]] -and $Device.powerInfo.($pair[0]) -is [bool]){$power[$pair[1]]=$Device.powerInfo.($pair[0])}}}
    return [ordered]@{status='TEXTBEE_GATEWAY_HEALTH_READONLY';authentication='PASS';device_binding_matches=$true;device_enabled=$Device.enabled;heartbeat_reporting_enabled=$enabled;heartbeat_interval_minutes=$interval;heartbeat_age_minutes=$age;heartbeat_state=$state;fresh_for_controlled_test=($null -ne $age -and $age -le 10 -and $state -eq 'WITHIN_REPORTING_WINDOW');last_reported_network=$network;last_reported_power=$power;network_state_basis='LAST_HEARTBEAT_NOT_LIVE_PHONE_PROBE';sim_sms_delivery='NOT_TESTED';get_requests=1;sms_sent=0;production_changed=$false;automatic_retry=$false}
}
$secure=$null;$bytes=$null;$key=$null;$client=$null;$handler=$null;$reserved=$false;$count=0
$phase='OWNER_CONTEXT';$deviceStatus=$null;$usageStatus=$null
$directory=Join-Path ([Environment]::GetFolderPath([Environment+SpecialFolder]::LocalApplicationData)) 'oroconnect-textbee-current-redmi'
try {
    $identity=[Security.Principal.WindowsIdentity]::GetCurrent();$sid=$identity.User
    if(([Security.Principal.WindowsPrincipal]::new($identity)).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)){throw 'NORMAL_OWNER_SESSION_REQUIRED'}
    $keyFile=Join-Path $directory 'api-key.PRIVATE.txt';$bindingFile=Join-Path $directory 'binding.PRIVATE.json'
    if($Action -eq 'Store') {
        $phase='PRIVATE_STORE'
        if(Test-Path -LiteralPath $directory){throw 'PRESERVE_EXISTING_PRIVATE_BINDING'}
        $secure=Read-Host 'Current TextBee API key (hidden; never paste it into chat)' -AsSecureString
        $bytes=ConvertTo-TextBeeKeyBytes $secure $ExpectedPrefix
        $null=New-Item -ItemType Directory -Path $directory;Set-TextBeePrivate $directory $sid
        Write-TextBeeExclusive $keyFile $bytes $sid
        $binding=[ordered]@{schema='oroconnect.textbee.current-readonly.v1';api_origin='https://api.textbee.dev';device_id='6a6d640525b54ad14b3948a5';expected_model='23106RN0DA';expected_prefix=$ExpectedPrefix;max_get_requests=2;max_sms_messages=0;production_enabled=$false;automatic_retry=$false}
        Write-TextBeeExclusive $bindingFile ([Text.UTF8Encoding]::new($false).GetBytes(($binding|ConvertTo-Json -Compress))) $sid
        Write-Output ('TEXTBEE_CURRENT_BINDING_SHA256='+(Get-FileHash -LiteralPath $bindingFile -Algorithm SHA256).Hash.ToLowerInvariant())
        Write-Output 'CURRENT_REDMi_KEY_STORED_PRIVATELY_NO_NETWORK_NO_SMS';exit 0
    }
    if(-not $BindingSha256){throw 'BINDING_PIN_REQUIRED'}
    $phase='PRIVATE_BINDING'
    Assert-TextBeePrivate $directory $sid;Assert-TextBeePrivate $keyFile $sid;Assert-TextBeePrivate $bindingFile $sid
    if((Get-Item -LiteralPath $keyFile).Length -gt 512 -or (Get-Item -LiteralPath $bindingFile).Length -gt 4096 -or (Get-FileHash -LiteralPath $bindingFile -Algorithm SHA256).Hash -ine $BindingSha256){throw 'BINDING_PIN_CHANGED'}
    $binding=[IO.File]::ReadAllText($bindingFile)|ConvertFrom-Json
    if($binding.schema -cne 'oroconnect.textbee.current-readonly.v1' -or $binding.api_origin -cne 'https://api.textbee.dev' -or $binding.device_id -cne '6a6d640525b54ad14b3948a5' -or $binding.expected_model -cne '23106RN0DA' -or $binding.expected_prefix -cne $ExpectedPrefix -or $binding.max_get_requests -ne 2 -or $binding.max_sms_messages -ne 0 -or $binding.production_enabled -ne $false -or $binding.automatic_retry -ne $false){throw 'BINDING_SCOPE_CHANGED'}
    $bytes=[IO.File]::ReadAllBytes($keyFile);Assert-TextBeeKeyBytes $bytes $ExpectedPrefix
    if([Net.ServicePointManager]::ServerCertificateValidationCallback){throw 'NORMAL_TLS_VALIDATION_REQUIRED'}
    $healthOnly=$Action -eq 'GatewayHealth'
    $attempt=Join-Path $directory $(if($healthOnly){'HEALTH-ATTEMPT-r1.json'}else{'READONLY-ATTEMPT.json'});$result=Join-Path $directory $(if($healthOnly){'HEALTH-RESULT-r1.json'}else{'READONLY-RESULT.json'})
    if((Test-Path -LiteralPath $attempt) -or (Test-Path -LiteralPath $result)){throw 'PRESERVE_PREVIOUS_GET_NO_RETRY'}
    $budget=if($healthOnly){1}else{2};$reservation=@{scope='FIXED_DEVICE_AND_USAGE_GET_ONLY';max_get_requests=$budget;sms_sent=0;automatic_retry=$false}|ConvertTo-Json -Compress
    Write-TextBeeExclusive $attempt ([Text.UTF8Encoding]::new($false).GetBytes($reservation)) $sid;$reserved=$true
    $phase='DEVICE_GET'
    Add-Type -AssemblyName System.Net.Http
    $handler=[Net.Http.HttpClientHandler]::new();$handler.AllowAutoRedirect=$false;$handler.UseProxy=$false;$handler.UseCookies=$false;$handler.UseDefaultCredentials=$false
    $client=[Net.Http.HttpClient]::new($handler);$client.Timeout=[TimeSpan]::FromSeconds(15);$key=[Text.Encoding]::ASCII.GetString($bytes)
    $count++;$device=Read-TextBeeJson $client '/api/v1/gateway/devices/6a6d640525b54ad14b3948a5' $key
    $deviceStatus=$device.status
    if($device.status -ne 200){throw 'DEVICE_AUTHENTICATION_NOT_CONFIRMED'}
    $d=$device.json.data
    if($d._id -cne $binding.device_id -or $d.model -cne $binding.expected_model -or $d.enabled -isnot [bool]){throw 'CURRENT_DEVICE_RESPONSE_MISMATCH'}
    if($healthOnly){$safe=Get-TextBeeGatewayHealth $d ([DateTimeOffset]::UtcNow);Write-TextBeeExclusive $result ([Text.UTF8Encoding]::new($false).GetBytes(($safe|ConvertTo-Json -Depth 5 -Compress))) $sid;$safe|ConvertTo-Json -Depth 5 -Compress;exit 0}
    $phase='USAGE_GET';$count++;$usage=Read-TextBeeJson $client '/api/v1/billing/usage' $key
    $usageStatus=$usage.status
    if($usage.status -ne 200){throw 'FREE_USAGE_NOT_CONFIRMED'}
    $u=$usage.json
    if($u.plan.name -cne 'free' -or $null -ne $u.plan.price -or $null -ne $u.plan.interval -or $u.status -cne 'active' -or $u.paymentHold -ne $false -or $u.devices.limit -ne 1){throw 'FREE_PLAN_NOT_CONFIRMED'}
    $windows=[ordered]@{}
    foreach($name in @('today','period')){$w=$u.messages.$name;foreach($field in @('used','remaining','limit')){if($w.$field -isnot [int] -or $w.$field -lt 0){throw 'USAGE_VALUES_INVALID'}};if($w.remaining -ne [Math]::Max(0,$w.limit-$w.used)){throw 'USAGE_VALUES_INCONSISTENT'};$windows[$name]=@{used=$w.used;remaining=$w.remaining;limit=$w.limit}}
    $heartbeat=[DateTimeOffset]::MinValue;$recent=$false
    if($null -ne $d.PSObject.Properties['lastHeartbeat']){$recent=[DateTimeOffset]::TryParse([string]$d.lastHeartbeat,[ref]$heartbeat) -and ([DateTimeOffset]::UtcNow-$heartbeat).TotalMinutes -ge 0 -and ([DateTimeOffset]::UtcNow-$heartbeat).TotalMinutes -le 10}
    $safe=[ordered]@{status='TEXTBEE_CURRENT_DEVICE_AND_FREE_USAGE_READONLY';authentication='PASS';device_binding_matches=$true;device_enabled=$d.enabled;recent_heartbeat_observed=$recent;heartbeat_window_minutes=10;online_status_basis='HEARTBEAT_OBSERVATION_ONLY';free_plan_verified=$true;usage=$windows;account_email_verification='NOT_EXPOSED_BY_THESE_ENDPOINTS';sim_sms_delivery='NOT_TESTED';get_requests=$count;sms_sent=0;production_changed=$false;automatic_retry=$false}
    Write-TextBeeExclusive $result ([Text.UTF8Encoding]::new($false).GetBytes(($safe|ConvertTo-Json -Depth 5 -Compress))) $sid
    $safe|ConvertTo-Json -Depth 5 -Compress
}catch{
    $known=@('KEY_FORMAT_REQUIRED','KEY_PREFIX_MISMATCH','PRIVATE_PATH_REQUIRED','PRIVATE_ACL_REQUIRED','FIXED_GET_REQUIRED','FIXED_JSON_RESPONSE_REQUIRED','RESPONSE_BOUND_REQUIRED','NORMAL_OWNER_SESSION_REQUIRED','PRESERVE_EXISTING_PRIVATE_BINDING','BINDING_PIN_REQUIRED','BINDING_PIN_CHANGED','BINDING_SCOPE_CHANGED','NORMAL_TLS_VALIDATION_REQUIRED','PRESERVE_PREVIOUS_GET_NO_RETRY','DEVICE_AUTHENTICATION_NOT_CONFIRMED','CURRENT_DEVICE_RESPONSE_MISMATCH','FREE_USAGE_NOT_CONFIRMED','FREE_PLAN_NOT_CONFIRMED','USAGE_VALUES_INVALID','USAGE_VALUES_INCONSISTENT')
    $code=if($known -ccontains $_.Exception.Message){$_.Exception.Message}else{'PRIVATE_OR_HTTP_OPERATION_UNCONFIRMED'}
    $safe=[ordered]@{status='TEXTBEE_CURRENT_STOP_PRESERVE';scope='PRIVATE_STORE_OR_FIXED_READONLY_GET';phase=$phase;code=$code;device_http_status=$deviceStatus;usage_http_status=$usageStatus;get_attempts_reserved=$reserved;get_requests=$count;sms_sent=0;credentials_printed=$false;automatic_retry=$false;production_changed=$false}
    # Exception strings, remote bodies, request headers and credentials are deliberately omitted.
    if($reserved -and -not(Test-Path -LiteralPath $result)){try{Write-TextBeeExclusive $result ([Text.UTF8Encoding]::new($false).GetBytes(($safe|ConvertTo-Json -Compress))) $sid}catch{}}
    $safe|ConvertTo-Json -Compress;exit 1
}finally{
    if($null -ne $bytes){[Array]::Clear($bytes,0,$bytes.Length)}
    foreach($obj in @($secure,$client,$handler)){if($null -ne $obj){$obj.Dispose()}};$key=$null
}
