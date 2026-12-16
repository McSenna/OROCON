param(
    [ValidateSet('Send','Receipt','ExplainStop','ContinueZeroPost')][string]$Action='Send',
    [Parameter(Mandatory=$true)][ValidatePattern('\A[a-f0-9]{64}\z')][string]$ApprovedPlanSha256,
    [switch]$OwnerConfirmedOneSms
)
Set-StrictMode -Version Latest;$ErrorActionPreference='Stop'
function Assert-SmsPrivate([string]$Path,[Security.Principal.SecurityIdentifier]$Sid){
    $i=Get-Item -LiteralPath $Path -Force;$a=Get-Acl -LiteralPath $Path
    if($i.Attributes -band [IO.FileAttributes]::ReparsePoint -or -not $a.AreAccessRulesProtected -or $a.GetOwner([Security.Principal.SecurityIdentifier]).Value -cne $Sid.Value){throw 'PRIVATE_OWNER_CUSTODY_REQUIRED'}
    foreach($r in $a.GetAccessRules($true,$true,[Security.Principal.SecurityIdentifier])){if($r.AccessControlType -eq 'Allow' -and $r.IdentityReference.Value -cne $Sid.Value){throw 'PRIVATE_OWNER_CUSTODY_REQUIRED'}}
}
function Write-SmsExclusive([string]$Path,$Value,[Security.Principal.SecurityIdentifier]$Sid){
    $bytes=[Text.UTF8Encoding]::new($false).GetBytes(($Value|ConvertTo-Json -Depth 6 -Compress));$f=[IO.FileStream]::new($Path,[IO.FileMode]::CreateNew,[IO.FileAccess]::Write,[IO.FileShare]::None)
    try{$f.Write($bytes,0,$bytes.Length);$f.Flush($true)}finally{$f.Dispose();[Array]::Clear($bytes,0,$bytes.Length)}
    $a=[Security.AccessControl.FileSecurity]::new();$a.SetOwner($Sid);$a.SetAccessRuleProtection($true,$false);$a.AddAccessRule([Security.AccessControl.FileSystemAccessRule]::new($Sid,'FullControl','Allow'));Set-Acl -LiteralPath $Path -AclObject $a;Assert-SmsPrivate $Path $Sid
}
function Invoke-SmsFixedHttp([Net.Http.HttpClient]$Client,[string]$Key,[string]$Method,[string]$Route,[string]$Body='',[string]$Idempotency=''){
    $device='/api/v1/gateway/devices/6a6d640525b54ad14b3948a5'
    if(-not (($Method -ceq 'GET' -and ($Route -ceq $device -or $Route -ceq '/api/v1/billing/usage' -or $Route -cmatch '\A/api/v1/gateway/devices/6a6d640525b54ad14b3948a5/sms-batch/[a-f0-9]{24}\z')) -or ($Method -ceq 'POST' -and $Route -ceq '/api/v1/gateway/send-sms' -and $Idempotency -cmatch '\Aoro-test-[a-f0-9]{64}\z'))){throw 'FIXED_SINGLE_TEST_ROUTE_REQUIRED'}
    $request=[Net.Http.HttpRequestMessage]::new([Net.Http.HttpMethod]::new($Method),'https://api.textbee.dev'+$Route);$response=$null;$cancel=[Threading.CancellationTokenSource]::new()
    try{
        $request.Headers.Add('x-api-key',$Key);$request.Headers.Add('Cache-Control','no-store');$request.Headers.UserAgent.ParseAdd('OroConnect-OneApprovedSmsTest/1.0')
        if($Method -ceq 'POST'){$request.Headers.Add('Idempotency-Key',$Idempotency);$request.Content=[Net.Http.StringContent]::new($Body,[Text.Encoding]::UTF8,'application/json')}
        $cancel.CancelAfter(15000);$response=$Client.SendAsync($request,[Net.Http.HttpCompletionOption]::ResponseHeadersRead,$cancel.Token).GetAwaiter().GetResult()
        if([int]$response.StatusCode -ne 200){return @{status=[int]$response.StatusCode;json=$null}}
        if($response.Content.Headers.ContentType.MediaType -cne 'application/json'){throw 'JSON_RESPONSE_REQUIRED'}
        $stream=$response.Content.ReadAsStreamAsync().GetAwaiter().GetResult();$memory=[IO.MemoryStream]::new();$buffer=New-Object byte[] 4096
        try{do{$n=$stream.ReadAsync($buffer,0,$buffer.Length,$cancel.Token).GetAwaiter().GetResult();if($memory.Length+$n -gt 65536){throw 'RESPONSE_BOUND_REQUIRED'};if($n){$memory.Write($buffer,0,$n)}}while($n);$v=[Text.UTF8Encoding]::new($false,$true).GetString($memory.ToArray())|ConvertFrom-Json}finally{$stream.Dispose();$memory.Dispose()}
        $serverEpoch=$null;if($null -ne $response.Headers.Date){$serverEpoch=([DateTimeOffset]$response.Headers.Date).ToUnixTimeSeconds()}
        return @{status=200;json=$v;server_epoch=$serverEpoch}
    }finally{if($null -ne $response){$response.Dispose()};$request.Dispose();$cancel.Dispose()}
}
function Assert-SmsFreeUsage($Usage){
    if($Usage.plan.name -cne 'free' -or $null -ne $Usage.plan.price -or $null -ne $Usage.plan.interval -or $Usage.status -cne 'active' -or $Usage.paymentHold -ne $false){throw 'FREE_PLAN_REQUIRED'}
    foreach($pair in @(@('today',50),@('period',300))){$w=$Usage.messages.($pair[0]);if($w.used -isnot [int] -or $w.remaining -isnot [int] -or $w.limit -ne $pair[1] -or $w.used -lt 0 -or $w.remaining -ne [Math]::Max(0,$w.limit-$w.used) -or $w.remaining -lt 1){throw 'ONE_SMS_ALLOWANCE_REQUIRED'}}
}
function Assert-SmsDeviceForTest($Response,[string]$Device){
    if($Response.status -ne 200){throw 'DEVICE_AUTHENTICATION_UNCONFIRMED'}
    $d=$Response.json.data;$heartbeat=[DateTimeOffset]::MinValue
    if($d._id -cne $Device -or $d.model -cne '23106RN0DA' -or $d.enabled -ne $true -or $d.heartbeatEnabled -ne $true -or $null -eq $Response.server_epoch -or -not [DateTimeOffset]::TryParse([string]$d.lastHeartbeat,[ref]$heartbeat)){throw 'FRESH_PHONE_HEARTBEAT_REQUIRED'}
    # The TLS-protected provider Date and server-stored heartbeat share a clock.
    # A laptop clock offset must not misclassify an otherwise fresh phone.
    $age=($Response.server_epoch-$heartbeat.ToUnixTimeSeconds())/60
    if($age -lt 0 -or $age -gt 10){throw 'FRESH_PHONE_HEARTBEAT_REQUIRED'}
}
$bytes=$null;$key=$null;$handler=$null;$client=$null;$phase='OWNER_CONTEXT';$gets=0;$posts=0;$reserved=$false;$resultFile=$null;$root=$null;$sid=$null
try{
    $sendAction=$Action -cin @('Send','ContinueZeroPost')
    if($sendAction -and -not $OwnerConfirmedOneSms){throw 'SEPARATE_OWNER_CONFIRMATION_REQUIRED'}
    $identity=[Security.Principal.WindowsIdentity]::GetCurrent();$sid=$identity.User
    if($sid.Value -cne 'S-1-5-21-525161491-3375695521-667585846-1001' -or ([Security.Principal.WindowsPrincipal]::new($identity)).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)){throw 'NORMAL_REGISTERED_OWNER_REQUIRED'}
    $root=Join-Path ([Environment]::GetFolderPath([Environment+SpecialFolder]::LocalApplicationData)) 'oroconnect-textbee-current-redmi';Assert-SmsPrivate $root $sid
    $planFile=Join-Path $root 'SMS-TEST-PLAN-r1.PRIVATE.json';$bindingFile=Join-Path $root 'binding.PRIVATE.json';$keyFile=Join-Path $root 'api-key.PRIVATE.txt'
    foreach($file in @($planFile,$bindingFile,$keyFile)){Assert-SmsPrivate $file $sid}
    if((Get-Item -LiteralPath $planFile).Length -gt 8192 -or (Get-Item -LiteralPath $bindingFile).Length -gt 4096 -or (Get-Item -LiteralPath $keyFile).Length -ne 36){throw 'PRIVATE_FILE_BOUND_REQUIRED'}
    $bindingPin='4a8f3ec9e2bfe146c2906bdfaf497ae8c79476a57436c0b7a50d0766c8c9d2b3'
    if((Get-FileHash -LiteralPath $bindingFile -Algorithm SHA256).Hash.ToLowerInvariant() -cne $bindingPin -or (Get-FileHash -LiteralPath $planFile -Algorithm SHA256).Hash.ToLowerInvariant() -cne $ApprovedPlanSha256){throw 'APPROVED_PLAN_AND_BINDING_PIN_REQUIRED'}
    $p=[IO.File]::ReadAllText($planFile)|ConvertFrom-Json
    $fixedMessage='OroConnect authorized SMS delivery test. Reference ORO-SMS-TEST-20261211-01. No action or reply is required.'
    if($p.schema -cne 'oroconnect-single-sms-test.v1' -or $p.binding_sha256 -cne $bindingPin -or $p.device_id -cne '6a6d640525b54ad14b3948a5' -or $p.recipient -cnotmatch '\A\+639[0-9]{9}\z' -or $p.message -cne $fixedMessage -or $p.reference -cne 'ORO-SMS-TEST-20261211-01' -or $p.max_sms_messages -ne 1 -or $p.automatic_retry -ne $false -or $p.production_enabled -ne $false -or $p.send_authorized -ne $false -or $p.requires_separate_owner_confirmation -ne $true){throw 'SINGLE_APPROVED_TEST_SCOPE_REQUIRED'}
    $attemptFile=Join-Path $root 'SMS-TEST-ATTEMPT-r1.PRIVATE.json';$sendResult=Join-Path $root 'SMS-TEST-RESULT-r1.PRIVATE.json'
    $continuationAttempt=Join-Path $root 'SMS-TEST-CONTINUATION-ATTEMPT-r1.PRIVATE.json';$continuationResult=Join-Path $root 'SMS-TEST-CONTINUATION-RESULT-r1.PRIVATE.json'
    if($Action -ceq 'ExplainStop'){
        Assert-SmsPrivate $sendResult $sid;if((Get-Item -LiteralPath $sendResult).Length -gt 8192){throw 'PRIVATE_FILE_BOUND_REQUIRED'};$saved=[IO.File]::ReadAllText($sendResult)|ConvertFrom-Json
        if($saved.plan_sha256 -cne $ApprovedPlanSha256 -or $saved.status -cne 'SINGLE_SMS_STOP_PRESERVE_NO_RETRY' -or $saved.post_attempts -ne 0){throw 'ZERO_POST_STOP_REQUIRED'}
    }elseif($Action -ceq 'ContinueZeroPost'){
        Assert-SmsPrivate $attemptFile $sid;Assert-SmsPrivate $sendResult $sid
        if((Get-Item -LiteralPath $attemptFile).Length -gt 4096 -or (Get-Item -LiteralPath $sendResult).Length -gt 8192){throw 'PRIVATE_FILE_BOUND_REQUIRED'}
        $prior=[IO.File]::ReadAllText($sendResult)|ConvertFrom-Json
        if($prior.plan_sha256 -cne $ApprovedPlanSha256 -or $prior.status -cne 'SINGLE_SMS_STOP_PRESERVE_NO_RETRY' -or $prior.code -cne 'FRESH_PHONE_HEARTBEAT_REQUIRED' -or $prior.phase -cne 'DEVICE_GET' -or $prior.post_attempts -ne 0 -or $prior.get_requests -ne 1){throw 'PROVEN_ZERO_POST_HEARTBEAT_STOP_REQUIRED'}
        if($p.expires_at -le [DateTimeOffset]::UtcNow.ToUnixTimeSeconds()){throw 'TEST_PLAN_EXPIRED'}
        if((Test-Path -LiteralPath $continuationAttempt) -or (Test-Path -LiteralPath $continuationResult)){throw 'PRESERVE_PREVIOUS_CONTINUATION_NO_RETRY'}
        $resultFile=$continuationResult;Write-SmsExclusive $continuationAttempt @{plan_sha256=$ApprovedPlanSha256;parent_stop_sha256=(Get-FileHash -LiteralPath $sendResult -Algorithm SHA256).Hash.ToLowerInvariant();parent_post_attempts=0;max_post_attempts=1;automatic_retry=$false} $sid;$reserved=$true
    }elseif($Action -ceq 'Send'){
        if($p.expires_at -le [DateTimeOffset]::UtcNow.ToUnixTimeSeconds()){throw 'TEST_PLAN_EXPIRED'}
        if((Test-Path -LiteralPath $attemptFile) -or (Test-Path -LiteralPath $sendResult)){throw 'PRESERVE_PREVIOUS_TEST_NO_RESEND'}
        $resultFile=$sendResult;Write-SmsExclusive $attemptFile @{plan_sha256=$ApprovedPlanSha256;max_post_attempts=1;automatic_retry=$false;recipient_count=1} $sid;$reserved=$true
    }else{
        if(Test-Path -LiteralPath $continuationResult){$sendResult=$continuationResult}
        Assert-SmsPrivate $sendResult $sid;if((Get-Item -LiteralPath $sendResult).Length -gt 8192){throw 'PRIVATE_FILE_BOUND_REQUIRED'};$saved=[IO.File]::ReadAllText($sendResult)|ConvertFrom-Json
        if($saved.plan_sha256 -cne $ApprovedPlanSha256 -or $saved.provider_accepted -ne $true -or $saved.sms_batch_id -cnotmatch '\A[a-f0-9]{24}\z'){throw 'ACCEPTED_TEST_BATCH_REQUIRED'}
        $resultFile=Join-Path $root 'SMS-TEST-RECEIPT-r1.PRIVATE.json';$receiptAttempt=Join-Path $root 'SMS-TEST-RECEIPT-ATTEMPT-r1.PRIVATE.json';if((Test-Path -LiteralPath $receiptAttempt) -or (Test-Path -LiteralPath $resultFile)){throw 'PRESERVE_PREVIOUS_RECEIPT_NO_RETRY'}
        Write-SmsExclusive $receiptAttempt @{plan_sha256=$ApprovedPlanSha256;max_get_requests=1;sms_sent=0} $sid;$reserved=$true
    }
    if([Net.ServicePointManager]::ServerCertificateValidationCallback){throw 'NORMAL_TLS_REQUIRED'}
    $bytes=[IO.File]::ReadAllBytes($keyFile);$key=[Text.Encoding]::ASCII.GetString($bytes);if($key -cnotmatch '\Atxb_VZ4z[A-Za-z0-9]{28}\z'){throw 'CURRENT_KEY_PREFIX_REQUIRED'}
    Add-Type -AssemblyName System.Net.Http;$handler=[Net.Http.HttpClientHandler]::new();$handler.AllowAutoRedirect=$false;$handler.UseProxy=$false;$handler.UseCookies=$false;$handler.UseDefaultCredentials=$false;$client=[Net.Http.HttpClient]::new($handler);$client.Timeout=[TimeSpan]::FromSeconds(15)
    if($Action -ceq 'ExplainStop'){
        $phase='EXPLAIN_DEVICE_GET';$gets++;$r=Invoke-SmsFixedHttp $client $key 'GET' '/api/v1/gateway/devices/6a6d640525b54ad14b3948a5';if($r.status -ne 200){throw 'DEVICE_AUTHENTICATION_UNCONFIRMED'};$d=$r.json.data
        $heartbeat=[DateTimeOffset]::MinValue;$age=$null;if([DateTimeOffset]::TryParse([string]$d.lastHeartbeat,[ref]$heartbeat)){$age=[Math]::Round(([DateTimeOffset]::UtcNow-$heartbeat).TotalMinutes,2)}
        $serverAge=$null;$skew=$null;if($null -ne $r.server_epoch){$skew=[DateTimeOffset]::UtcNow.ToUnixTimeSeconds()-$r.server_epoch;if($heartbeat -ne [DateTimeOffset]::MinValue){$serverAge=[Math]::Round(($r.server_epoch-$heartbeat.ToUnixTimeSeconds())/60,2)}}
        [ordered]@{status='STOPPED_SMS_DEVICE_DIAGNOSIS_READONLY';device_binding_matches=($d._id -ceq $p.device_id -and $d.model -ceq '23106RN0DA');device_enabled=$d.enabled;heartbeat_enabled=$d.heartbeatEnabled;heartbeat_interval_minutes=$d.heartbeatIntervalMinutes;heartbeat_age_minutes=$age;server_heartbeat_age_minutes=$serverAge;local_clock_ahead_seconds=$skew;original_send_gate_minutes=10;previous_post_attempts=0;get_requests=1;post_attempts=0;credentials_printed=$false;production_changed=$false;automatic_retry=$false}|ConvertTo-Json -Compress;exit 0
    }
    if($sendAction){
        $phase='DEVICE_GET';$gets++;$r=Invoke-SmsFixedHttp $client $key 'GET' '/api/v1/gateway/devices/6a6d640525b54ad14b3948a5';if($r.status -ne 200){throw 'DEVICE_AUTHENTICATION_UNCONFIRMED'};$d=$r.json.data
        Assert-SmsDeviceForTest $r $p.device_id
        $phase='USAGE_GET';$gets++;$r=Invoke-SmsFixedHttp $client $key 'GET' '/api/v1/billing/usage';if($r.status -ne 200){throw 'FREE_USAGE_UNCONFIRMED'};Assert-SmsFreeUsage $r.json
        if($p.expires_at -le [DateTimeOffset]::UtcNow.ToUnixTimeSeconds()){throw 'TEST_PLAN_EXPIRED'}
        $phase='ONE_APPROVED_POST';$body=@{deviceId=$p.device_id;recipients=@($p.recipient);message=$fixedMessage}|ConvertTo-Json -Compress;$posts++
        $r=Invoke-SmsFixedHttp $client $key 'POST' '/api/v1/gateway/send-sms' $body ('oro-test-'+$ApprovedPlanSha256)
        if($r.status -ne 200 -or $r.json.data.success -ne $true -or $r.json.data.recipientCount -ne 1 -or $r.json.data.smsBatchId -cnotmatch '\A[a-f0-9]{24}\z'){throw 'PROVIDER_ACCEPTANCE_UNCONFIRMED_NO_RESEND'}
        if(($null -ne $r.json.PSObject.Properties['success'] -and $r.json.success -ne $true) -or ($null -ne $r.json.PSObject.Properties['error'] -and $r.json.error) -or ($null -ne $r.json.PSObject.Properties['errors'] -and $r.json.errors) -or ($null -ne $r.json.data.PSObject.Properties['error'] -and $r.json.data.error) -or ($null -ne $r.json.data.PSObject.Properties['errors'] -and $r.json.data.errors)){throw 'PROVIDER_ACCEPTANCE_UNCONFIRMED_NO_RESEND'}
        $safe=[ordered]@{status='ONE_SMS_PROVIDER_ACCEPTED_DELIVERY_PENDING';plan_sha256=$ApprovedPlanSha256;provider_accepted=$true;sms_batch_id=$r.json.data.smsBatchId;recipient_last_four=$p.recipient.Substring($p.recipient.Length-4);delivery_confirmed=$false;post_attempts=$posts;get_requests=$gets;automatic_retry=$false;credentials_printed=$false;production_changed=$false}
    }else{
        $phase='TEST_BATCH_RECEIPT_GET';$gets++;$route='/api/v1/gateway/devices/'+$p.device_id+'/sms-batch/'+$saved.sms_batch_id;$r=Invoke-SmsFixedHttp $client $key 'GET' $route
        if($r.status -ne 200 -or $r.json.data.batch._id -cne $saved.sms_batch_id){throw 'TEST_BATCH_RECEIPT_UNCONFIRMED'}
        $messages=@($r.json.data.messages);if($messages.Count -ne 1 -or $messages[0].recipient -cne $p.recipient){throw 'SINGLE_RECIPIENT_RECEIPT_REQUIRED'}
        $state=$messages[0].status;if($state -cnotin @('pending','dispatched','sent','delivered','failed','unknown')){$state='unknown'}
        $safe=[ordered]@{status='ONE_SMS_TEST_RECEIPT_READONLY';plan_sha256=$ApprovedPlanSha256;provider_state=$state;carrier_delivery_reported=($state -ceq 'delivered');physical_recipient_receipt='OWNER_CONFIRMATION_REQUIRED';get_requests=1;post_attempts=0;sms_sent=0;automatic_retry=$false;credentials_printed=$false;production_changed=$false}
    }
    Write-SmsExclusive $resultFile $safe $sid;$safe|ConvertTo-Json -Depth 6 -Compress
}catch{
    $code=if($_.Exception.Message -cmatch '\A[A-Z_]+\z'){$_.Exception.Message}else{'PRIVATE_OR_PROVIDER_OPERATION_UNCONFIRMED'}
    $safe=[ordered]@{status='SINGLE_SMS_STOP_PRESERVE_NO_RETRY';phase=$phase;code=$code;plan_sha256=$ApprovedPlanSha256;get_requests=$gets;post_attempts=$posts;actual_delivery='UNCONFIRMED';credentials_printed=$false;automatic_retry=$false;production_changed=$false}
    if($reserved -and $null -ne $resultFile -and -not(Test-Path -LiteralPath $resultFile)){try{Write-SmsExclusive $resultFile $safe $sid}catch{}}
    $safe|ConvertTo-Json -Compress;exit 1
}finally{if($null -ne $bytes){[Array]::Clear($bytes,0,$bytes.Length)};foreach($obj in @($client,$handler)){if($null -ne $obj){$obj.Dispose()}};$key=$null;$body=$null;$p=$null}
