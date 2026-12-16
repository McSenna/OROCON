param([Parameter(Mandatory=$true)][string]$SourceRoot)
$ErrorActionPreference='Stop';Set-StrictMode -Version Latest;Add-Type -AssemblyName System.Net.Http
$t=$null;$e=$null;$a=[Management.Automation.Language.Parser]::ParseFile((Join-Path $SourceRoot 'tools/textbee-live-single-test.ps1'),[ref]$t,[ref]$e);if($e.Count){throw 'SINGLE_TEST_PARSE_FAILED'}
$checks=[Collections.Generic.List[bool]]::new();function T([bool]$v){if(-not $v){throw 'SINGLE_TEST_OFFLINE_CHECK_FAILED'};$checks.Add($true)}
foreach($name in @('Invoke-SmsFixedHttp','Assert-SmsFreeUsage','Assert-SmsDeviceForTest')){$f=@($a.FindAll({param($n)$n -is [Management.Automation.Language.FunctionDefinitionAst] -and $n.Name -eq $name},$false));T ($f.Count -eq 1);. ([ScriptBlock]::Create($f[0].Extent.Text))}
Add-Type -ReferencedAssemblies System.Net.Http -TypeDefinition @'
using System;
using System.Net;
using System.Net.Http;
using System.Threading;
using System.Threading.Tasks;
public class OroSingleSmsInertHandler : HttpMessageHandler {
 public int Calls=0; public string Method,Uri,Key,Idempotency,Body;
 protected override Task<HttpResponseMessage> SendAsync(HttpRequestMessage r,CancellationToken c) {
  Calls++; Method=r.Method.Method; Uri=r.RequestUri.AbsoluteUri; Key=String.Join("",r.Headers.GetValues("x-api-key"));
  if(r.Headers.Contains("Idempotency-Key"))Idempotency=String.Join("",r.Headers.GetValues("Idempotency-Key"));
  Body=r.Content==null?null:r.Content.ReadAsStringAsync().Result;
  return Task.FromResult(new HttpResponseMessage(HttpStatusCode.OK){Content=new StringContent("{\"data\":{\"success\":true}}",System.Text.Encoding.UTF8,"application/json")});
 }
}
'@
$h=[OroSingleSmsInertHandler]::new();$client=[Net.Http.HttpClient]::new($h);$fake='txb_AbC9'+('a'*28)
try{
    $r=Invoke-SmsFixedHttp $client $fake 'GET' '/api/v1/gateway/devices/6a6d640525b54ad14b3948a5';T ($r.status -eq 200 -and $h.Calls -eq 1 -and $h.Key -ceq $fake)
    $r=Invoke-SmsFixedHttp $client $fake 'GET' '/api/v1/billing/usage';T ($h.Calls -eq 2 -and $h.Method -ceq 'GET')
    $body='{"deviceId":"6a6d640525b54ad14b3948a5","recipients":["+639000000000"],"message":"FICTIONAL OFFLINE"}';$id='oro-test-'+('a'*64)
    $r=Invoke-SmsFixedHttp $client $fake 'POST' '/api/v1/gateway/send-sms' $body $id;T ($h.Calls -eq 3 -and $h.Idempotency -ceq $id -and $h.Body -ceq $body -and $h.Method -ceq 'POST')
    $r=Invoke-SmsFixedHttp $client $fake 'GET' ('/api/v1/gateway/devices/6a6d640525b54ad14b3948a5/sms-batch/'+('b'*24));T ($h.Calls -eq 4)
    foreach($args in @(@('POST','/api/v1/gateway/send-sms','{}',''),@('DELETE','/api/v1/gateway/devices/6a6d640525b54ad14b3948a5','',''),@('GET','/api/v1/gateway/messages','',''),@('GET','https://other.invalid','',''),@('POST','/api/v1/gateway/send-bulk-sms','{}',$id))){$denied=$false;try{Invoke-SmsFixedHttp $client $fake $args[0] $args[1] $args[2] $args[3]}catch{$denied=$_.Exception.Message -ceq 'FIXED_SINGLE_TEST_ROUTE_REQUIRED'};T ($denied -and $h.Calls -eq 4)}
    $usage=[pscustomobject]@{plan=[pscustomobject]@{name='free';price=$null;interval=$null};status='active';paymentHold=$false;messages=[pscustomobject]@{today=[pscustomobject]@{used=4;remaining=46;limit=50};period=[pscustomobject]@{used=4;remaining=296;limit=300}}}
    Assert-SmsFreeUsage $usage;T $true
    $usage.messages.today.used=50;$usage.messages.today.remaining=0;$denied=$false;try{Assert-SmsFreeUsage $usage}catch{$denied=$_.Exception.Message -ceq 'ONE_SMS_ALLOWANCE_REQUIRED'};T $denied
    $usage.messages.today.used=4;$usage.messages.today.remaining=46;$usage.plan.name='pro';$denied=$false;try{Assert-SmsFreeUsage $usage}catch{$denied=$_.Exception.Message -ceq 'FREE_PLAN_REQUIRED'};T $denied
    $postCalls=@($a.FindAll({param($n)$n -is [Management.Automation.Language.CommandAst] -and $n.GetCommandName() -eq 'Invoke-SmsFixedHttp' -and $n.Extent.Text -match "'POST'"},$true));T ($postCalls.Count -eq 1)
    T ($a.Extent.Text.IndexOf("throw 'SEPARATE_OWNER_CONFIRMATION_REQUIRED'") -lt $a.Extent.Text.IndexOf('[IO.File]::ReadAllBytes($keyFile)'))
    T ($a.Extent.Text.IndexOf('Write-SmsExclusive $attemptFile') -lt $a.Extent.Text.IndexOf("'ONE_APPROVED_POST'"))
    T ($a.Extent.Text -notmatch 'Set-ExecutionPolicy|ServerCertificateValidationCallback\s*=|Thread.*Sleep|Start-Sleep')
    T ($a.Extent.Text -match 'PRESERVE_PREVIOUS_TEST_NO_RESEND' -and $a.Extent.Text -match 'PRESERVE_PREVIOUS_RECEIPT_NO_RETRY')
    $device='6a6d640525b54ad14b3948a5';$response=@{status=200;server_epoch=([DateTimeOffset]::Parse('2026-12-11T04:00:00Z')).ToUnixTimeSeconds();json=[pscustomobject]@{data=[pscustomobject]@{_id=$device;model='23106RN0DA';enabled=$true;heartbeatEnabled=$true;lastHeartbeat='2026-12-11T03:59:00Z'}}}
    Assert-SmsDeviceForTest $response $device;T $true
    foreach($last in @('2026-12-10T22:00:00Z','2026-12-11T04:01:00Z')){$response.json.data.lastHeartbeat=$last;$denied=$false;try{Assert-SmsDeviceForTest $response $device}catch{$denied=$_.Exception.Message -ceq 'FRESH_PHONE_HEARTBEAT_REQUIRED'};T $denied}
    $response.server_epoch=$null;$denied=$false;try{Assert-SmsDeviceForTest $response $device}catch{$denied=$_.Exception.Message -ceq 'FRESH_PHONE_HEARTBEAT_REQUIRED'};T $denied
    T ($a.Extent.Text -match 'PROVEN_ZERO_POST_HEARTBEAT_STOP_REQUIRED' -and $a.Extent.Text -match 'PRESERVE_PREVIOUS_CONTINUATION_NO_RETRY')
}finally{$client.Dispose();$h.Dispose()}
[ordered]@{status='PASS';checks=$checks.Count;scope='REAL_DOTNET_HTTP_WITH_IN_MEMORY_HANDLER_AND_APPROVAL_GUARDS';provider_requests=0;sms_sent=0;real_keys_read=$false;physical_delivery_tested=$false}|ConvertTo-Json -Compress
