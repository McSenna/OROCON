<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/support/KycSyntheticFixture.php';
require_once __DIR__.'/../services/local/LocalKycCaptureOperations.php';
require_once __DIR__.'/../services/kyc/RegistrationKycHttp.php';
require_once __DIR__.'/../services/ServiceAssistantRuntime.php';
require_once __DIR__.'/../services/local/LocalApplicationComposition.php';
$checks=0;
function check(bool $v,string $label):void{global $checks;$checks++;if(!$v)throw new RuntimeException('FAIL '.$label);}
function denied(callable $work,string $label):void{try{$work();}catch(Throwable){check(true,$label);return;}throw new RuntimeException('ACCEPTED '.$label);}
function fixture(string $dir):array{
    $b=new KycSyntheticBoundary();$b->time=time();$s=new KycMemoryStore();$service=new RegistrationKycService($b,$s);$consents=[];
    foreach(RegistrationKycService::PURPOSES as $p){$n=$b->notice($p);$consents[$p]=['notice_version'=>$n['version'],'notice_sha256'=>$n['sha256'],'accepted'=>true];}
    $v=$service->begin(4,['intake_id'=>$b->context['intake_id'],'request_id'=>str_repeat('d',32),'consents'=>$consents]);
    $codec=new RegistrationKycEvidenceEnvelope(str_repeat('x',32),'synthetic-key');$memory=(object)['writes'=>0,'jobs'=>0,'envelope'=>null,'binding'=>null,'deny'=>false,'writeFault'=>false];
    $photo='SYNTHETIC NON-IDENTITY IMAGE TEST DOUBLE';
    $guard=new LocalAiJobGuard($dir,fn()=>4096,fn()=>true);
    $assessment=new LocalKycAssessment($b,$s,function($user,$row)use($codec,$memory,$photo):array{
        check($user===4&&$row['capture']['user_id']===4,'owned prepared capture');
        $bytes=$codec->open($memory->envelope,$memory->binding);check($bytes===$photo,'real AES-GCM round trip');
        return ['synthetic_only'=>true,'original_document_sha256'=>$row['context']['id_evidence_sha256'],
            'document_bytes'=>'FICTIONAL ID PLACEHOLDER, NO FACE','selfie_bytes'=>$bytes,'portrait_box'=>[0,0,1,1]];
    },function($job)use($memory):array{
        $memory->jobs++;
        // Explicit synthetic numerical response, NOT genuine model inference.
        return ['schema'=>'oroconnect.local-assessment.v1','job_id'=>$job['job_id'],'context_sha256'=>$job['context_sha256'],
            'document_sha256'=>$job['document_sha256'],'selfie_sha256'=>$job['selfie_sha256'],'engine'=>'opencv-yunet-sface',
            'model_hashes'=>['yunet'=>str_repeat('1',64),'sface'=>str_repeat('2',64)],
            'comparison'=>['metric'=>'cosine_similarity','value'=>0.1,'calibrated'=>false],
            'pad'=>['status'=>'not_performed','reason'=>'validated_pad_model_not_configured'],
            'biometric_verified'=>false,'automatic_activation'=>false,'registration_status'=>'pending','synthetic_only'=>true];
    },$guard);
    $ops=new LocalKycCaptureOperations($service,$assessment,$codec,fn($hash)=>!$memory->deny&&$hash===hash('sha256',$photo),
        function($sealed,$binding,$metadata)use($memory):void{
            $memory->writes++;$memory->envelope=$sealed;$memory->binding=$binding;
            check(!str_contains($sealed,'NON-IDENTITY'),'no plaintext in stored envelope');
            check($metadata['evidence_id']===$binding['evidence_id'],'server evidence id binding');
            if($memory->writeFault)throw new RuntimeException('SYNTHETIC-PRIVATE-WRITE-FAILURE');
        },fn()=>['bytes'=>$photo,'mime'=>'image/jpeg','hash'=>hash('sha256',$photo)]);
    $fields=['attempt_id'=>$v['attempt_id'],'request_id'=>str_repeat('e',32),'challenge_nonce'=>$v['challenge_nonce'],'expected_version'=>'1'];
    $files=['selfie'=>['name'=>'selfie.jpg','type'=>'image/jpeg','error'=>0,'size'=>strlen($photo),'tmp_name'=>'synthetic-test-boundary']];
    return [$b,$s,$service,$ops,$memory,$fields,$files,['CONTENT_LENGTH'=>'2000']];
}
$dir=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oroconnect-local-wiring-'.bin2hex(random_bytes(8));mkdir($dir,0700);
$env=getenv('OROCONNECT_LOCAL_APPLICATION_ENABLED');
try{
    [$b,$s,$service,$ops,$m,$f,$files,$server]=fixture($dir);
    check($ops->session(4,$f['attempt_id'])['capture_mode']==='local_advisory','real local mode advertised');
    $result=$ops->upload(4,$f,$files,$server);
    check($result['registration_status']==='pending'&&$result['automatic_activation']===false&&$result['biometric_verified']===false,'never identity approval');
    check($result['comparison_recorded']===true&&$m->writes===1&&$m->jobs===1,'reserved single upload and processing');
    $row=$s->rows[$f['attempt_id']];check($row['version']===3&&$row['nonce_sha256']===null,'nonce consumed and CAS transitions');
    check($row['capture']['evidence_id']!==str_repeat('c',32),'server-generated id replaces no client evidence id');
    denied(fn()=>$ops->upload(4,$f,$files,$server),'duplicate upload');check($m->writes===1,'replay writes nothing');
    foreach(['owner','nonce','version','status','size','mime','consent']as $bad){
        [$b,$s,$service,$ops,$m,$f,$files,$server]=fixture($dir);$user=4;
        if($bad==='owner')$user=7;
        if($bad==='nonce')$f['challenge_nonce']=str_repeat('0',64);
        if($bad==='version')$f['expected_version']='2';
        if($bad==='status')$f['biometric_verified']=true;
        if($bad==='size')$server['CONTENT_LENGTH']='99999999';
        if($bad==='mime')$files['selfie']['type']='application/php';
        if($bad==='consent')$b->noticeOverrides['facial_capture']=['version'=>'changed','sha256'=>str_repeat('0',64)];
        denied(fn()=>$ops->upload($user,$f,$files,$server),'reject '.$bad);check($m->writes===0&&$m->jobs===0,'no effects '.$bad);
    }
    [$b,$s,$service,$ops,$m,$f,$files,$server]=fixture($dir);$m->deny=true;
    denied(fn()=>$ops->upload(4,$f,$files,$server),'real or unknown image not on fixture manifest');check($m->writes===0,'content admission before storage');
    [$b,$s,$service,$ops,$m,$f,$files,$server]=fixture($dir);$m->writeFault=true;
    $r=$ops->upload(4,$f,$files,$server);check($r['state']==='manual_review_required'&&!$r['comparison_recorded']&&$m->jobs===0,'uncertain storage fail closed');
    check(!str_contains(json_encode($r),'PRIVATE'),'safe failure response');
    denied(fn()=>$ops->upload(4,$f,$files,$server),'uncertain write never replayed');
    [$b,$s,$service,$ops,$m,$f,$files,$server]=fixture($dir);$r=$ops->cancel(4,$f['attempt_id']);
    check($r['state']==='cancelled'&&$r['registration_status']==='pending','local cancellation');
    denied(fn()=>$ops->session(4,$f['attempt_id']),'cancelled attempt not resumable');
    // Actual authenticated dispatcher/principal + credential version on memory DB.
    [$b,$s,$service,$ops,$m,$f,$files,$server]=fixture($dir);
    $db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $db->sqliteCreateFunction('DATABASE',fn()=>'synthetic-memory');
    $db->exec("ATTACH DATABASE ':memory:' AS information_schema;CREATE TABLE information_schema.columns(table_schema TEXT,table_name TEXT,column_name TEXT);INSERT INTO information_schema.columns VALUES('synthetic-memory','users','auth_version');CREATE TABLE users(id INTEGER PRIMARY KEY,role TEXT,verification_status TEXT,auth_version INTEGER);INSERT INTO users VALUES(4,'resident','pending',1);CREATE TABLE registration_intakes(public_id TEXT,user_id INTEGER,owner_session_hash TEXT,workflow_state TEXT);INSERT INTO registration_intakes VALUES('".$b->context['intake_id']."',4,NULL,'awaiting_biometrics');");
    $scope=new class implements RegistrationKycDatabaseBoundary{public function verify(PDO $db):void{if($db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='sqlite'||$db->query('PRAGMA database_list')->fetch(PDO::FETCH_ASSOC)['file']!=='')throw new RuntimeException('NOT_MEMORY');}};
    $auth=new RegistrationKycAuthentication($db,$scope,fn()=>true,fn()=>time());
    $http=new RegistrationKycHttp($auth,fn()=>['service'=>$service,'local_capture'=>$ops,'notices'=>[],'synthetic_only'=>true],fn()=>true);
    $session=['csrf_token'=>str_repeat('f',64),'registration_kyc_capability'=>['user_id'=>4,'intake_id'=>$b->context['intake_id'],'auth_version'=>1,'issued_at'=>time()]];
    $security=['api_origin'=>'http://127.0.0.1:33939','cors_origins'=>[]];$headers=['HTTP_ORIGIN'=>$security['api_origin'],'HTTP_X_CSRF_TOKEN'=>str_repeat('f',64)]+$server;
    $reply=$http->handle('POST','local-session',json_encode(['attempt_id'=>$f['attempt_id']]),'application/json',$headers,$session,$security);
    check($reply['status']===200&&$reply['body']['data']['capture_mode']==='local_advisory','authenticated local session dispatch');
    $denyHeaders=$headers;unset($denyHeaders['HTTP_X_CSRF_TOKEN']);
    $r=$http->handle('POST','local-capture','','multipart/form-data; boundary=synthetic',$denyHeaders,$session,$security,$f,$files);
    check($r['status']===403&&$m->writes===0,'CSRF before image inspection/write');
    $r=$http->handle('POST','session',json_encode(['attempt_id'=>$f['attempt_id']]),'application/json',$headers,$session,$security);
    check($r['status']===403,'local mode cannot call AWS/mock session');
    $none=[];$r=$http->handle('POST','local-capture','','multipart/form-data; boundary=synthetic',$headers,$none,$security,$f,$files);
    check($r['status']===403||$r['status']===401,'unauthenticated upload denied');
    $r=$http->handle('POST','local-capture','','multipart/form-data; boundary=synthetic',$headers,$session,$security,$f,$files);
    check($r['status']===200&&$r['body']['data']['registration_status']==='pending','authenticated multipart dispatch to existing assessment');
    // Local composition: no factory => guide; explicitly selected local never AWS.
    $c=['environment'=>'isolated-development','production_enabled'=>false,'local_application'=>['enabled'=>true,'production_enabled'=>false,'expires_at'=>time()+120,'approval_reference'=>'SYNTHETIC-TEST','approval_sha256'=>str_repeat('a',64)]];
    putenv('OROCONNECT_LOCAL_APPLICATION_ENABLED=1');
    $r=ServiceAssistantRuntime::compose($c,4)->chat('appointment',fn()=>null);
    check(!$r['provider_used']&&$r['mode']==='approved_guide','no fabricated local runtime');
    denied(fn()=>LocalApplicationComposition::conversation($c,0),'actor mandatory');
    $factory=$dir.DIRECTORY_SEPARATOR.'synthetic-factory.php';
    file_put_contents($factory,'<?php return function(int $actor):array { return ["guard"=>new LocalAiJobGuard(__DIR__,fn()=>8192,fn()=>true),"admission"=>function(){throw new RuntimeException("SYNTHETIC_RUNTIME_UNAVAILABLE");}]; };');chmod($factory,0600);
    $c['local_application']['orobot_factory']=['path'=>$factory,'sha256'=>hash_file('sha256',$factory)];
    check(LocalApplicationComposition::conversation($c,4)instanceof Closure,'existing genuine llama adapter composed');
    $r=ServiceAssistantRuntime::compose($c,4)->chat('appointment',fn()=>null);
    check(!$r['provider_used']&&!str_contains($r['answer'],'SYNTHETIC_RUNTIME_UNAVAILABLE'),'admission failure truthful safe guide');
    putenv('OROCONNECT_LOCAL_APPLICATION_ENABLED');denied(fn()=>LocalApplicationComposition::conversation($c,4),'explicit runtime switch required');
    putenv('OROCONNECT_LOCAL_APPLICATION_ENABLED=1');$c['local_application']['expires_at']=time()-1;
    denied(fn()=>LocalApplicationComposition::conversation($c,4),'expired runtime denied');
    echo json_encode(['status'=>'PASS','checks'=>$checks,'database'=>'sqlite memory only','models'=>'synthetic doubles only; no benchmark repeated','network_calls'=>0,'production_operations'=>0]);
}finally{
    if($env===false)putenv('OROCONNECT_LOCAL_APPLICATION_ENABLED');else putenv('OROCONNECT_LOCAL_APPLICATION_ENABLED='.$env);
    foreach(['synthetic-factory.php','local-ai.job.lock']as $name){$p=$dir.DIRECTORY_SEPARATOR.$name;if(is_file($p))unlink($p);}rmdir($dir);
}
