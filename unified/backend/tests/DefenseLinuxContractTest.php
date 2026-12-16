<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(2);
$package=__DIR__.'/../../release-candidates/defense-staging-v3-20261120';
require_once $package.'/backend/staging/OcrStagingRuntime.php';
require_once $package.'/backend/staging/OcrStagingCapture.php';
$fixtures=json_decode(file_get_contents($package.'/fixtures.json'),true,32,JSON_THROW_ON_ERROR);
$checks=0;function expectLinuxDefense(bool $ok):void{global $checks;if(!$ok)throw new RuntimeException('Linux contract assertion failed');$checks++;}
$value=['run_id'=>str_repeat('a',32),'created_at'=>1000,'expires_at'=>2000,'manifest_sha256'=>str_repeat('b',64),'recipients'=>$fixtures['recipients']];
expectLinuxDefense(count($value['recipients'])===361);
expectLinuxDefense(OcrStagingRuntime::validate($value,1500)===$value);
foreach($value['recipients'] as $email)expectLinuxDefense(OcrStagingCapture::allowed($value,'email',$email,1500));
foreach([['recipients'=>['admin@synthetic.invalid']],['expires_at'=>1500],['run_id'=>'flag-only'],['manifest_sha256'=>'bad'],['created_at'=>1501],['extra'=>true]] as $change){$refused=false;try{OcrStagingRuntime::validate(array_replace($value,$change),1500);}catch(Throwable){$refused=true;}expectLinuxDefense($refused);}
expectLinuxDefense(!OcrStagingCapture::allowed($value,'email','person@gmail.com',1500));
expectLinuxDefense(!OcrStagingCapture::allowed($value,'email','newresident@defense.invalid',2000));
$ledger='';for($n=0;$n<=2048;$n++)$ledger.=json_encode(['run_id'=>$value['run_id'],'count'=>$n])."\n";
expectLinuxDefense(OcrStagingCapture::ledgerCount($ledger,$value['run_id'])===2048);
foreach([$ledger.json_encode(['run_id'=>$value['run_id'],'count'=>2049])."\n",rtrim($ledger),json_encode(['run_id'=>str_repeat('c',32),'count'=>0])."\n"] as $bad){$refused=false;try{OcrStagingCapture::ledgerCount($bad,$value['run_id']);}catch(Throwable){$refused=true;}expectLinuxDefense($refused);}
foreach([['db'=>'oro_live_v2','port'=>33317,'datadir'=>'/var/lib/mysql/','account'=>'oro_staging_app@127.0.0.1'],['db'=>'oro_staging','port'=>3306,'datadir'=>'/var/lib/mysql/','account'=>'oro_staging_app@127.0.0.1']] as $row){$refused=false;try{OcrStagingRuntime::assertDatabase($row,[]);}catch(Throwable){$refused=true;}expectLinuxDefense($refused);}
$row=['db'=>'oro_staging','port'=>33317,'datadir'=>'/var/lib/mysql/','account'=>'oro_staging_app@127.0.0.1'];
OcrStagingRuntime::assertDatabase($row,['GRANT USAGE ON *.* TO account','GRANT SELECT, INSERT, UPDATE, DELETE ON `oro_staging`.* TO account']);expectLinuxDefense(true);
$refused=false;try{OcrStagingRuntime::config();}catch(Throwable){$refused=true;}expectLinuxDefense($refused);
echo "$checks pure Linux package contracts passed; no runtime config, credentials, PDO connection or delivery activated.\n";
