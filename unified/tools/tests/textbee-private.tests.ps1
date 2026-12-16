Set-StrictMode -Version Latest
$ErrorActionPreference='Stop'
$sourcePath=Join-Path (Split-Path $PSScriptRoot -Parent) 'textbee-private.ps1'
$tokens=$null;$errors=$null;$ast=[Management.Automation.Language.Parser]::ParseFile($sourcePath,[ref]$tokens,[ref]$errors)
if($errors.Count){throw 'PRIVATE_TEXTBEE_SYNTAX_FAILED'}
$functions=@($ast.FindAll({param($n)$n -is [Management.Automation.Language.FunctionDefinitionAst]},$false))
if($functions.Count -ne 5){throw 'PRIVATE_TEXTBEE_FUNCTION_SET_CHANGED'}
foreach($fn in $functions){. ([ScriptBlock]::Create($fn.Extent.Text))}
$helper=Join-Path (Split-Path $PSScriptRoot -Parent) 'store-smtp-secret-recovery.ps1'
if((Get-FileHash -LiteralPath $helper -Algorithm SHA256).Hash -ine '8160732fd8eb3098179b844c3a8e23531bd210b2f6e91c50e152fa20a550fc39'){throw 'REUSED_ACL_SOURCE_CHANGED'}
$ha=[Management.Automation.Language.Parser]::ParseFile($helper,[ref]$tokens,[ref]$errors)
foreach($fn in @($ha.FindAll({param($n)$n -is [Management.Automation.Language.FunctionDefinitionAst]},$false))){if($fn.Name -in @('Assert-OroSmtpNoReparse','Set-OroSmtpPrivateAcl','Assert-OroSmtpPrivateAcl')){. ([ScriptBlock]::Create($fn.Extent.Text))}}
$script:checks=0
function Assert-TextbeeTest([bool]$Ok){if(-not $Ok){throw 'TEXTBEE_PRIVATE_OFFLINE_ASSERTION'};$script:checks++}
foreach($text in @('FICTIONAL-KEY-NOT-REAL-1234',('a'*16),('z'*512))){
    $s=ConvertTo-SecureString $text -AsPlainText -Force;$b=$null
    try{$b=ConvertTo-OroTextbeeBytes $s;Assert-TextbeeTest ([Text.Encoding]::ASCII.GetString($b) -ceq $text)}finally{$s.Dispose();if($null -ne $b){[Array]::Clear($b,0,$b.Length)}}
}
foreach($text in @('short',('a'*513),('a'*20+' '),('a'*20+[char]0x200B),('a'*20+"`n"),('a'*20+[char]0x00E9))){
    $s=ConvertTo-SecureString $text -AsPlainText -Force;$refused=$false
    try{$ignored=ConvertTo-OroTextbeeBytes $s}catch{$refused=$true}finally{$s.Dispose()}
    Assert-TextbeeTest $refused
}
Assert-TextbeeTest (Test-OroTextbeeMatch ([byte[]](1,2,3)) ([byte[]](1,2,3)))
Assert-TextbeeTest (-not (Test-OroTextbeeMatch ([byte[]](1,2,3)) ([byte[]](1,2,4))))
Assert-TextbeeTest (-not (Test-OroTextbeeMatch ([byte[]](1,2)) ([byte[]](1,2,3))))
$binding=Get-OroTextbeeBinding 'C:\fictional\private'
Assert-TextbeeTest ($binding.device_id -ceq '6a9f8aa5ccb6c727097b1473')
Assert-TextbeeTest (-not $binding.sms_send_enabled -and -not $binding.production_enabled -and -not $binding.device_mutation_enabled -and -not $binding.revoke_key_enabled)
Assert-TextbeeTest ($binding.max_get_requests -eq 1 -and $binding.max_sms_messages -eq 0 -and -not $binding.automatic_retry)
$device=[pscustomobject]@{data=[pscustomobject]@{_id='6a9f8aa5ccb6c727097b1473';model='RMX3771';enabled=$true;privateProperty='FICTIONAL-NOT-TO-BE-PRINTED'}}
$safe=ConvertTo-OroTextbeeDeviceResult 200 $device
Assert-TextbeeTest ($safe.api_authentication -eq 'VERIFIED' -and $safe.device_id_matches -and $safe.device_enabled)
Assert-TextbeeTest ($safe.sms_delivery -eq 'NOT_TESTED' -and $safe.gateway_radio_readiness -eq 'NOT_TESTED' -and -not (($safe|ConvertTo-Json).Contains('privateProperty')))
foreach($status in @(401,403,404,429,500)){$safe=ConvertTo-OroTextbeeDeviceResult $status $null;Assert-TextbeeTest ($safe.api_authentication -eq 'NOT_CONFIRMED' -and $safe.sms_sent -eq 0)}
foreach($field in @('_id','model','enabled')){
    $v=[pscustomobject]@{data=[pscustomobject]@{_id='6a9f8aa5ccb6c727097b1473';model='RMX3771';enabled=$true}}
    $v.data.$field='incorrect';$refused=$false;try{$ignored=ConvertTo-OroTextbeeDeviceResult 200 $v}catch{$refused=$true};Assert-TextbeeTest $refused
}
$root=Join-Path 'C:\xampp\htdocs\oroconnect\.codex-tmp' ('textbee-private-test-'+[guid]::NewGuid().ToString('N'))
$dir=$null;$file=Join-Path $root 'fictional-key.txt'
try{
    $dir=New-Item -ItemType Directory -Path $root;$sid=[Security.Principal.WindowsIdentity]::GetCurrent().User
    Set-OroSmtpPrivateAcl $dir $sid;Assert-OroSmtpPrivateAcl $dir $sid;Assert-TextbeeTest $true
    $fake=[Text.Encoding]::ASCII.GetBytes('FICTIONAL-KEY-NOT-REAL-1234')
    Write-OroTextbeeNew $file $fake $sid;Assert-OroSmtpPrivateAcl ([IO.FileInfo]::new($file)) $sid;Assert-TextbeeTest $true
    $refused=$false;try{Write-OroTextbeeNew $file ([byte[]](9,9,9)) $sid}catch{$refused=$true};Assert-TextbeeTest $refused
    Assert-TextbeeTest ([IO.File]::ReadAllText($file) -ceq 'FICTIONAL-KEY-NOT-REAL-1234')
}finally{
    $resolved=[IO.Path]::GetFullPath($root)
    if(-not $resolved.StartsWith('C:\xampp\htdocs\oroconnect\.codex-tmp\textbee-private-test-',[StringComparison]::OrdinalIgnoreCase)){throw 'OFFLINE_CLEANUP_SCOPE_REFUSED'}
    if(Test-Path -LiteralPath $file){Remove-Item -LiteralPath $file}
    if(Test-Path -LiteralPath $root){Remove-Item -LiteralPath $root} # Nonrecursive: unexpected files stop cleanup.
}
$source=[IO.File]::ReadAllText($sourcePath)
Assert-TextbeeTest ($source.Contains('[Net.Http.HttpMethod]::Get') -and -not $source.Contains('[Net.Http.HttpMethod]::Post'))
Assert-TextbeeTest ($source.Contains('$handler.AllowAutoRedirect=$false') -and $source.Contains('$handler.UseProxy=$false'))
Assert-TextbeeTest ($source.Contains('$cancel.CancelAfter(15000)') -and $source.Contains('32768'))
[ordered]@{status='PASS';checks=$script:checks;actual_keys_read=$false;actual_private_destination_written=$false;network_requests=0;sms_sent=0;device_changes=0}|ConvertTo-Json -Compress
