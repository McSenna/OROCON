<?php
declare(strict_types=1);
require __DIR__.'/analytics-assistant.php';require_once __DIR__.'/../services/ServiceAssistantRuntime.php';
$start=$checks;$text='SYNTHETIC registration guidance. No genuine identity acceptance.';
$e=['approved'=>true,'service'=>'registration','text'=>$text,'version'=>'fictional-v2','source_ref'=>'FICTIONAL-GUIDANCE','sha256'=>hash('sha256',$text),'keywords'=>['registration'],'expires_at'=>time()+60];
$c=['environment'=>'isolated-development','provider_dispatch_enabled'=>false,'approved_service_content'=>[$e]];
$v=ServiceAssistantRuntime::compose($c,2)->answer('registration',fn()=>throw new RuntimeException('Registration has no document fee'));
check($v['mode']==='approved_guide'&&!str_contains($v['answer'],'Fee:'),'registration topic without invented document fee');
$expired=$e;$expired['expires_at']=time()-1;$c['approved_service_content']=[$expired];
check(ServiceAssistantRuntime::compose($c,2)->answer('registration',fn()=>null)['mode']==='guide_unavailable','expired corpus excluded');
$root=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oroconnect-assistant-test-'.bin2hex(random_bytes(8));mkdir($root,0700);
$p=['approved'=>true,'provider'=>'aws-bedrock-converse','approval_reference'=>'SYNTHETIC-ONLY','approval_sha256'=>hash('sha256','FICTIONAL'),
    'region'=>'ap-southeast-1','model_id'=>'fictional.model-v1:0','expires_at'=>time()+60,'max_calls'=>2,'per_actor_per_minute'=>1,'quota_directory'=>$root];
try{
    $artifact=$root.DIRECTORY_SEPARATOR.'fictional-guidance.json';$raw=json_encode([$e],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
    $f=fopen($artifact,'xb');fwrite($f,$raw);fclose($f);chmod($artifact,0600);
    $c['approved_service_content_artifact']=['path'=>$artifact,'sha256'=>hash('sha256',$raw)];
    check(ServiceAssistantRuntime::compose($c,2)->answer('registration',fn()=>null)['mode']==='approved_guide','private pinned corpus avoids root configuration size pressure');
    $badCorpus=$c;$badCorpus['approved_service_content_artifact']['sha256']=str_repeat('a',64);rejects(fn()=>ServiceAssistantRuntime::compose($badCorpus,2),'tampered corpus pin denied',503);
    unset($c['approved_service_content_artifact']);
    ServiceAssistantRuntime::reserve($p,2);check(true,'exclusive budget reserved before fake dispatch');
    rejects(fn()=>ServiceAssistantRuntime::reserve($p,2),'per-actor minute bound');ServiceAssistantRuntime::reserve($p,4);
    rejects(fn()=>ServiceAssistantRuntime::reserve($p,5),'global policy budget not refunded');
    foreach([['approved'=>false],['expires_at'=>0],['model_id'=>'https://unknown.invalid'],['max_calls'=>0],['region'=>'bad']]as $change)rejects(fn()=>ServiceAssistantRuntime::validate(array_replace($p,$change)),'invalid provider policy');
    $client=new class { public array $request=[];public string $text='{"source_indexes":[0]}';public function converse($r){$this->request=$r;return ['output'=>['message'=>['content'=>[['text'=>$this->text]]]]];} };
    $facts=[['service'=>'registration','text'=>$text]];
    check(ServiceAssistantRuntime::select($client,'fictional.model',$facts)===['source_indexes'=>[0]],'real adapter contract with fake transport');
    check($client->request['inferenceConfig']['maxTokens']===64&&!str_contains(json_encode($client->request),'private question'),'bounded request; approved facts only');
    foreach(['{"source_indexes":[0],"source_indexes":[1]}','{"source_indexes":[0],"invented":"policy"}',str_repeat('X',1025),'not json']as $bad){$client->text=$bad;rejects(fn()=>ServiceAssistantRuntime::select($client,'fictional.model',$facts),'invalid provider output');}
    $c['approved_service_content']=[$e];$c['assistant_provider']=$p+['enabled'=>true];
    check(!ServiceAssistantRuntime::compose($c,2)->answer('registration',fn()=>null)['provider_used'],'isolated runtime cannot call a genuine provider');
    $paths=array_values(array_filter(glob($root.DIRECTORY_SEPARATOR.'*.json'),fn($path)=>preg_match('/^[a-f0-9]{64}\.json$/D',basename($path))===1));check(count($paths)===1,'one immutable-policy quota state');
    $body=file_get_contents($paths[0]);check(!str_contains($body,$text)&&!str_contains($body,'question'),'quota has no conversation or approved text');
}finally{foreach(glob($root.DIRECTORY_SEPARATOR.'*')as $file)unlink($file);rmdir($root);}
$docText='FICTIONAL document instructions';$docEntry=['approved'=>true,'version'=>'fictional-v1','service'=>'Barangay Certification','text'=>$docText,'sha256'=>hash('sha256',$docText),'keywords'=>['certification'],'source_ref'=>'FICTIONAL-DOC'];
$guide=new ServiceAssistant([$docEntry],null,fn($type)=>['version'=>'fictional-policy','sha256'=>str_repeat('a',64),'required_resident_fields'=>['first_name'],'supporting_requirements'=>[['id'=>'fictional','label'=>'FICTIONAL PROOF']]]);
$first=$guide->answer('certification',fn()=>['amount_centavos'=>12500]);
check($first['context_service']==='Barangay Certification'&&str_contains($first['answer'],'FICTIONAL PROOF'),'live approved requirement contract and returned bounded topic');
check(count($first['sources'])===2&&$first['sources'][0]['sha256']===str_repeat('a',64),'policy requirements have separate source citation');
$follow=$guide->answer('how much is the fee?',fn()=>['amount_centavos'=>17500],$first['context_service']);
check(str_contains($follow['answer'],'175.00')&&!str_contains($follow['answer'],'125.00'),'follow-up uses current fee, not cached text');
check($guide->answer('unknown unrelated question',fn()=>null,$first['context_service'])['mode']==='guide_unavailable','conversation context cannot invent unrelated guidance');
rejects(fn()=>$guide->answer('fee',fn()=>null,'unapproved-topic'),'unsupported client topic');
$paragraphs=$docEntry;$paragraphs['text']="FICTIONAL general instructions.\n\nFICTIONAL supporting requirements.";$paragraphs['sha256']=hash('sha256',$paragraphs['text']);
$extractive=new ServiceAssistant([$paragraphs],fn($facts)=>['answer_passages'=>[['source_index'=>0,'text'=>'FICTIONAL supporting requirements.']]]);
$answer=$extractive->answer('certification requirements',fn()=>['amount_centavos'=>12500]);
check($answer['mode']==='provider_extractive_approved_answer'&&str_starts_with($answer['answer'],'FICTIONAL supporting requirements.'),'AI contract selects grounded complete approved paragraph');
foreach(['invented requirements','supporting requirements.','FICTIONAL general instructions. modified']as $quote){
    $bad=new ServiceAssistant([$paragraphs],fn()=>['answer_passages'=>[['source_index'=>0,'text'=>$quote]]]);
    check($bad->answer('certification',fn()=>null)['mode']==='approved_guide','arbitrary/incomplete model prose falls back truthfully');
}
$fakeModel=new class{public array $request=[];public function converse($r){$this->request=$r;return ['output'=>['message'=>['content'=>[['text'=>'{"answer_passages":[{"source_index":0,"text":"FICTIONAL supporting requirements."}]}']]]]];}};
$selected=ServiceAssistantRuntime::extract($fakeModel,'fictional.model',[['text'=>$paragraphs['text'],'request_kind'=>'requirements']]);
check($selected['answer_passages'][0]['text']==='FICTIONAL supporting requirements.'&&$fakeModel->request['inferenceConfig']['maxTokens']===512,'bounded Converse extractive answering adapter with fake transport');
check(!str_contains(json_encode($fakeModel->request),'raw_question'),'model request has approved facts and finite public intent only');
$linked=$docEntry+['source_url'=>'https://public-source.gov.ph/fictional-reference'];
$linkGuide=new ServiceAssistant([$linked],null,null,['public-source.gov.ph']);
check($linkGuide->answer('certification',fn()=>null)['sources'][0]['url']===$linked['source_url'],'approved configured source link');
foreach(['https://unknown.invalid/path','http://public-source.gov.ph/path','https://private@public-source.gov.ph/path','https://public-source.gov.ph/path?secret=x']as $url){
    $badLink=new ServiceAssistant([array_replace($linked,['source_url'=>$url])],null,null,['public-source.gov.ph']);
    check(!isset($badLink->answer('certification',fn()=>null)['sources'][0]['url']),'unapproved or unsafe link excluded');
}
echo json_encode(['status'=>'PASS','additional_checks'=>$checks-$start,'total_checks'=>$checks,'provider_calls'=>0,'genuine_ai'=>'NOT TESTED']),PHP_EOL;
