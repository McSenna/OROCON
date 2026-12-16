param([Parameter(Mandatory=$true)][string]$SourceRoot)
$ErrorActionPreference='Stop'
$file=Join-Path $SourceRoot 'tools/textbee-current-private.ps1'
$tokens=$null;$errors=$null;$ast=[Management.Automation.Language.Parser]::ParseFile($file,[ref]$tokens,[ref]$errors)
if($errors.Count){throw 'SCRIPT_SYNTAX_FAILED'}
Add-Type -AssemblyName System.Net.Http
$functions=@($ast.FindAll({param($node)$node -is [Management.Automation.Language.FunctionDefinitionAst]},$false))
$reader=@($functions|Where-Object Name -eq 'Read-TextBeeJson');if($reader.Count -ne 1){throw 'FIXED_READER_REQUIRED'}
. ([ScriptBlock]::Create($reader[0].Extent.Text))
$checks=1
foreach($route in @('/api/v1/gateway/send-sms','/api/v1/gateway/devices','https://other.invalid','/api/v1/gateway/messages','/api/v1/billing/usage?extra=true')){
    $denied=$false
    try{Read-TextBeeJson $null $route 'INERT_NOT_A_KEY'}catch{if($_.Exception.Message -eq 'FIXED_GET_REQUIRED'){$denied=$true}}
    if(-not $denied){throw 'NONALLOWLIST_ROUTE_NOT_DENIED_BEFORE_TRANSPORT'};$checks++
}
$calls=@($ast.FindAll({param($node)$node -is [Management.Automation.Language.CommandAst] -and $node.GetCommandName() -eq 'Read-TextBeeJson'},$true))
if($calls.Count -ne 2){throw 'EXACT_READONLY_REQUEST_BUDGET_REQUIRED'};$checks++
if($ast.Extent.Text -match 'HttpMethod\]::(?:Post|Put|Patch|Delete)' -or $ast.Extent.Text -match 'ServerCertificateValidationCallback\s*='){throw 'MUTATING_METHOD_OR_TLS_OVERRIDE'};$checks++
[ordered]@{status='PASS';checks=$checks;scope='AST_AND_PRETRANSPORT_ROUTE_DENIAL';credential_inputs=0;network_requests=0;sms_sent=0;actual_authentication='NOT_TESTED';private_storage_execution='NOT_TESTED'}|ConvertTo-Json -Compress
