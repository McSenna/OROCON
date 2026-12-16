<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==[]) exit(2);
require_once __DIR__.'/../services/SusRegistrationPolicy.php';
$checks=0;
$check=static function(bool $ok,string $label) use(&$checks): void { if (!$ok) throw new RuntimeException('FAIL: '.$label);$checks++; };
$now=1794960000;
$config=['enabled'=>true,'window_id'=>str_repeat('a',32),'starts_at'=>gmdate('Y-m-d\TH:i:s\Z',$now-10),'ends_at'=>gmdate('Y-m-d\TH:i:s\Z',$now+60)];
$check(SusRegistrationPolicy::evaluate($config,$now)['ip_limit']===120,'valid server window has fixed bounded limit');
foreach ([null,[],false,'true'] as $value) $check(!SusRegistrationPolicy::evaluate($value,$now)['active'],'absent or incorrect configuration denied');
foreach (array_keys($config) as $field) { $bad=$config;unset($bad[$field]);$check(!SusRegistrationPolicy::evaluate($bad,$now)['active'],'missing field '.$field); }
foreach (['true',1,false,null] as $value) { $bad=$config;$bad['enabled']=$value;$check(!SusRegistrationPolicy::evaluate($bad,$now)['active'],'strict enabled boolean and manual OFF'); }
foreach (['2026-02-30T00:00:00Z','2026-11-18','2099-01-01T00:00:00+00:00',123,''] as $value) { $bad=$config;$bad['ends_at']=$value;$check(!SusRegistrationPolicy::evaluate($bad,$now)['active'],'malformed or normalized dates denied'); }
$check(!SusRegistrationPolicy::evaluate($config,$now+60)['active'],'exact deadline immediately restores normal');
$check(!SusRegistrationPolicy::evaluate($config,$now-11)['active'],'future start does not enable');
$bad=$config;$bad['ends_at']=gmdate('Y-m-d\TH:i:s\Z',$now+7200);
$check(!SusRegistrationPolicy::evaluate($bad,$now)['active'],'window beyond two hours refused');
$check(!SusRegistrationPolicy::evaluate($config+['ip_limit'=>PHP_INT_MAX],$now)['active'],'operator cannot configure unlimited quota');
$check(!SusRegistrationPolicy::evaluate(array_replace($config,['window_id'=>'client']),$now)['active'],'invalid run identifier denied');
$_SERVER['HTTP_OROCONNECT_SUS_REGISTRATION_ENABLED']='true';$_POST=$config;putenv('OROCONNECT_SUS_REGISTRATION_ENABLED=true');
$check(SusRegistrationPolicy::status()['active']===false,'request and environment flags cannot enable protected policy');
$check(SusRegistrationPolicy::status()['ip_limit']===10,'normal fixed IP quota restored');
echo "$checks SUS policy checks passed; no database drivers or authorization material.\n";
