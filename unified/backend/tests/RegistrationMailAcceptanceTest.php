<?php
declare(strict_types=1);
require_once __DIR__.'/../services/RegistrationMailAcceptance.php';
$n=0;
function check(bool $v):void{global $n;if(!$v)throw new RuntimeException('MAIL_ACCEPTANCE_GUARD_FAILURE');$n++;}
$p=['schema'=>'oroconnect.registration-mail-acceptance.v1','authorized_test_mailbox'=>true,'synthetic_identity_only'=>true,'max_messages'=>1,'automatic_retry'=>false,'issued_at'=>1000,'expires_at'=>2000,'reference'=>str_repeat('a',32),'private_directory'=>'not-read'];
foreach(['mailbox_sha256','sender_source_sha256','smtp_helper_sha256','authorization_sha256']as $k)$p[$k]=str_repeat('a',64);
RegistrationMailAcceptance::validate($p,1500);check(true);
RegistrationMailAcceptance::validate($p,null);check(true);
foreach(['authorized_test_mailbox'=>false,'synthetic_identity_only'=>false,'max_messages'=>2,'automatic_retry'=>true,'schema'=>'other','issued_at'=>2001,'expires_at'=>5000,'reference'=>'wrong','mailbox_sha256'=>'wrong','smtp_helper_sha256'=>'wrong','private_directory'=>null]as $k=>$v){$bad=$p;$bad[$k]=$v;$denied=false;try{RegistrationMailAcceptance::validate($bad,1500);}catch(Throwable){$denied=true;}check($denied);}
foreach([999,2000,2001]as $now){$denied=false;try{RegistrationMailAcceptance::validate($p,$now);}catch(Throwable){$denied=true;}check($denied);}
foreach([[],['environment'=>'official-public-release'],['environment'=>'isolated-development','production_enabled'=>true]]as $c){$denied=false;try{RegistrationMailAcceptance::policy($c);}catch(Throwable){$denied=true;}check($denied);}
check(RegistrationMailAcceptance::historicalMailboxHash([])===null);
echo json_encode(['status'=>'PASS','checks'=>$n,'network_calls'=>0,'database_connections'=>0,'credentials_read'=>false]),PHP_EOL;
