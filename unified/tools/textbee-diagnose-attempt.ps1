param([ValidateSet('ReadOnly','InspectSaved')][string]$Action='ReadOnly')
Set-StrictMode -Version Latest;$ErrorActionPreference='Stop'
$oroBytes=$null;$oroKey=$null;$oroClient=$null;$oroHandler=$null;$oroGets=0;$oroPhase='OWNER_CONTEXT'
function Assert-DiagnosticPrivate([string]$Path,[Security.Principal.SecurityIdentifier]$Sid){
    $i=Get-Item -LiteralPath $Path -Force;$a=Get-Acl -LiteralPath $Path
    if($i.Attributes -band [IO.FileAttributes]::ReparsePoint -or -not $a.AreAccessRulesProtected -or $a.GetOwner([Security.Principal.SecurityIdentifier]).Value -cne $Sid.Value){throw 'PRIVATE_OWNER_CUSTODY_REQUIRED'}
    foreach($r in $a.GetAccessRules($true,$true,[Security.Principal.SecurityIdentifier])){if($r.AccessControlType -eq 'Allow' -and $r.IdentityReference.Value -cne $Sid.Value){throw 'PRIVATE_OWNER_CUSTODY_REQUIRED'}}
}
function Read-DiagnosticJson([string]$Path,[Security.Principal.SecurityIdentifier]$Sid){Assert-DiagnosticPrivate $Path $Sid;if((Get-Item -LiteralPath $Path).Length -gt 16384){throw 'PRIVATE_FILE_BOUND_REQUIRED'};return [IO.File]::ReadAllText($Path)|ConvertFrom-Json}
function Get-DiagnosticTextBee([Net.Http.HttpClient]$Client,[string]$Key,[string]$Route){
    if($Route -cne '/api/v1/gateway/devices/6a6d640525b54ad14b3948a5' -and $Route -cne '/api/v1/billing/usage' -and $Route -cnotmatch '\A/api/v1/gateway/devices/6a6d640525b54ad14b3948a5/sms-batch/[a-f0-9]{24}\z'){throw 'FIXED_DIAGNOSTIC_GET_REQUIRED'}
    $q=[Net.Http.HttpRequestMessage]::new([Net.Http.HttpMethod]::Get,'https://api.textbee.dev'+$Route);$r=$null;$cancel=[Threading.CancellationTokenSource]::new()
    try{
        $q.Headers.Add('x-api-key',$Key);$q.Headers.UserAgent.ParseAdd('OroConnect-ReadOnly-TestDiagnosis/1.0');$cancel.CancelAfter(15000)
        $r=$Client.SendAsync($q,[Net.Http.HttpCompletionOption]::ResponseHeadersRead,$cancel.Token).GetAwaiter().GetResult();if([int]$r.StatusCode -ne 200){return @{status=[int]$r.StatusCode;json=$null}}
        if($r.Content.Headers.ContentType.MediaType -cne 'application/json'){throw 'JSON_RESPONSE_REQUIRED'}
        $stream=$r.Content.ReadAsStreamAsync().GetAwaiter().GetResult();$m=[IO.MemoryStream]::new();$buffer=New-Object byte[] 4096
        try{do{$n=$stream.ReadAsync($buffer,0,$buffer.Length,$cancel.Token).GetAwaiter().GetResult();if($m.Length+$n -gt 65536){throw 'RESPONSE_BOUND_REQUIRED'};if($n){$m.Write($buffer,0,$n)}}while($n);$v=[Text.UTF8Encoding]::new($false,$true).GetString($m.ToArray())|ConvertFrom-Json}finally{$stream.Dispose();$m.Dispose()}
        return @{status=200;json=$v}
    }finally{if($null -ne $r){$r.Dispose()};$q.Dispose();$cancel.Dispose()}
}
try{
    $oroIdentity=[Security.Principal.WindowsIdentity]::GetCurrent();$oroSid=$oroIdentity.User
    if($oroSid.Value -cne 'S-1-5-21-525161491-3375695521-667585846-1001' -or ([Security.Principal.WindowsPrincipal]::new($oroIdentity)).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)){throw 'NORMAL_REGISTERED_OWNER_REQUIRED'}
    $oroRoot=Join-Path ([Environment]::GetFolderPath([Environment+SpecialFolder]::LocalApplicationData)) 'oroconnect-textbee-current-redmi';Assert-DiagnosticPrivate $oroRoot $oroSid
    $oroBinding=Join-Path $oroRoot 'binding.PRIVATE.json';$oroPlan=Join-Path $oroRoot 'SMS-TEST-PLAN-r1.PRIVATE.json';$oroKeyFile=Join-Path $oroRoot 'api-key.PRIVATE.txt'
    foreach($p in @($oroBinding,$oroPlan,$oroKeyFile)){Assert-DiagnosticPrivate $p $oroSid}
    if((Get-FileHash -LiteralPath $oroBinding -Algorithm SHA256).Hash.ToLowerInvariant() -cne '4a8f3ec9e2bfe146c2906bdfaf497ae8c79476a57436c0b7a50d0766c8c9d2b3' -or (Get-FileHash -LiteralPath $oroPlan -Algorithm SHA256).Hash.ToLowerInvariant() -cne 'd19ea98b52dcb45d2aa07a6f3193c7934061997752dd16825c5bd8f2c1451821'){throw 'EXISTING_BINDING_AND_PLAN_PIN_REQUIRED'}
    $oroReport=[ordered]@{status='TEXTBEE_EXISTING_TEST_DIAGNOSIS_READONLY';scope='CURRENT_PRIVATE_CONTROLLED_PLAN_ONLY';attempt_record_exists=$false;send_result_exists=$false;previous_post_attempts=$null;previous_outcome='NO_RESULT_IN_THIS_HELPER';previous_stop_code=$null;provider_batch_recorded=$false;provider_states=@();earlier_legacy_attempt='NOT_INSPECTED';authentication='NOT_TESTED';device_binding_matches=$false;device_enabled=$null;heartbeat_interval_minutes=$null;heartbeat_age_minutes=$null;heartbeat_recent_within_interval=$false;free_plan_verified=$false;daily_remaining=$null;period_remaining=$null;get_requests=0;sms_sent=0;credentials_printed=$false;production_changed=$false;automatic_retry=$false}
    $oroAttempt=Join-Path $oroRoot 'SMS-TEST-ATTEMPT-r1.PRIVATE.json';$oroSendResult=Join-Path $oroRoot 'SMS-TEST-RESULT-r1.PRIVATE.json';$oroBatch=$null
    $oroReport.attempt_record_exists=Test-Path -LiteralPath $oroAttempt;$oroReport.send_result_exists=Test-Path -LiteralPath $oroSendResult
    if($oroReport.attempt_record_exists){$v=Read-DiagnosticJson $oroAttempt $oroSid;if($v.plan_sha256 -cne 'd19ea98b52dcb45d2aa07a6f3193c7934061997752dd16825c5bd8f2c1451821'){throw 'PREVIOUS_ATTEMPT_BINDING_CHANGED'}}
    if($oroReport.send_result_exists){
        $v=Read-DiagnosticJson $oroSendResult $oroSid;if($v.plan_sha256 -cne 'd19ea98b52dcb45d2aa07a6f3193c7934061997752dd16825c5bd8f2c1451821'){throw 'PREVIOUS_RESULT_BINDING_CHANGED'}
        if($v.post_attempts -is [int] -and $v.post_attempts -ge 0 -and $v.post_attempts -le 1){$oroReport.previous_post_attempts=$v.post_attempts}
        if($v.status -cin @('ONE_SMS_PROVIDER_ACCEPTED_DELIVERY_PENDING','SINGLE_SMS_STOP_PRESERVE_NO_RETRY')){$oroReport.previous_outcome=$v.status}
        $allowed=@('DEVICE_AUTHENTICATION_UNCONFIRMED','FRESH_PHONE_HEARTBEAT_REQUIRED','FREE_USAGE_UNCONFIRMED','FREE_PLAN_REQUIRED','ONE_SMS_ALLOWANCE_REQUIRED','TEST_PLAN_EXPIRED','PROVIDER_ACCEPTANCE_UNCONFIRMED_NO_RESEND','PRIVATE_OR_PROVIDER_OPERATION_UNCONFIRMED')
        if($null -ne $v.PSObject.Properties['code'] -and $v.code -cin $allowed){$oroReport.previous_stop_code=$v.code}
        if($null -ne $v.PSObject.Properties['provider_accepted'] -and $v.provider_accepted -eq $true -and $null -ne $v.PSObject.Properties['sms_batch_id'] -and $v.sms_batch_id -cmatch '\A[a-f0-9]{24}\z'){$oroBatch=$v.sms_batch_id;$oroReport.provider_batch_recorded=$true}
    }
    $oroMarker=Join-Path $oroRoot 'DIAGNOSTIC-ATTEMPT-r1.PRIVATE.json'
    if($Action -ceq 'InspectSaved'){
        $oroReport.status='TEXTBEE_EXISTING_TEST_OFFLINE_INSPECTION';$oroReport['previous_diagnostic_marker_exists']=Test-Path -LiteralPath $oroMarker
        if($oroReport.previous_diagnostic_marker_exists){$null=Read-DiagnosticJson $oroMarker $oroSid}
        $oroReport['previous_diagnostic_network_outcome']='UNCONFIRMED_NO_RESULT_RECORDED';$oroReport['api_key_read']=$false
        $oroReport|ConvertTo-Json -Depth 5 -Compress;exit 0
    }
    if(Test-Path -LiteralPath $oroMarker){throw 'PRESERVE_PREVIOUS_DIAGNOSTIC_NO_RETRY'}
    $oroFile=[IO.FileStream]::new($oroMarker,[IO.FileMode]::CreateNew,[IO.FileAccess]::Write,[IO.FileShare]::None);try{$b=[Text.Encoding]::ASCII.GetBytes('{"scope":"FIXED_DEVICE_USAGE_AND_EXISTING_TEST_BATCH_GET_ONLY","max_get_requests":3,"sms_sent":0}');$oroFile.Write($b,0,$b.Length);$oroFile.Flush($true)}finally{$oroFile.Dispose()}
    $oroAcl=[Security.AccessControl.FileSecurity]::new();$oroAcl.SetOwner($oroSid);$oroAcl.SetAccessRuleProtection($true,$false);$oroAcl.AddAccessRule([Security.AccessControl.FileSystemAccessRule]::new($oroSid,'FullControl','Allow'));Set-Acl -LiteralPath $oroMarker -AclObject $oroAcl;Assert-DiagnosticPrivate $oroMarker $oroSid
    if([Net.ServicePointManager]::ServerCertificateValidationCallback){throw 'NORMAL_TLS_REQUIRED'}
    if((Get-Item -LiteralPath $oroKeyFile).Length -ne 36){throw 'CURRENT_KEY_BOUND_REQUIRED'};$oroBytes=[IO.File]::ReadAllBytes($oroKeyFile);$oroKey=[Text.Encoding]::ASCII.GetString($oroBytes);if($oroKey -cnotmatch '\Atxb_VZ4z[A-Za-z0-9]{28}\z'){throw 'CURRENT_KEY_PREFIX_REQUIRED'}
    Add-Type -AssemblyName System.Net.Http;$oroHandler=[Net.Http.HttpClientHandler]::new();$oroHandler.AllowAutoRedirect=$false;$oroHandler.UseProxy=$false;$oroHandler.UseCookies=$false;$oroHandler.UseDefaultCredentials=$false;$oroClient=[Net.Http.HttpClient]::new($oroHandler);$oroClient.Timeout=[TimeSpan]::FromSeconds(15)
    $oroPhase='DEVICE_GET';$oroGets++;$r=Get-DiagnosticTextBee $oroClient $oroKey '/api/v1/gateway/devices/6a6d640525b54ad14b3948a5';if($r.status -ne 200){throw 'DEVICE_AUTHENTICATION_UNCONFIRMED'};$d=$r.json.data
    if($d._id -cne '6a6d640525b54ad14b3948a5' -or $d.model -cne '23106RN0DA'){throw 'CURRENT_DEVICE_MISMATCH'};$oroReport.authentication='PASS';$oroReport.device_binding_matches=$true;$oroReport.device_enabled=$d.enabled
    $heartbeat=[DateTimeOffset]::MinValue
    if($d.heartbeatIntervalMinutes -is [int] -and $d.heartbeatIntervalMinutes -gt 0 -and $d.heartbeatIntervalMinutes -le 1440){$oroReport.heartbeat_interval_minutes=$d.heartbeatIntervalMinutes}
    if([DateTimeOffset]::TryParse([string]$d.lastHeartbeat,[ref]$heartbeat)){$age=([DateTimeOffset]::UtcNow-$heartbeat).TotalMinutes;if($age -ge 0){$oroReport.heartbeat_age_minutes=[Math]::Floor($age);$grace=if($null -eq $oroReport.heartbeat_interval_minutes){45}else{[Math]::Max(45,1.5*$oroReport.heartbeat_interval_minutes)};$oroReport.heartbeat_recent_within_interval=$age -le $grace}}
    $oroPhase='USAGE_GET';$oroGets++;$r=Get-DiagnosticTextBee $oroClient $oroKey '/api/v1/billing/usage';if($r.status -ne 200){throw 'FREE_USAGE_UNCONFIRMED'};$u=$r.json
    if($u.plan.name -cne 'free' -or $null -ne $u.plan.price -or $null -ne $u.plan.interval -or $u.status -cne 'active' -or $u.paymentHold -ne $false){throw 'FREE_PLAN_REQUIRED'}
    foreach($name in @('today','period')){$w=$u.messages.$name;if($w.used -isnot [int] -or $w.limit -isnot [int] -or $w.remaining -isnot [int] -or $w.used -lt 0 -or $w.limit -lt 1 -or $w.remaining -ne [Math]::Max(0,$w.limit-$w.used)){throw 'USAGE_VALUES_INVALID'}}
    $oroReport.free_plan_verified=$true;$oroReport.daily_remaining=$u.messages.today.remaining;$oroReport.period_remaining=$u.messages.period.remaining
    if($null -ne $oroBatch){
        $oroPhase='EXISTING_TEST_BATCH_GET';$oroGets++;$r=Get-DiagnosticTextBee $oroClient $oroKey ('/api/v1/gateway/devices/6a6d640525b54ad14b3948a5/sms-batch/'+$oroBatch)
        if($r.status -ne 200 -or $r.json.data.batch._id -cne $oroBatch){throw 'EXISTING_TEST_BATCH_UNCONFIRMED'}
        foreach($m in @($r.json.data.messages)){if($m.status -cin @('pending','dispatched','sent','delivered','failed','unknown')){$oroReport.provider_states+=@($m.status)}else{$oroReport.provider_states+=@('unknown')}}
    }
    $oroReport.get_requests=$oroGets;$oroReport|ConvertTo-Json -Depth 5 -Compress
}catch{
    $code=if($_.Exception.Message -cmatch '\A[A-Z_]+\z'){$_.Exception.Message}else{'PRIVATE_OR_PROVIDER_DIAGNOSIS_UNCONFIRMED'}
    [ordered]@{status='TEXTBEE_DIAGNOSTIC_STOP_PRESERVE';phase=$oroPhase;code=$code;get_requests=$oroGets;sms_sent=0;credentials_printed=$false;production_changed=$false;automatic_retry=$false}|ConvertTo-Json -Compress;exit 1
}finally{if($null -ne $oroBytes){[Array]::Clear($oroBytes,0,$oroBytes.Length)};foreach($o in @($oroClient,$oroHandler)){if($null -ne $o){$o.Dispose()}};$oroKey=$null}
