param([Parameter(Mandatory=$true)][string]$SourceRoot)
$ErrorActionPreference='Stop';Set-StrictMode -Version Latest
$oroTokens=$null;$oroErrors=$null;$oroAst=[Management.Automation.Language.Parser]::ParseFile((Join-Path $SourceRoot 'tools/textbee-current-private.ps1'),[ref]$oroTokens,[ref]$oroErrors)
if($oroErrors.Count){throw 'HELPER_PARSE_FAILED'}
$oroFunction=@($oroAst.FindAll({param($n)$n -is [Management.Automation.Language.FunctionDefinitionAst] -and $n.Name -eq 'Get-TextBeeGatewayHealth'},$false))
if($oroFunction.Count -ne 1){throw 'EXACT_HEALTH_FUNCTION_REQUIRED'};. ([ScriptBlock]::Create($oroFunction[0].Extent.Text))
$oroNow=[DateTimeOffset]::Parse('2026-12-11T04:00:00Z');$oroChecks=[Collections.Generic.List[bool]]::new()
function CheckHealth([bool]$Value){if(-not $Value){throw 'HEALTH_OFFLINE_CHECK_FAILED'};$oroChecks.Add($true)}
function FixtureHealth([hashtable]$Change=@{}){$d=@{enabled=$true;heartbeatEnabled=$true;heartbeatIntervalMinutes=30;lastHeartbeat='2026-12-11T03:40:00Z'};foreach($k in $Change.Keys){$d[$k]=$Change[$k]};Get-TextBeeGatewayHealth ([pscustomobject]$d) $oroNow}
$h=FixtureHealth;CheckHealth ($h.heartbeat_state -eq 'WITHIN_REPORTING_WINDOW');CheckHealth ($h.heartbeat_age_minutes -eq 20);CheckHealth (-not $h.fresh_for_controlled_test)
$h=FixtureHealth @{lastHeartbeat='2026-12-11T03:58:00Z'};CheckHealth $h.fresh_for_controlled_test
CheckHealth ((FixtureHealth @{lastHeartbeat='2026-12-11T03:00:00Z'}).heartbeat_state -eq 'STALE_REQUIRES_PHONE_CHECK')
CheckHealth ((FixtureHealth @{lastHeartbeat='2026-12-11T04:01:00Z'}).heartbeat_state -eq 'FUTURE_CLOCK_REQUIRES_CHECK')
CheckHealth ((FixtureHealth @{lastHeartbeat=$null}).heartbeat_state -eq 'NOT_REPORTED')
CheckHealth ((FixtureHealth @{heartbeatEnabled=$false}).heartbeat_state -eq 'REPORTING_DISABLED_CONNECTIVITY_UNCONFIRMED')
CheckHealth ((FixtureHealth @{heartbeatIntervalMinutes=120;lastHeartbeat='2026-12-11T02:00:00Z'}).heartbeat_state -eq 'WITHIN_REPORTING_WINDOW')
$h=FixtureHealth @{networkInfo=[pscustomobject]@{networkType='wifi';private_sim='NOT_FOR_OUTPUT'};powerInfo=[pscustomobject]@{isIgnoringBatteryOptimizations=$true;isDeviceIdleMode=$false;isPowerSaveMode=$false};simInfo=[pscustomobject]@{phone='NOT_FOR_OUTPUT'}}
CheckHealth ($h.last_reported_network -eq 'wifi');CheckHealth $h.last_reported_power.battery_exemption_reported
CheckHealth (($h|ConvertTo-Json -Depth 6 -Compress) -notmatch 'NOT_FOR_OUTPUT')
CheckHealth ((FixtureHealth @{networkInfo=[pscustomobject]@{networkType='private arbitrary provider text'}}).last_reported_network -eq 'NOT_REPORTED')
CheckHealth ($h.sms_sent -eq 0 -and $h.get_requests -eq 1 -and -not $h.production_changed)
[ordered]@{status='PASS';checks=$oroChecks.Count;network_requests=0;real_credentials_read=$false;sms_sent=0;scope='INERT_INTERVAL_AWARE_HEALTH_SANITIZATION'}|ConvertTo-Json -Compress
