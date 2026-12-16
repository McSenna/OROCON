<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeDFixture.php';
require_once __DIR__.'/../services/RegistrationIntakeReviewService.php';
$checks=0;$failures=[];
function check(bool $ok,string $name):void{global $checks,$failures;$checks++;if(!$ok)$failures[]=$name;}
$fields=RegistrationIntakeDFixture::data()['autofill']['observations'];
$details=(object)['first_name'=>'ANA','last_name'=>'SAMPLE','email'=>'synthetic@fixture.invalid','phone_number'=>'09000000000','birthdate'=>'1990-01-23','address'=>'SYNTHETIC STREET','id_number'=>'1234567890123456'];
$run=fn($d,$c=null)=>RegistrationIntakeReviewPolicy::validate($d,$c??new stdClass(),$fields,'national_id',new DateTimeImmutable('2026-11-29'));
check($run($details)['valid'],'unmodified observed values valid');
foreach(['first_name','last_name','email','phone_number'] as $key){$d=clone $details;unset($d->$key);check(!$run($d)['valid'],'required '.$key);}
foreach(['middle_name','suffix','place_of_birth','gender','house_no','purok'] as $key){$d=clone $details;$d->$key='';check($run($d)['valid'],'optional '.$key);}
foreach(['李','É','𠮷','Ñ'] as $name){$d=clone $details;$d->first_name=$name;$r=$run($d,(object)['first_name'=>(object)['reason'=>'ocr_reading_error']]);check($r['valid'] && $r['details']['first_name']===$name,'Unicode '.$name);}
foreach(['first_name','last_name','birthdate','address','id_number'] as $key){$d=clone $details;$d->$key=['first_name'=>'ANNA','last_name'=>'EXAMPLE','birthdate'=>'1991-01-23','address'=>'NEW SYNTHETIC STREET','id_number'=>'1234567890123457'][$key];
 check(isset($run($d)['errors']['corrections.'.$key]),'changed reason required '.$key);
 foreach(RegistrationIntakeReviewPolicy::REASONS as $reason)check($run($d,(object)[$key=>(object)['reason'=>$reason]])['valid'],'coded reason '.$key.' '.$reason);
}
$d=clone $details;$d->first_name=' ana ';check($run($d)['valid'],'formatting not semantic mismatch');
foreach([null,[],42,true,'SECRET'] as $bad){check(!$run($bad)['valid'],'details incorrect type '.get_debug_type($bad));}
foreach(['approved','verified','confidence','password','otp'] as $key){$d=clone $details;$d->$key='SENSITIVE_TEST_SENTINEL';$r=$run($d);check(!$r['valid'],'reject privileged '.$key);check(!str_contains(json_encode($r),'SENSITIVE_TEST_SENTINEL'),'safe errors '.$key);}
$d=clone $details;$d->first_name='ANNA';
foreach(['approved','',null,4] as $reason)check(!$run($d,(object)['first_name'=>(object)['reason'=>$reason]])['valid'],'bad reason '.get_debug_type($reason));
foreach([str_repeat('x',301),"bad\0note",''] as $note)check(!$run($d,(object)['first_name'=>(object)['reason'=>'other','note'=>$note]])['valid'],'bad note');
check($run($d,(object)['first_name'=>(object)['reason'=>'other','note'=>str_repeat('李',300)]])['valid'],'300 Unicode note boundary');
$d=clone $details;$d->birthdate='2026-02-30';check(!$run($d)['valid'],'invalid calendar date');
$d=clone $details;$d->birthdate='2026-11-30';check(!$run($d)['valid'],'future date');
$missing=$fields;$missing['first_name']['quality']='missing';$missing['first_name']['value']=null;
$r=RegistrationIntakeReviewPolicy::validate($details,(object)['first_name'=>(object)['reason'=>'not_on_id']],$missing,'national_id');
check($r['valid'] && in_array('manual_identity_entry',$r['review_reason_codes'],true) && in_array('unreadable_id',$r['review_reason_codes'],true),'manual completion retains uncertainty');
$changes=RegistrationIntakeReviewPolicy::changes(['first_name'=>'ANA'],['first_name'=>'ANNA'],$fields);
check($changes===[['field'=>'first_name','previous'=>'ANA','value'=>'ANNA','source_quality'=>'observed']],'correction diff original and new');
check(json_encode($run($details))===json_encode($run($details)),'deterministic validation');
final class DNoSqlPDO extends PDO{public function __construct(){} public function getAttribute(int $a):mixed{return [PDO::ATTR_DRIVER_NAME=>'mysql',PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false][$a];}}
$service=new RegistrationIntakeReviewService(new DNoSqlPDO(),RegistrationIntakeDFixture::codec());
foreach(['view','save'] as $op){try{$op==='view'?$service->view([],str_repeat('a',32),1):$service->save([],new stdClass());check(false,'default deny '.$op);}catch(RegistrationIntakePersistenceException $e){check($e->reason==='INTAKE_REVIEW_DISABLED','default deny before SQL '.$op);}}
echo json_encode(['suite'=>'D pure policy','checks'=>$checks,'failures'=>$failures],JSON_THROW_ON_ERROR).PHP_EOL;exit($failures?1:0);
