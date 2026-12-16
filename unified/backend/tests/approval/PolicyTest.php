<?php
declare(strict_types=1);
require_once __DIR__.'/PolicyFixture.php';
$checks=0;$fail=[];
$check=function(bool $ok,string $name)use(&$checks,&$fail){$checks++;if(!$ok)$fail[]=$name;};
$c=ApprovalPolicyFixture::configuration();$a=ApprovalPolicyFixture::attempt();$f=ApprovalPolicyFixture::facts();
$eval=fn($cfg,$facts,$attempt,$now=1002)=>(new IntakeAutomaticApprovalPolicy($cfg))->evaluate($facts,$attempt,$now);
$check($eval($c,$f,$a)['eligible'],'explicit fictional fixture admitted');
$check(!$eval([],$f,$a)['eligible'],'default disabled');
foreach(IntakeAutomaticApprovalPolicy::REQUIREMENTS as $key)foreach([false,null,1,'true'] as $bad){$x=$f;$x[$key]=$bad;$check(!$eval($c,$x,$a)['eligible'],'mandatory '.$key.' strict '.get_debug_type($bad));}
foreach(['fixture_authorized','fictional_account'] as $key){$x=$f;$x[$key]=false;$check(!$eval($c,$x,$a)['eligible'],'synthetic '.$key);}
foreach(['policy_version','eligibility_version','calibration_sha256','eligibility_sha256'] as $key){$x=$f;$x[$key]='wrong';$check(!$eval($c,$x,$a)['eligible'],'policy binding '.$key);}
foreach(['liveness_threshold','face_threshold'] as $key)foreach([0,-1,101,NAN,INF,'95',true,null] as $bad){$x=$c;$x[$key]=$bad;$check(!$eval($x,$f,$a)['eligible'],'threshold '.$key.' '.get_debug_type($bad));}
foreach(['liveness_confidence','face_similarity'] as $key)foreach([0,-1,101,NAN,INF,'99',true,null] as $bad){$x=$a;$x['assessment'][$key]=$bad;$check(!$eval($c,$f,$x)['eligible'],'score '.$key.' '.get_debug_type($bad));}
foreach([0,999,1180,1181] as $now)$check(!$eval($c,$f,$a,$now)['eligible'],'time bound '.$now);
foreach(['state'=>'cancelled','provider_session_id'=>'different','expires_at'=>1179] as $key=>$bad){$x=$a;$x[$key]=$bad;$check(!$eval($c,$f,$x)['eligible'],'attempt '.$key);}
foreach(['source'=>'aws_server_api','synthetic_only'=>false,'biometric_verified'=>true,'session_sha256'=>str_repeat('0',64),'verified_at'=>999] as $key=>$bad){$x=$a;$x['assessment'][$key]=$bad;$check(!$eval($c,$f,$x)['eligible'],'assessment '.$key);}
$x=$a;$x['context']['synthetic_only']=false;$check(!$eval($c,$f,$x)['eligible'],'genuine account rejects mock');
foreach(['environment'=>'production','genuine_approval_enabled'=>true,'production_activation_enabled'=>true] as $key=>$bad){$x=$c;$x[$key]=$bad;$check(!$eval($x,$f,$a)['eligible'],'synthetic switch conflict '.$key);}
$g=$c+['provider_processing_approved'=>true,'privacy_policy_approved'=>true,'retention_policy_approved'=>true,'calibration_approved'=>true,
    'privacy_version'=>'test-privacy','retention_version'=>'test-retention','provider_region'=>'ap-southeast-1'];
$g['environment']='genuine-development';$g['synthetic_approval_enabled']=false;$g['genuine_approval_enabled']=true;
$check(!$eval($g,$f,$a)['eligible'],'genuine mode rejects mocked assessment');
// Policy-only branch exercise: constructed metadata is NOT genuine provider evidence
// and never reaches a database or activates any account.
$ga=$a;$ga['context']=['intake_id'=>str_repeat('b',32),'revision'=>1,'synthetic_only'=>false];
$ga['state']='assessment_complete';$ga['assessment']=array_merge($a['assessment'],['source'=>'aws_server_api','synthetic_only'=>false,
    'biometric_verified'=>true,'thresholds_validated'=>true,'policy_version'=>$g['policy_version']]);
$gf=ApprovalPolicyFixture::facts($ga);
$gf+=['authority_verified_at'=>1001,'authority_expires_at'=>1180,'authority_receipt_sha256'=>hash('sha256','FICTIONAL AUTHORITY RECEIPT'),
    'request_sha256'=>hash('sha256','FICTIONAL REQUEST'),'request_nonce'=>str_repeat('a',32)];
$check($eval($g,$gf,$ga)['eligible'],'genuine policy branch unit test only');
foreach(['authority_verified_at'=>1003,'authority_expires_at'=>1002,'authority_receipt_sha256'=>'bad','request_sha256'=>'bad','request_nonce'=>'bad']as $k=>$bad){
    $x=$gf;$x[$k]=$bad;$check(!$eval($g,$x,$ga)['eligible'],'authority freshness/binding '.$k);
}
$check(!$eval($g,$gf,$ga,1180)['eligible'],'final commit policy recheck rejects authority expiry too');
$x=$gf;$x['authority_verified_at']=0;$check(!$eval($g,$x,$ga)['eligible'],'authority timestamp must be positive');
$missingDuplicate=$gf;unset($missingDuplicate['duplicate_account_clear']);$check(!$eval($g,$missingDuplicate,$ga)['eligible'],'missing trusted duplicate-account result never approves');
foreach(['provider_processing_approved','privacy_policy_approved','retention_policy_approved','calibration_approved'] as $key){$x=$g;$x[$key]=false;$check(!$eval($x,$gf,$ga)['eligible'],'genuine configuration gate '.$key);}
$prod=$g;$prod['environment']='production';$check(!$eval($prod,$gf,$ga)['eligible'],'production requires separate switch');
$prod['production_activation_enabled']=true;$check(!$eval($prod,$gf,$ga)['eligible'],'production requires acceptance binding');
$prod['deployment_acceptance_sha256']=hash('sha256','UNIT TEST NOT DEPLOYMENT APPROVAL');$gf['deployment_acceptance_sha256']=$prod['deployment_acceptance_sha256'];
$check($eval($prod,$gf,$ga)['eligible'],'production policy branch only no adapter no DB');
$check($eval($c,$f,$a)===$eval($c,$f,$a),'deterministic decision');
$dir=__DIR__.'/configuration-fixtures-'.bin2hex(random_bytes(6));mkdir($dir,0700);mkdir($dir.'/public',0700);
$path=$dir.'/policy.json';$body=json_encode($c,JSON_THROW_ON_ERROR);file_put_contents($path,$body);$path=realpath($path);
$check(IntakeAutomaticApprovalPolicy::fromReviewedFile($path,hash('sha256',$body),$dir.'/public')->mode()==='synthetic','reviewed private configuration loads');
foreach([[$path,str_repeat('0',64),$dir.'/public'],[$path,hash('sha256',$body),$dir],[$path,hash('sha256',$body),$dir.'/missing']] as $args){
    try{IntakeAutomaticApprovalPolicy::fromReviewedFile(...$args);$check(false,'config boundary rejects');}catch(RegistrationKycException $e){$check($e->reason==='APPROVAL_CONFIGURATION_REFUSED','config boundary rejects');}
}
foreach(['[]','{bad',str_repeat(' ',16385)] as $invalid){file_put_contents($path,$invalid);
    try{IntakeAutomaticApprovalPolicy::fromReviewedFile($path,hash('sha256',$invalid),$dir.'/public');$check(false,'config shape rejects');}catch(RegistrationKycException){$check(true,'config shape rejects');}
}
file_put_contents($path,$body); // Nonsecret, explicitly synthetic config fixture retained.
echo json_encode(['suite'=>'approval policy database-free','checks'=>$checks,'failures'=>$fail,'genuine_provider_execution'=>false,'production_operations'=>false],JSON_THROW_ON_ERROR).PHP_EOL;exit($fail?1:0);
