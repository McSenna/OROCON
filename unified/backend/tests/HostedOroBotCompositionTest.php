<?php
declare(strict_types=1);
require_once __DIR__.'/../services/local/HostedOroBotComposition.php';
$checks=0;
$check=static function(bool $ok)use(&$checks):void{++$checks;if(!$ok)throw new RuntimeException('HOSTED_COMPOSITION_TEST_FAILED');};
$pin=str_repeat('a',64); // Fictional private binding only; no release artifact or environment is enabled.
$v=['schema'=>'oroconnect.hosted-orobot-factory.v1','release_approval_sha256'=>$pin,'guard_sha256'=>str_repeat('b',64),
    'installed_manifest_sha256'=>HostedOroBotComposition::INSTALLATION,'server_sha256'=>HostedOroBotComposition::SERVER,'lock_directory'=>HostedOroBotComposition::LOCK];
$render=static fn(array $x):string=>json_encode($x,JSON_THROW_ON_ERROR);
$factory=HostedOroBotComposition::factory($render($v),$pin);$ports=$factory(1);
$check(array_keys($ports)===['guard','admission']&&$ports['guard']instanceof LocalAiJobGuard&&$ports['admission']instanceof Closure);
$reject=static function(Closure $work)use($check):void{try{$work();}catch(Throwable){$check(true);return;}$check(false);};
foreach(array_keys($v)as $key){$bad=$v;unset($bad[$key]);$reject(fn()=>HostedOroBotComposition::factory($render($bad),$pin));}
foreach(['schema'=>'other','release_approval_sha256'=>str_repeat('c',64),'guard_sha256'=>'bad','installed_manifest_sha256'=>str_repeat('d',64),
    'server_sha256'=>str_repeat('e',64),'lock_directory'=>'/tmp/public']as $key=>$value){$bad=$v;$bad[$key]=$value;$reject(fn()=>HostedOroBotComposition::factory($render($bad),$pin));}
$bad=$v;$bad['transport']='fake-provider';$reject(fn()=>HostedOroBotComposition::factory($render($bad),$pin));
$reject(fn()=>HostedOroBotComposition::factory('<?php return [];',$pin));
$reject(fn()=>$factory(0));
echo json_encode(['status'=>'PASS','checks'=>$checks,'model_calls'=>0,'network_requests'=>0,'real_release_approvals'=>0]),PHP_EOL;
