param(
    [Parameter(Mandatory=$true)][ValidatePattern('^[a-f0-9]{64}$')][string]$ManifestSha256,
    [ValidateSet('CheckOnly','StoreReplacement','VerifyGateway')][string]$Action='CheckOnly',
    [switch]$ReplacementConfirmedUnshared,
    [ValidatePattern('^[a-f0-9]{64}$')][string]$BindingSha256
)
Set-StrictMode -Version Latest
$ErrorActionPreference='Stop'

function ConvertTo-OroTextbeeBytes([Security.SecureString]$Value) {
    if($null -eq $Value -or $Value.Length -lt 16 -or $Value.Length -gt 512){throw 'TEXTBEE_KEY_LENGTH_INVALID'}
    $pointer=[IntPtr]::Zero;$bytes=New-Object byte[] $Value.Length;$ok=$false
    try {
        $pointer=[Runtime.InteropServices.Marshal]::SecureStringToBSTR($Value)
        for($i=0;$i -lt $Value.Length;$i++){
            $c=[Runtime.InteropServices.Marshal]::ReadInt16($pointer,2*$i)
            if($c -lt 33 -or $c -gt 126){throw 'TEXTBEE_KEY_CHARACTER_INVALID'}
            $bytes[$i]=[byte]$c
        }
        $ok=$true;return ,$bytes
    } finally {
        if($pointer -ne [IntPtr]::Zero){[Runtime.InteropServices.Marshal]::ZeroFreeBSTR($pointer)}
        if(-not $ok){[Array]::Clear($bytes,0,$bytes.Length)}
    }
}
function Test-OroTextbeeMatch([byte[]]$A,[byte[]]$B) {
    if($A.Length -ne $B.Length){return $false}
    $different=0;for($i=0;$i -lt $A.Length;$i++){$different=$different -bor ($A[$i] -bxor $B[$i])}
    return $different -eq 0
}
function Write-OroTextbeeNew([string]$Path,[byte[]]$Bytes,[Security.Principal.SecurityIdentifier]$Sid) {
    $stream=[IO.FileStream]::new($Path,[IO.FileMode]::CreateNew,[IO.FileAccess]::Write,[IO.FileShare]::None)
    try{$stream.Write($Bytes,0,$Bytes.Length);$stream.Flush($true)}finally{$stream.Dispose()}
    $file=[IO.FileInfo]::new($Path);Set-OroSmtpPrivateAcl $file $Sid;Assert-OroSmtpPrivateAcl $file $Sid
}
function Get-OroTextbeeBinding([string]$Directory) {
    return [ordered]@{
        schema='oroconnect.textbee.private.v1';scope='development-get-existing-device-only';
        api_origin='https://api.textbee.dev';device_id='6a9f8aa5ccb6c727097b1473';expected_model='RMX3771';
        api_key_file=(Join-Path $Directory 'api-key.txt');
        recipient_sha256='1484458f33f63ae2c8fc41ff62886197a5b2cfd2cceb342f8bb86351ed99351d';
        sms_send_enabled=$false;production_enabled=$false;device_mutation_enabled=$false;revoke_key_enabled=$false;
        max_get_requests=1;max_sms_messages=0;automatic_retry=$false
    }
}
function ConvertTo-OroTextbeeDeviceResult([int]$Status,[object]$Json) {
    $safe=[ordered]@{http_status=$Status;api_authentication='NOT_CONFIRMED';device_id_matches=$false;model_matches=$false;device_enabled=$null;
        gateway_radio_readiness='NOT_TESTED';sms_acceptance='NOT_TESTED';sms_delivery='NOT_TESTED';sms_sent=0;get_requests=1;automatic_retry=$false}
    if($Status -eq 200){
        $safe.device_id_matches=$Json.data._id -ceq '6a9f8aa5ccb6c727097b1473'
        $safe.model_matches=$Json.data.model -in @('RMX3771','realme RMX3771')
        if(-not $safe.device_id_matches -or -not $safe.model_matches -or $Json.data.enabled -isnot [bool]){throw 'TEXTBEE_DEVICE_RESPONSE_MISMATCH'}
        $safe.api_authentication='VERIFIED';$safe.device_enabled=$Json.data.enabled
    }
    return $safe
}

$phase='SOURCE_CHECK';$first=$null;$second=$null;$bytes=$null;$confirmation=$null
$client=$null;$handler=$null;$request=$null;$response=$null;$cancel=$null;$key=$null;$reservation=$false
$directory='C:\Users\USER\AppData\Local\oroconnect-unified-textbee'
try {
    $root=Split-Path $PSScriptRoot -Parent
    $manifest=Join-Path $root 'docs\TEXTBEE-PRIVATE-SHA256SUMS.txt'
    if((Get-FileHash -LiteralPath $manifest -Algorithm SHA256).Hash -ine $ManifestSha256){throw 'TEXTBEE_MANIFEST_MISMATCH'}
    foreach($line in [IO.File]::ReadAllLines($manifest)){
        $parts=$line -split '  ',2
        if($parts.Count -ne 2 -or $parts[0] -notmatch '^[a-f0-9]{64}$'){throw 'TEXTBEE_MANIFEST_INVALID'}
        $path=[IO.Path]::GetFullPath((Join-Path $root $parts[1]))
        if(-not $path.StartsWith($root+'\',[StringComparison]::OrdinalIgnoreCase) -or
            (Get-FileHash -LiteralPath $path -Algorithm SHA256).Hash -ine $parts[0]){throw 'TEXTBEE_SOURCE_CHANGED'}
    }
    $phase='OWNER_CONTEXT'
    $me=[Security.Principal.WindowsIdentity]::GetCurrent();$sid=$me.User
    if($PSVersionTable.PSVersion.Major -ne 5 -or $PSVersionTable.PSEdition -ne 'Desktop' -or
        $sid.Value -ne 'S-1-5-21-525161491-3375695521-667585846-1001' -or $me.Owner.Value -ne $sid.Value -or
        ([Security.Principal.WindowsPrincipal]::new($me)).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator) -or
        [Environment]::GetFolderPath([Environment+SpecialFolder]::LocalApplicationData) -ine 'C:\Users\USER\AppData\Local') {throw 'TEXTBEE_NORMAL_USER_REQUIRED'}
    # Reuse ONLY the reviewed ACL/path function declarations. Never run SMTP main.
    $helper=Join-Path $PSScriptRoot 'store-smtp-secret-recovery.ps1';$tokens=$null;$errors=$null
    $ast=[Management.Automation.Language.Parser]::ParseFile($helper,[ref]$tokens,[ref]$errors)
    if($errors.Count){throw 'TEXTBEE_ACL_SOURCE_INVALID'}
    $functions=@($ast.FindAll({param($n)$n -is [Management.Automation.Language.FunctionDefinitionAst]},$false))
    if($functions.Count -ne 4){throw 'TEXTBEE_ACL_SOURCE_INVALID'}
    foreach($fn in $functions){if($fn.Name -in @('Assert-OroSmtpNoReparse','Set-OroSmtpPrivateAcl','Assert-OroSmtpPrivateAcl')){. ([ScriptBlock]::Create($fn.Extent.Text))}}
    Assert-OroSmtpNoReparse $directory
    $secret=Join-Path $directory 'api-key.txt';$bindingFile=Join-Path $directory 'binding.json'
    if($Action -in @('CheckOnly','StoreReplacement')) {
        if(Test-Path -LiteralPath $directory){throw 'TEXTBEE_DESTINATION_EXISTS_PRESERVE'}
        if($Action -eq 'CheckOnly'){
            Write-Output 'TEXTBEE_PRIVATE_STORAGE_PREFLIGHT_PASS_NO_FILES_NO_NETWORK';exit 0
        }
        if(-not $ReplacementConfirmedUnshared){throw 'TEXTBEE_UNSHARED_REPLACEMENT_CONFIRMATION_REQUIRED'}
        $phase='FIRST_HIDDEN_INPUT';$first=Read-Host 'NEW unshared TextBee integration key (hidden; NOT the key pasted in chat)' -AsSecureString
        $bytes=ConvertTo-OroTextbeeBytes $first
        $phase='SECOND_HIDDEN_INPUT';$second=Read-Host 'Enter the same NEW key again (hidden)' -AsSecureString
        $confirmation=ConvertTo-OroTextbeeBytes $second
        if(-not (Test-OroTextbeeMatch $bytes $confirmation)){throw 'TEXTBEE_KEY_CONFIRMATION_MISMATCH'}
        $phase='EXCLUSIVE_PRIVATE_STORAGE'
        $dir=New-Item -ItemType Directory -Path $directory -ErrorAction Stop
        Set-OroSmtpPrivateAcl $dir $sid;Assert-OroSmtpPrivateAcl $dir $sid;Assert-OroSmtpNoReparse $directory
        Write-OroTextbeeNew $secret $bytes $sid
        $encoded=[Text.UTF8Encoding]::new($false).GetBytes(((Get-OroTextbeeBinding $directory)|ConvertTo-Json -Compress)+"`n")
        Write-OroTextbeeNew $bindingFile $encoded $sid
        Write-Output ('TEXTBEE_BINDING_SHA256='+(Get-FileHash -LiteralPath $bindingFile -Algorithm SHA256).Hash.ToLowerInvariant())
        Write-Output 'TEXTBEE_PRIVATE_KEY_STORED_SAME_DEVICE_NO_NETWORK'
        Write-Output 'TEXTBEE_AUTHENTICATION_NOT_TESTED_NO_SMS';exit 0
    }
    $phase='PRIVATE_BINDING'
    if(-not $BindingSha256){throw 'TEXTBEE_BINDING_PIN_REQUIRED'}
    Assert-OroSmtpPrivateAcl ([IO.DirectoryInfo]::new($directory)) $sid
    foreach($file in @($secret,$bindingFile)){Assert-OroSmtpNoReparse $file;Assert-OroSmtpPrivateAcl ([IO.FileInfo]::new($file)) $sid}
    if((Get-Item -LiteralPath $secret).Length -lt 16 -or (Get-Item -LiteralPath $secret).Length -gt 512 -or
       (Get-Item -LiteralPath $bindingFile).Length -gt 4096 -or
       (Get-FileHash -LiteralPath $bindingFile -Algorithm SHA256).Hash -ine $BindingSha256){throw 'TEXTBEE_PRIVATE_BINDING_MISMATCH'}
    $actual=[IO.File]::ReadAllText($bindingFile)|ConvertFrom-Json
    $expected=Get-OroTextbeeBinding $directory
    if(@($actual.PSObject.Properties).Count -ne $expected.Count){throw 'TEXTBEE_PRIVATE_BINDING_MISMATCH'}
    foreach($name in $expected.Keys){if($actual.$name -cne $expected[$name]){throw 'TEXTBEE_PRIVATE_BINDING_MISMATCH'}}
    if([Net.ServicePointManager]::ServerCertificateValidationCallback){throw 'TEXTBEE_CUSTOM_TLS_CALLBACK_REFUSED'}
    $phase='EXCLUSIVE_GET_RESERVATION';$attempt=Join-Path $directory 'GET-ATTEMPT.json';$resultFile=Join-Path $directory 'GET-RESULT.json'
    if((Test-Path -LiteralPath $attempt) -or (Test-Path -LiteralPath $resultFile)){throw 'TEXTBEE_GET_ALREADY_ATTEMPTED_NO_RETRY'}
    $record=[ordered]@{scope='ONE_GET_EXISTING_DEVICE_NO_SMS';device_id=$expected.device_id;binding_sha256=$BindingSha256;utc=[DateTime]::UtcNow.ToString('o');automatic_retry=$false}
    Write-OroTextbeeNew $attempt ([Text.UTF8Encoding]::new($false).GetBytes(($record|ConvertTo-Json -Compress)+"`n")) $sid;$reservation=$true
    $phase='ONE_AUTHENTICATED_GET'
    # All private ACL/source/binding/attempt guards precede the ONLY key read.
    $bytes=[IO.File]::ReadAllBytes($secret)
    foreach($b in $bytes){if($b -lt 33 -or $b -gt 126){throw 'TEXTBEE_KEY_CHARACTER_INVALID'}}
    $key=[Text.Encoding]::ASCII.GetString($bytes)
    Add-Type -AssemblyName System.Net.Http
    [Net.ServicePointManager]::SecurityProtocol=[Net.SecurityProtocolType]::Tls12
    $handler=[Net.Http.HttpClientHandler]::new();$handler.AllowAutoRedirect=$false;$handler.UseProxy=$false;$handler.UseCookies=$false;$handler.UseDefaultCredentials=$false
    $client=[Net.Http.HttpClient]::new($handler);$client.Timeout=[TimeSpan]::FromSeconds(15)
    $request=[Net.Http.HttpRequestMessage]::new([Net.Http.HttpMethod]::Get,('https://api.textbee.dev/api/v1/gateway/devices/'+$expected.device_id))
    $request.Headers.Add('x-api-key',$key);$request.Headers.UserAgent.ParseAdd('OroConnect-ReadOnly-DeviceCheck/1.0')
    $cancel=[Threading.CancellationTokenSource]::new();$cancel.CancelAfter(15000)
    $response=$client.SendAsync($request,[Net.Http.HttpCompletionOption]::ResponseHeadersRead,$cancel.Token).GetAwaiter().GetResult()
    $status=[int]$response.StatusCode
    $json=$null
    if($status -eq 200){
        if($response.Content.Headers.ContentType.MediaType -cne 'application/json'){throw 'TEXTBEE_UNEXPECTED_RESPONSE'}
        $stream=$response.Content.ReadAsStreamAsync().GetAwaiter().GetResult();$buffer=New-Object byte[] 4096;$body=[IO.MemoryStream]::new()
        try{do{$n=$stream.ReadAsync($buffer,0,$buffer.Length,$cancel.Token).GetAwaiter().GetResult();if($body.Length+$n -gt 32768){throw 'TEXTBEE_RESPONSE_TOO_LARGE'};if($n){$body.Write($buffer,0,$n)}}while($n);$json=[Text.UTF8Encoding]::new($false,$true).GetString($body.ToArray())|ConvertFrom-Json}finally{$stream.Dispose();$body.Dispose()}
    }
    $safe=ConvertTo-OroTextbeeDeviceResult $status $json
    Write-OroTextbeeNew $resultFile ([Text.UTF8Encoding]::new($false).GetBytes(($safe|ConvertTo-Json -Compress)+"`n")) $sid
    $safe|ConvertTo-Json -Compress
    if($safe.api_authentication -ne 'VERIFIED'){throw 'TEXTBEE_AUTHENTICATION_NOT_CONFIRMED'}
    Write-Output 'TEXTBEE_EXISTING_DEVICE_AUTHENTICATED_NO_SMS';exit 0
} catch {
    $known=@('TEXTBEE_KEY_LENGTH_INVALID','TEXTBEE_KEY_CHARACTER_INVALID','TEXTBEE_KEY_CONFIRMATION_MISMATCH','TEXTBEE_MANIFEST_MISMATCH',
        'TEXTBEE_MANIFEST_INVALID','TEXTBEE_SOURCE_CHANGED','TEXTBEE_NORMAL_USER_REQUIRED','TEXTBEE_ACL_SOURCE_INVALID',
        'TEXTBEE_DESTINATION_EXISTS_PRESERVE','TEXTBEE_UNSHARED_REPLACEMENT_CONFIRMATION_REQUIRED','TEXTBEE_BINDING_PIN_REQUIRED',
        'TEXTBEE_PRIVATE_BINDING_MISMATCH','TEXTBEE_CUSTOM_TLS_CALLBACK_REFUSED','TEXTBEE_GET_ALREADY_ATTEMPTED_NO_RETRY',
        'TEXTBEE_UNEXPECTED_RESPONSE','TEXTBEE_RESPONSE_TOO_LARGE','TEXTBEE_DEVICE_RESPONSE_MISMATCH','TEXTBEE_AUTHENTICATION_NOT_CONFIRMED')
    $code=if($known -ccontains $_.Exception.Message){$_.Exception.Message}else{'TEXTBEE_STORAGE_OR_READ_OPERATION_FAILED'}
    if($reservation -and -not (Test-Path -LiteralPath $resultFile)){
        try{
            $failure=[ordered]@{status='STOP_PRESERVE_NO_RETRY';phase=$phase;code=$code;get_outcome='UNVERIFIED';sms_sent=0;automatic_retry=$false}
            Write-OroTextbeeNew $resultFile ([Text.UTF8Encoding]::new($false).GetBytes(($failure|ConvertTo-Json -Compress)+"`n")) $sid
        }catch{} # Preserve even a partial receipt; never overwrite it to repair reporting.
    }
    Write-Output ('TEXTBEE_PRIVATE_STOP_PRESERVE_STATE phase='+$phase+' code='+$code+' get_reserved='+$reservation)
    exit 1
} finally {
    foreach($obj in @($first,$second,$response,$request,$client,$handler,$cancel)){if($null -ne $obj){$obj.Dispose()}}
    if($null -ne $bytes){[Array]::Clear($bytes,0,$bytes.Length)}
    if($null -ne $confirmation){[Array]::Clear($confirmation,0,$confirmation.Length)}
    $key=$null # CLR strings cannot be guaranteed zeroed; never passed to argv/env/logs.
}
