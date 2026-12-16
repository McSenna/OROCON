param([Parameter(Mandatory=$true)][string]$SourceRoot)
Set-StrictMode -Version Latest
$ErrorActionPreference='Stop'
$file=Join-Path $SourceRoot 'tools/textbee-current-private.ps1'
$tokens=$null;$errors=$null;$ast=[Management.Automation.Language.Parser]::ParseFile($file,[ref]$tokens,[ref]$errors)
if($errors.Count){throw 'CREDENTIAL_HELPER_SYNTAX_FAILED'}
Add-Type -AssemblyName System.Net.Http
$functions=@($ast.FindAll({param($n)$n -is [Management.Automation.Language.FunctionDefinitionAst]},$false))
foreach($function in $functions){. ([ScriptBlock]::Create($function.Extent.Text))}
$script:checks=1
function Assert-FormatTest([bool]$Pass){if(-not $Pass){throw 'TEXTBEE_OFFLINE_FORMAT_ASSERTION'};$script:checks++}
function Assert-FormatDenied([ScriptBlock]$Call,[string]$Code){$denied=$false;try{& $Call}catch{$denied=$_.Exception.Message -ceq $Code};Assert-FormatTest $denied}
$prefixParameter=@($ast.ParamBlock.Parameters|Where-Object {$_.Name.VariablePath.UserPath -eq 'ExpectedPrefix'})
if($prefixParameter.Count -ne 1){throw 'EXACT_PREFIX_PARAMETER_REQUIRED'}
$bind=[ScriptBlock]::Create('param('+$prefixParameter[0].Extent.Text+') $ExpectedPrefix')
foreach($prefix in @('txb_VZ4z','txb_AbC9','f4c2053b','0123ABCD','test_-09')){Assert-FormatTest ((& $bind -ExpectedPrefix $prefix) -ceq $prefix)}
foreach($prefix in @('txb_','txb_VZ4zz',"txb_VZ4z`n",'txb_ VZ4',('txb_'+[char]0x200b+'Z4z'))){$denied=$false;try{$null=& $bind -ExpectedPrefix $prefix}catch{$denied=$true};Assert-FormatTest $denied}
# Public inert examples only. No real key or existing private directory is read.
$valid='txb_AbC9'+('d7'*14);$legacy='f4c2053b'+('0'*56)
foreach($text in @($valid,$legacy)){
 $secret=ConvertTo-SecureString $text -AsPlainText -Force;$bytes=$null
 try{$bytes=ConvertTo-TextBeeKeyBytes $secret $text.Substring(0,8);Assert-FormatTest ([Text.Encoding]::ASCII.GetString($bytes) -ceq $text);Assert-TextBeeKeyBytes $bytes $text.Substring(0,8);Assert-FormatTest $true}finally{$secret.Dispose();if($null -ne $bytes){[Array]::Clear($bytes,0,$bytes.Length)}}
}
$badKeys=@(
 ('txb_AbC9'+('a'*27)),('txb_AbC9'+('a'*29)),('txb_AbC9'+('_'*28)),('txb_AbC9'+('-'*28)),
 ('txb_AbC9'+('a'*27)+"`n"),('txb_AbC9'+('a'*27)+' '),'short',('a'*513),
 ('txb_AbC9'+('a'*27)+[char]0x200b),('txb_AbC9'+('a'*27)+"`r`n"),('txb_AbC9'+('a'*27)+"`t"),
 ('txb_AbC9'+('a'*27)+[char]0),('txb_AbC9'+('a'*27)+[char]0x00e9)
)
Assert-FormatTest ($badKeys.Count -eq 13)
foreach($text in $badKeys){
 $secret=ConvertTo-SecureString $text -AsPlainText -Force
 try{Assert-FormatDenied {ConvertTo-TextBeeKeyBytes $secret 'txb_AbC9'} 'KEY_FORMAT_REQUIRED'}finally{$secret.Dispose()}
}
$secret=ConvertTo-SecureString $valid -AsPlainText -Force
try{Assert-FormatDenied {ConvertTo-TextBeeKeyBytes $secret 'txb_abc9'} 'KEY_PREFIX_MISMATCH'}finally{$secret.Dispose()}
Assert-FormatDenied {Assert-TextBeeKeyBytes ([Text.Encoding]::ASCII.GetBytes($valid)) "txb_AbC9`n"} 'KEY_FORMAT_REQUIRED'

# Native filesystem/ACL roundtrip using a newly owned temporary fictional file.
$root=Join-Path ([IO.Path]::GetTempPath()) ('oroconnect-textbee-format-test-'+[guid]::NewGuid().ToString('N'))
$target=Join-Path $root 'fictional-key.txt';$fake=[Text.Encoding]::ASCII.GetBytes($valid)
try{
 $null=New-Item -ItemType Directory -Path $root;$sid=[Security.Principal.WindowsIdentity]::GetCurrent().User
 Set-TextBeePrivate $root $sid;Assert-TextBeePrivate $root $sid;Assert-FormatTest $true
 Write-TextBeeExclusive $target $fake $sid;Assert-TextBeePrivate $target $sid;Assert-FormatTest $true
 $read=[IO.File]::ReadAllBytes($target)
 try{Assert-TextBeeKeyBytes $read 'txb_AbC9';Assert-FormatTest ([Text.Encoding]::ASCII.GetString($read) -ceq $valid)}finally{[Array]::Clear($read,0,$read.Length)}
 $denied=$false;try{Write-TextBeeExclusive $target ([byte[]](1,2,3)) $sid}catch{$denied=$true};Assert-FormatTest $denied
 Assert-FormatTest ([IO.File]::ReadAllText($target) -ceq $valid)
}finally{
 [Array]::Clear($fake,0,$fake.Length)
 $resolved=[IO.Path]::GetFullPath($root);$allowed=[IO.Path]::GetFullPath([IO.Path]::GetTempPath()).TrimEnd('\')+'\oroconnect-textbee-format-test-'
 if(-not $resolved.StartsWith($allowed,[StringComparison]::OrdinalIgnoreCase)){throw 'FIXTURE_CLEANUP_SCOPE_REFUSED'}
 if(Test-Path -LiteralPath $target){Remove-Item -LiteralPath $target}
 if(Test-Path -LiteralPath $root){Remove-Item -LiteralPath $root} # Deliberately nonrecursive.
}

# Real HttpClient serialization over an in-memory handler; no socket/credential.
Add-Type -ReferencedAssemblies System.Net.Http -TypeDefinition @'
using System;
using System.Net;
using System.Net.Http;
using System.Text;
using System.Threading;
using System.Threading.Tasks;
public sealed class OroTextBeeFormatFixtureHandler : HttpMessageHandler {
 public int Calls; public string Key; public string Method; public string Uri;
 protected override Task<HttpResponseMessage> SendAsync(HttpRequestMessage request,CancellationToken token) {
  Calls++;foreach(var value in request.Headers.GetValues("x-api-key"))Key=value;
  Method=request.Method.Method;Uri=request.RequestUri.AbsoluteUri;
  return Task.FromResult(new HttpResponseMessage(HttpStatusCode.OK){Content=new StringContent("{\"data\":{\"fixture\":true}}",Encoding.UTF8,"application/json")});
 }
}
'@
$handler=[OroTextBeeFormatFixtureHandler]::new();$client=[Net.Http.HttpClient]::new($handler)
try{
 $response=Read-TextBeeJson $client '/api/v1/gateway/devices/6a6d640525b54ad14b3948a5' $valid
 Assert-FormatTest ($response.status -eq 200 -and $response.json.data.fixture -eq $true)
 Assert-FormatTest ($handler.Key -ceq $valid -and $handler.Method -ceq 'GET' -and $handler.Uri -ceq 'https://api.textbee.dev/api/v1/gateway/devices/6a6d640525b54ad14b3948a5')
 $null=Read-TextBeeJson $client '/api/v1/billing/usage' $valid;Assert-FormatTest ($handler.Calls -eq 2 -and $handler.Key -ceq $valid)
 Assert-FormatDenied {Read-TextBeeJson $client '/api/v1/gateway/send-sms' $valid} 'FIXED_GET_REQUIRED';Assert-FormatTest ($handler.Calls -eq 2)
}finally{$client.Dispose();$handler.Dispose()}
[ordered]@{status='PASS';checks=$script:checks;scope='FORMAT_SECURESTRING_NATIVE_ACL_AND_IN_MEMORY_HTTP';real_keys_read=0;real_private_binding_created=$false;network_requests=0;sms_sent=0;device_changes=0;production_changes=0}|ConvertTo-Json -Compress
