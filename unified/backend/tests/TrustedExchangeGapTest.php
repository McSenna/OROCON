<?php
declare(strict_types=1);
require __DIR__.'/DocumentEligibilityCompletionTest.php';
require_once __DIR__.'/../services/DocumentEligibilityInbox.php';
$start=$checks;$root=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oroconnect-exchange-fictional-'.bin2hex(random_bytes(8));mkdir($root,0700);
$key=random_bytes(32);$keyFile=$root.DIRECTORY_SEPARATOR.'synthetic.key';file_put_contents($keyFile,$key);chmod($keyFile,0600);
$p=['contract'=>'document-eligibility-inbox.v1','approved'=>true,'synthetic_only'=>true,'issuer'=>'fictional-source',
    'approval_reference'=>'FICTIONAL-NOT-INSTITUTIONAL-APPROVAL','approval_sha256'=>hash('sha256','FICTIONAL'),
    'expires_at'=>time()+600,'request_ttl_seconds'=>120,'directory'=>$root,'key_file'=>$keyFile];
try{
    check(DocumentEligibilityInbox::fromConfiguration(['environment'=>'isolated-development'])===null,'source absence default deny');
    $inbox=DocumentEligibilityInbox::fromConfiguration(['environment'=>'isolated-development','document_eligibility'=>$p]);
    foreach([['approved'=>false],['synthetic_only'=>false],['expires_at'=>0],['request_ttl_seconds'=>0],['directory'=>__DIR__]]as $change)
        rejects(fn()=>new DocumentEligibilityInbox(array_replace($p,$change),true),'invalid institutional adapter policy');
    request($db,$s,105,$type);$db->beginTransaction();$newCompliance->bindCreatedRequest(105,$newPolicy->sha256);$db->commit();
    $newCompliance->recordRequester(1,105,array_replace($newInput,['operation_id'=>'inbox-check-fictional-001']));
    $svc=new DocumentEligibilityService($db,$newCompliance,$authority,$inbox);$op='inbox-eval-fictional-001';
    rejects(fn()=>$svc->evaluate(1,105,$op),'no source result stays pending',409);
    check($db->query('SELECT status FROM document_requests WHERE id=105')->fetchColumn()==='pending','request dispatch alone never approves');
    check((int)$db->query('SELECT COUNT(*) FROM document_eligibility_decisions WHERE request_id=105')->fetchColumn()===0,'missing result does not fabricate a decision');
    $requests=glob($root.DIRECTORY_SEPARATOR.'*.request.json');check(count($requests)===1,'one operation one exclusive nonce request');
    $requestBytes=file_get_contents($requests[0]);$rq=TrustedFactEnvelope::object($requestBytes);$bound=$rq['context'];
    rejects(fn()=>$svc->evaluate(1,105,$op),'pending observation preserves request nonce',409);
    check(file_get_contents($requests[0])===$requestBytes,'same bound operation preserves immutable dispatch');
    $payload=['contract'=>'document-eligibility-result.v1','issuer'=>$p['issuer'],'approval_sha256'=>$p['approval_sha256'],
        'synthetic_only'=>true,'request_sha256'=>$rq['request_sha256'],'nonce'=>$rq['nonce'],'context'=>$bound,'outcome'=>'eligible',
        'reason_code'=>'fictional_eligible','source_evidence_sha256'=>hash('sha256','FICTIONAL SOURCE RECORD'),
        'issued_at'=>time(),'expires_at'=>$rq['expires_at']];
    $resultPath=$root.DIRECTORY_SEPARATOR.$rq['request_sha256'].'.result.json';
    $write=function(array $v)use($resultPath,$key){$body=TrustedFactEnvelope::json($v);file_put_contents($resultPath,TrustedFactEnvelope::json(['payload'=>$body,'hmac_sha256'=>hash_hmac('sha256',$body,$key)]));chmod($resultPath,0600);};
    foreach(['nonce'=>str_repeat('0',32),'issuer'=>'another','approval_sha256'=>str_repeat('0',64),'synthetic_only'=>false,
        'request_sha256'=>str_repeat('0',64),'expires_at'=>time()-1,'outcome'=>'approved','source_evidence_sha256'=>'bad']as $k=>$bad){
        $write(array_replace($payload,[$k=>$bad]));rejects(fn()=>$inbox->evaluate($bound),'signed yet invalid binding '.$k,503);
    }
    $wrong=$bound;$wrong['request_id']=106;$write(array_replace($payload,['context'=>$wrong]));rejects(fn()=>$inbox->evaluate($bound),'cross-request source fact',503);
    $write($payload);$raw=file_get_contents($resultPath);file_put_contents($resultPath,str_replace('eligible','ineligible',$raw));rejects(fn()=>$inbox->evaluate($bound),'tampered HMAC',503);
    file_put_contents($resultPath,'{"payload":"one","payload":"two","hmac_sha256":"bad"}');rejects(fn()=>$inbox->evaluate($bound),'duplicate JSON keys',503);
    $write($payload);$v=$svc->evaluate(1,105,$op);
    check($v['automatically_approved']&&$db->query('SELECT status FROM document_requests WHERE id=105')->fetchColumn()==='approved','actual composed adapter commits one synthetic eligible document');
    check($svc->evaluate(1,105,$op)['replayed'],'successful operation idempotence');
    check(count(glob($root.DIRECTORY_SEPARATOR.'*.request.json'))===1,'accepted replay does not dispatch again');
    check((int)$db->query('SELECT COUNT(*) FROM document_eligibility_decisions WHERE request_id=105')->fetchColumn()===1,'one immutable signed decision audit');
    $record=$db->query('SELECT source_evidence_sha256 FROM document_eligibility_decisions WHERE request_id=105')->fetchColumn();
    check($record===hash('sha256',file_get_contents($resultPath)),'retained decision binds entire signed fact');
    $input=RegistrationIntakeJson::decode('{"request_id":105,"operation_id":"inbox-eval-fictional-001","eligible":true}','document_eligibility','application/json');
    check(!$input['valid'],'client cannot supply eligibility truth');
}finally{foreach(glob($root.DIRECTORY_SEPARATOR.'*')as $f)unlink($f);rmdir($root);}
echo json_encode(['status'=>'PASS','additional_checks'=>$checks-$start,'total_checks'=>$checks,'database'=>'in-memory fictional SQLite','institutional_producer'=>'NOT CONFIGURED','services_started'=>0]),PHP_EOL;
