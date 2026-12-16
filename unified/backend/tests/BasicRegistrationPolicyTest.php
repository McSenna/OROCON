<?php
declare(strict_types=1);
require_once __DIR__.'/../services/BasicRegistrationManualReview.php';
require_once __DIR__.'/../services/RegistrationIntakeJson.php';
if(PHP_SAPI!=='cli')exit(2);
$checks=0;
function expectBasic(bool $pass):void{global $checks;if(!$pass)throw new RuntimeException('BASIC_POLICY_TEST_FAILED');$checks++;}
function denyBasic(callable $work):void{try{$work();}catch(Throwable){expectBasic(true);return;}expectBasic(false);}
$p=['schema'=>'oroconnect.basic-registration.v1','mode'=>'ocr-assisted-manual','synthetic_only'=>true,'approved'=>true,'expires_at'=>time()+3600,'version'=>'FICTIONAL-BASIC-v1','approval_reference'=>'FICTIONAL-TEST-NOT-INSTITUTIONAL','approval_sha256'=>hash('sha256','FICTIONAL BASIC'),'reviewer_ids'=>[1],'accepted_id_types'=>['national_id'],'capabilities'=>array_fill_keys(BasicRegistrationCapabilities::KEYS,true)];
$p['capabilities']['enhanced_facial_comparison']=false;$c=new BasicRegistrationCapabilities($p,true);expectBasic($c->enabled('registration')&&!$c->enabled('enhanced_facial_comparison'));
$view=$c->publicView();expectBasic($view['selfie_required']===false&&$view['facial_comparison_required']===false&&$view['automatic_identity_approval']===false&&!isset($view['reviewer_ids']));
$c->assertReviewer(1);expectBasic(true);denyBasic(fn()=>$c->assertReviewer(2));
foreach(['registration','email_otp','masterlist_matching','identity_document_capture','tesseract_ocr','manual_review']as $key){$v=$p;$v['capabilities'][$key]=false;if($key==='registration'){denyBasic(fn()=>(new BasicRegistrationCapabilities($v,true))->assertReviewer(1));}else denyBasic(fn()=>new BasicRegistrationCapabilities($v,true));}
foreach([['expires_at',time()-1],['synthetic_only',false],['mode','automatic'],['approved',false],['reviewer_ids',[]],['reviewer_ids',[1,1]],['accepted_id_types',['passport']]]as [$key,$value]){$v=$p;$v[$key]=$value;denyBasic(fn()=>new BasicRegistrationCapabilities($v,true));}
denyBasic(fn()=>new BasicRegistrationCapabilities($p,false));
$r=['intake_id'=>str_repeat('a',32),'revision'=>1,'request_id'=>str_repeat('b',32),'decision'=>'approve','reason'=>'FICTIONAL reviewer evidence check','resident_id'=>2,'identity_document_reviewed'=>true,'residency_verified'=>true,'masterlist_match_confirmed'=>true];
expectBasic(BasicRegistrationManualReview::validate($r)===$r);
foreach(['identity_document_reviewed','residency_verified','masterlist_match_confirmed']as $key){$v=$r;$v[$key]=false;denyBasic(fn()=>BasicRegistrationManualReview::validate($v));}
foreach([['decision','auto_approve'],['revision','1'],['resident_id','2'],['reason','  '],['request_id','client-authority']]as [$key,$value]){$v=$r;$v[$key]=$value;denyBasic(fn()=>BasicRegistrationManualReview::validate($v));}
denyBasic(fn()=>BasicRegistrationManualReview::validate($r+['biometric_verified'=>true]));
$r['decision']='reject';$r['resident_id']=null;expectBasic(BasicRegistrationManualReview::validate($r)['decision']==='reject');
$json=json_encode($r,JSON_THROW_ON_ERROR);expectBasic(RegistrationIntakeJson::decode($json,'basic_manual_review')['valid']);
expectBasic(!RegistrationIntakeJson::decode(substr($json,0,-1).',"decision":"approve"}','basic_manual_review')['valid']);
echo json_encode(['status'=>'PASS','checks'=>$checks,'database_connections'=>0,'provider_calls'=>0,'approvals_performed'=>0,'production_changed'=>false]),PHP_EOL;
