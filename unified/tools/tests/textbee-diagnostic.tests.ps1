param([Parameter(Mandatory=$true)][string]$SourceRoot)
$ErrorActionPreference='Stop';Set-StrictMode -Version Latest;Add-Type -AssemblyName System.Net.Http
$t=$null;$e=$null;$a=[Management.Automation.Language.Parser]::ParseFile((Join-Path $SourceRoot 'tools/textbee-diagnose-attempt.ps1'),[ref]$t,[ref]$e);if($e.Count){throw 'DIAGNOSTIC_SYNTAX_REQUIRED'}
$f=@($a.FindAll({param($n)$n -is [Management.Automation.Language.FunctionDefinitionAst] -and $n.Name -eq 'Get-DiagnosticTextBee'},$false));if($f.Count -ne 1){throw 'EXACT_DIAGNOSTIC_GET_REQUIRED'};. ([ScriptBlock]::Create($f[0].Extent.Text))
$checks=[Collections.Generic.List[bool]]::new();function D([bool]$v){if(-not $v){throw 'DIAGNOSTIC_OFFLINE_CHECK_FAILED'};$checks.Add($true)}
Add-Type -ReferencedAssemblies System.Net.Http -TypeDefinition @'
using System;
using System.Net;
using System.Net.Http;
using System.Threading;
using System.Threading.Tasks;
public class OroReadDiagnosticInertHandler : HttpMessageHandler {
 public int Calls=0; public string Key;
 protected override Task<HttpResponseMessage> SendAsync(HttpRequestMessage r,CancellationToken c) {
  if(r.Method!=HttpMethod.Get)throw new Exception("INERT_GET_ONLY");
  Calls++;Key=String.Join("",r.Headers.GetValues("x-api-key"));
  return Task.FromResult(new HttpResponseMessage(HttpStatusCode.OK){Content=new StringContent("{\"data\":{}}",System.Text.Encoding.UTF8,"application/json")});
 }
}
'@
$h=[OroReadDiagnosticInertHandler]::new();$c=[Net.Http.HttpClient]::new($h);$fake='PUBLIC_FICTIONAL_TOKEN'
try{
    foreach($route in @('/api/v1/gateway/devices/6a6d640525b54ad14b3948a5','/api/v1/billing/usage',('/api/v1/gateway/devices/6a6d640525b54ad14b3948a5/sms-batch/'+('a'*24)))){$v=Get-DiagnosticTextBee $c $fake $route;D ($v.status -eq 200 -and $h.Key -ceq $fake)}
    foreach($route in @('/api/v1/gateway/send-sms','/api/v1/gateway/messages','https://other.invalid','/api/v1/gateway/devices/other','/api/v1/billing/usage?secret=1')){$denied=$false;try{Get-DiagnosticTextBee $c $fake $route}catch{$denied=$_.Exception.Message -ceq 'FIXED_DIAGNOSTIC_GET_REQUIRED'};D ($denied -and $h.Calls -eq 3)}
    D ($a.Extent.Text -notmatch 'HttpMethod\]::(?:Post|Put|Patch|Delete)|Set-ExecutionPolicy|ServerCertificateValidationCallback\s*=')
    $calls=@($a.FindAll({param($n)$n -is [Management.Automation.Language.CommandAst] -and $n.GetCommandName() -eq 'Get-DiagnosticTextBee'},$true));D ($calls.Count -eq 3)
    D ($a.Extent.Text.IndexOf("throw 'NORMAL_REGISTERED_OWNER_REQUIRED'") -lt $a.Extent.Text.IndexOf('[IO.File]::ReadAllBytes($oroKeyFile)'))
    D ($a.Extent.Text -match 'PRESERVE_PREVIOUS_DIAGNOSTIC_NO_RETRY')
}finally{$c.Dispose();$h.Dispose()}
[ordered]@{status='PASS';checks=$checks.Count;scope='REAL_DOTNET_IN_MEMORY_GET_ONLY_AND_DIAGNOSTIC_BUDGET';provider_requests=0;sms_sent=0;real_keys_read=$false}|ConvertTo-Json -Compress
