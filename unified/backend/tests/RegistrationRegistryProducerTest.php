<?php
declare(strict_types=1);
require_once __DIR__.'/../services/kyc/RegistrationRegistryProducer.php';
require_once __DIR__.'/../services/kyc/RegistrationAuthorityExchange.php';
require_once __DIR__.'/../services/kyc/RegistrationRegistryImport.php';
$n=0;$check=function(bool $v)use(&$n){$n++;if(!$v)throw new RuntimeException('REGISTRY_CHECK_'.$n);};
$deny=function(callable $f)use($check){try{$f();}catch(Throwable){$check(true);return;}$check(false);};
$now=time();$dir=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oro-registry-synthetic-'.bin2hex(random_bytes(8));
if(!mkdir($dir,0700))throw new RuntimeException('EXCLUSIVE_FIXTURE_REQUIRED');$owned=[];
$write=function($name,$body)use($dir,&$owned){$path=$dir.DIRECTORY_SEPARATOR.$name;$f=fopen($path,'xb');if(!$f)throw new RuntimeException();fwrite($f,$body);fclose($f);chmod($path,0600);$owned[]=$path;return $path;};
$context=['intake_id'=>str_repeat('a',32),'user_id'=>4,'revision'=>1,'id_type'=>'national_id','profile_id'=>'synthetic-test',
    'id_evidence_id'=>str_repeat('b',32),'id_evidence_sha256'=>str_repeat('c',64)];
$snapshot=['contract'=>'registration-registry-records.v1','synthetic_only'=>true,'exported_at'=>$now-1,'expires_at'=>$now+200,
    'jurisdiction'=>'fictional-barangay','account_scope_sha256'=>str_repeat('d',64),'complete_account_scope'=>true,
    'documents'=>[['intake_id'=>$context['intake_id'],'user_id'=>4,'revision'=>1,'evidence_sha256'=>$context['id_evidence_sha256'],
        'id_type'=>'national_id','profile_id'=>'synthetic-test','identity_key'=>'FICTIONAL-IDENTITY',
        'authenticity_state'=>'authentic','eligibility_state'=>'eligible','eligibility_rule_sha256'=>str_repeat('e',64),
        'valid_until'=>$now+150,'source_reference'=>'FICTIONAL-NOT-ISSUER-PROOF']],
    'persons'=>[['identity_key'=>'FICTIONAL-IDENTITY','resident_id'=>40,'jurisdiction'=>'fictional-barangay','residency_state'=>'active',
        'valid_from'=>$now-20,'valid_until'=>$now+150,'fraud_state'=>'clear']],
    'accounts'=>[['identity_key'=>'FICTIONAL-IDENTITY','user_id'=>4,'state'=>'pending']]];
$index=0;$lastPolicy=[];
$make=function($v,$synthetic=true)use($write,$now,&$index,&$lastPolicy){$raw=TrustedFactEnvelope::json($v);$path=$write('snapshot-'.(++$index).'.json',$raw);
    $lastPolicy=['contract'=>'registration-registry-snapshot.v1','execution_authorized'=>true,
        'synthetic_only'=>$synthetic,'issuer'=>'fictional-source','snapshot_file'=>$path,'snapshot_sha256'=>hash('sha256',$raw),
        'jurisdiction'=>'fictional-barangay','account_scope_sha256'=>str_repeat('d',64),'eligibility_rule_sha256'=>str_repeat('e',64),
        'max_age_seconds'=>300,'expires_at'=>$now+300];
    return new RegistrationRegistryProducer($lastPolicy,$synthetic);};
try{
    $p=$make($snapshot);$facts=$p->evaluate($context,$now);
    foreach(['document_authenticity_passed','eligibility_policy_passed','fraud_review_clear','duplicate_account_clear']as $k)$check($facts[$k]===true);
    $check($facts['resident_link_id']===40);$check($p->evaluate($context,$now)===$facts);
    foreach(['authenticity_state'=>['invalid','uncertain'],'eligibility_state'=>['ineligible','uncertain']]as $key=>$values)foreach($values as $value){
        $v=$snapshot;$v['documents'][0][$key]=$value;$f=$make($v)->evaluate($context,$now);
        $check(!$f[$key==='authenticity_state'?'document_authenticity_passed':'eligibility_policy_passed']);
    }
    foreach(['residency_state'=>'inactive','jurisdiction'=>'elsewhere','fraud_state'=>'unknown','valid_until'=>$now]as $key=>$value){
        $v=$snapshot;$v['persons'][0][$key]=$value;$f=$make($v)->evaluate($context,$now);$check(!$f['fraud_review_clear']);
    }
    foreach(['user_id'=>5,'revision'=>2,'id_evidence_sha256'=>str_repeat('f',64),'profile_id'=>'different']as $key=>$value){
        $f=$p->evaluate(array_replace($context,[$key=>$value]),$now);$check(!$f['document_authenticity_passed']);
    }
    $v=$snapshot;$v['accounts'][]=['identity_key'=>'FICTIONAL-IDENTITY','user_id'=>5,'state'=>'verified'];
    $check(!$make($v)->evaluate($context,$now)['duplicate_account_clear']);
    $v=$snapshot;$v['accounts'][0]['state']='verified';$check(!$make($v)->evaluate($context,$now)['duplicate_account_clear']);
    foreach(['documents','persons','accounts']as $key){$v=$snapshot;$v[$key][]=$v[$key][0];$q=$make($v);$deny(fn()=>$q->evaluate($context,$now));}
    $v=$snapshot;$v['complete_account_scope']=false;$q=$make($v);$deny(fn()=>$q->evaluate($context,$now));
    $v=$snapshot;$v['persons']=[];$check(!$make($v)->evaluate($context,$now)['duplicate_account_clear']);
    $v=$snapshot;$v['documents']=[];$check(!$make($v)->evaluate($context,$now)['document_authenticity_passed']);
    $deny(fn()=>$p->evaluate($context,$now+201));
    $pin=str_repeat('1',64);$digest=RegistrationRegistryProducer::requestDigest($context,$pin);
    $check($digest===RegistrationRegistryProducer::requestDigest(array_reverse($context,true),$pin));
    $check($digest!==RegistrationRegistryProducer::requestDigest(array_replace($context,['revision'=>2]),$pin));
    $deny(fn()=>RegistrationRegistryProducer::requestDigest(array_replace($context,['revision'=>0]),$pin));
    $deny(fn()=>$p->publish($dir,[],[],$pin,$now)); // synthetic NEVER enters genuine result namespace
    // Existing server request binds the same canonical digest. No provider/DB call.
    $source=['transport'=>'private-inbox-v1','automated_processor_authorized'=>true,'expires_at'=>$now+200,
        'approval_reference'=>'SYNTHETIC NO AUTHORIZATION','request_ttl_seconds'=>120];
    $request=(new RegistrationAuthorityExchange($dir,$source,$pin))->request($context,$now);
    $owned[]=$dir.DIRECTORY_SEPARATOR.$digest.'.request.json';$check($request['request_sha256']===$digest);
    $check((new RegistrationAuthorityExchange($dir,$source,$pin))->request($context,$now)===$request);
    // Offline serialization branch with fictional-only records and key. Metadata
    // switches mode solely to exercise the actual private publisher/consumer;
    // no runtime admission, account, provider, institutional approval or network.
    $v=$snapshot;$v['synthetic_only']=false;$publisher=$make($v,false);
    $key=$write('fictional.key',str_repeat('K',32));$source['version']='fictional-test-v1';
    $source['issuers']=['fictional-source'=>['approved'=>true,'verification_key_file'=>$key,'approval_sha256'=>str_repeat('2',64)]];
    $source['local_registry']=$lastPolicy;
    $exchange=new RegistrationAuthorityExchange($dir,$source,$pin);
    $result=$exchange->resolve($context,$now);$owned[]=$dir.DIRECTORY_SEPARATOR.$digest.'.result.json';
    $owned[]=$dir.DIRECTORY_SEPARATOR.$digest.'.use.json';$check(is_file(end($owned)));
    $check($result['duplicate_account_clear']===true&&$result['resident_link_id']===40);
    $check($result['request_sha256']===$digest&&$result['request_nonce']===$request['nonce']);
    $firstHash=hash_file('sha256',$dir.DIRECTORY_SEPARATOR.$digest.'.result.json');$check($exchange->resolve($context,$now)===$result);
    $check(hash_file('sha256',$dir.DIRECTORY_SEPARATOR.$digest.'.result.json')===$firstHash); // immutable replay
    $check($exchange->resolve($context+['internal_transient_context'=>'CHANGED NONAUTHORITATIVE METADATA'],$now)===$result);
    $next=array_replace($context,['revision'=>2]);$nextResult=$exchange->resolve($next,$now+1);
    $check(!$nextResult['document_authenticity_passed']&&!$nextResult['duplicate_account_clear']);
    $nextDigest=RegistrationRegistryProducer::requestDigest($next,$pin);
    $owned[]=$dir.DIRECTORY_SEPARATOR.$nextDigest.'.request.json';$owned[]=$dir.DIRECTORY_SEPARATOR.$nextDigest.'.result.json';
    $owned[]=$dir.DIRECTORY_SEPARATOR.$nextDigest.'.use.json';
    $check(hash_file('sha256',$dir.DIRECTORY_SEPARATOR.$digest.'.result.json')===$firstHash);
    // Actual immutable import and signed sanitized receipt, fictional source only.
    $imports=$dir.DIRECTORY_SEPARATOR.'imports';mkdir($imports,0700);$incoming=$lastPolicy['snapshot_file'];$importPolicy=$lastPolicy;
    $importPolicy['snapshot_file']=$imports.DIRECTORY_SEPARATOR.$importPolicy['snapshot_sha256'].'.snapshot.json';
    $importOp=str_repeat('3',32);$import=RegistrationRegistryImport::import($importPolicy,$incoming,$imports,$key,1,$importOp,false);
    $owned[]=$importPolicy['snapshot_file'];$owned[]=$imports.DIRECTORY_SEPARATOR.$importOp.'.import.json';
    $check($import['status']==='REGISTRY_IMPORT_VERIFIED');$check($import['counts']===['documents'=>1,'persons'=>1,'accounts'=>1]);
    $check((new RegistrationRegistryProducer($importPolicy,false))->evaluate($context,$now)['document_authenticity_passed']);
    $deniedImport=fn()=>RegistrationRegistryImport::import($importPolicy,$incoming,$imports,$key,1,$importOp,false);$deny($deniedImport);
    // A tampered private snapshot must fail, even if its JSON would otherwise pass.
    $raw=file_get_contents($owned[0]);file_put_contents($owned[0],$raw.' ');$deny(fn()=>$p->evaluate($context,$now));
    echo json_encode(['status'=>'PASS','checks'=>$n,'fixture'=>'fictional snapshot determinations, not genuine issuer proof',
        'publication'=>'actual HMAC file exchange; fictional fixture only; not genuine authorization','network_calls'=>0,'database_calls'=>0]),PHP_EOL;
}finally{foreach($owned as $path)if(is_file($path))unlink($path);if(isset($imports)&&is_dir($imports))rmdir($imports);rmdir($dir);}
