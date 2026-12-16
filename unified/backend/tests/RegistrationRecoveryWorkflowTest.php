<?php
declare(strict_types=1);
require_once __DIR__.'/../services/RegistrationEvidenceRecovery.php';
$n=0;$ok=function($v)use(&$n){$n++;if(!$v)throw new RuntimeException('RECOVERY_TEST_'.$n);};
$deny=function($f)use($ok){try{$f();}catch(Throwable){$ok(true);return;}$ok(false);};
$root=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oro-recovery-fictional-'.bin2hex(random_bytes(8));if(!mkdir($root,0700))throw new RuntimeException();
$dirs=[];foreach(['source','backup','journal']as $name){$p=$root.DIRECTORY_SEPARATOR.$name;mkdir($p,0700);$dirs[$name]=realpath($p);}
$key=$root.DIRECTORY_SEPARATOR.'key';file_put_contents($key,str_repeat('K',32));chmod($key,0600);
$dataset=str_repeat('1',32);$p=['execution_authorized'=>true,'dataset_id'=>$dataset,'directory'=>$dirs['journal'],'key_file'=>$key,
    'minimum_sequence'=>0,'checkpoint_sha256'=>hash('sha256','oroconnect-recovery-v1:'.$dataset),'expires_at'=>time()+600,'approval_reference'=>'FICTIONAL NOT AUTHORIZATION'];
$j=new RegistrationRecoveryJournal($p,1);$cipher=new IdentityEvidenceCipher(str_repeat('C',32),'fictional-test');$audit=[];$allowed=true;
$im=imagecreatetruecolor(20,20);imagefill($im,0,0,0xffaaff);ob_start();imagepng($im);$plain=ob_get_clean();imagedestroy($im);
$e=['intake_public'=>str_repeat('a',32),'public_id'=>str_repeat('b',32),'revision'=>1,'side'=>'front','storage_reference'=>'uploads/id_verify/'.str_repeat('c',64).'.png',
    'content_sha256'=>hash('sha256',$plain,true),'byte_count'=>strlen($plain),'mime'=>'image/png','retention_state'=>'retained','purge_after'=>null,'retention_due'=>false];
$source=$dirs['source'].DIRECTORY_SEPARATOR.basename($e['storage_reference']);$raw=$cipher->seal($plain,$e['storage_reference'],['intake_id'=>$e['intake_public'],'revision'=>1,'side'=>'front']);file_put_contents($source,$raw);chmod($source,0600);
$authorize=function($action)use(&$allowed){if(!$allowed)throw new RuntimeException('DENIED');};
$catalog=function($intake,$id)use(&$e){if($intake!==$e['intake_public']||$id!==$e['public_id'])throw new RuntimeException('OWNERSHIP');return $e;};
$capture=function($e,$action,$op,$body)use(&$audit){$audit[]=['action'=>$action,'op'=>$op,'body'=>$body];};
$w=new RegistrationEvidenceRecovery($dirs['source'],$dirs['backup'],str_repeat('M',32),$j,$cipher,$authorize,$catalog,$capture,str_repeat('d',64));
$op=fn($x)=>str_repeat($x,32);
try{
    $j->initialize();$ok($j->snapshot()['sequence']===0);$deny(fn()=>$j->initialize());
    $v=$w->backup($op('2'),$e['intake_public'],$e['public_id']);$ok($v['status']==='BACKUP_VERIFIED');$ok(count($audit)===1);
    $deny(fn()=>$w->backup($op('2'),$e['intake_public'],$e['public_id']));
    unlink($source);$v=$w->restore($op('3'),$op('2'),$e['intake_public'],$e['public_id']);$ok($v['status']==='RESTORED_VERIFIED');$ok(file_get_contents($source)===$raw);
    $deny(fn()=>$w->restore($op('4'),$op('2'),$e['intake_public'],str_repeat('e',32)));
    $allowed=false;$deny(fn()=>$w->backup($op('5'),$e['intake_public'],$e['public_id']));$allowed=true;
    $e['retention_due']=true;$deny(fn()=>$w->backup($op('5'),$e['intake_public'],$e['public_id']));$e['retention_due']=false;
    $binding=RegistrationRecoveryJournal::binding($e);$j->append('hold',$op('6'),$e['public_id'],$binding,$op('6'));
    $deny(fn()=>$j->append('tombstone',$op('7'),$e['public_id'],$binding));
    $deny(fn()=>$w->restore($op('8'),$op('2'),$e['intake_public'],$e['public_id']));
    $j->append('release',$op('9'),$e['public_id'],$binding,$op('6'));
    // Real workflow reconciliation of a fictional interrupted partial copy.
    unlink($source);$j->append('restore_intent',$op('a'),$e['public_id'],$binding,null,hash('sha256',$raw));file_put_contents($source,substr($raw,0,30));chmod($source,0600);
    $ok($w->reconcile($op('a'),$op('2'),$e['intake_public'],$e['public_id'])['status']==='OWNED_PARTIAL_QUARANTINED');$ok(!file_exists($source));
    $ok(is_file($dirs['backup'].DIRECTORY_SEPARATOR.$op('a').'.partial.enc'));
    $ok($w->restore($op('b'),$op('2'),$e['intake_public'],$e['public_id'])['status']==='RESTORED_VERIFIED');
    // Crash after full copy but before completion gets verified, not recopied.
    $j->append('restore_intent',$op('c'),$e['public_id'],$binding,null,hash('sha256',$raw));
    $ok($w->reconcile($op('c'),$op('2'),$e['intake_public'],$e['public_id'])['status']==='INTERRUPTED_COMPLETE_COPY_VERIFIED');
    // Crash AFTER signed completion but BEFORE database audit: explicit
    // reconciliation records the evidence without inventing the lost receipt.
    $failAudit=true;$flaky=function($row,$action,$op,$body)use(&$failAudit,$capture){if($failAudit)throw new RuntimeException('FICTIONAL AUDIT FAILURE');$capture($row,$action,$op,$body);};
    $w2=new RegistrationEvidenceRecovery($dirs['source'],$dirs['backup'],str_repeat('M',32),$j,$cipher,$authorize,$catalog,$flaky,str_repeat('d',64));
    $deny(fn()=>$w2->restore($op('f'),$op('2'),$e['intake_public'],$e['public_id']));$failAudit=false;
    $ok($w2->reconcile($op('f'),$op('2'),$e['intake_public'],$e['public_id'])['status']==='COMPLETED_JOURNAL_AUDIT_RECONCILED');
    $ok(end($audit)['action']==='evidence_reconcile');
    $s=$j->snapshot();$pinned=$p;$pinned['minimum_sequence']=$s['sequence'];$pinned['checkpoint_sha256']=$s['sha256'];$ok((new RegistrationRecoveryJournal($pinned))->snapshot()['sha256']===$s['sha256']);
    $head=$dirs['journal'].DIRECTORY_SEPARATOR.'HEAD.json';$saved=file_get_contents($head);file_put_contents($head,TrustedFactEnvelope::json(['sequence'=>0,'sha256'=>$j->genesis()]));
    $deny(fn()=>(new RegistrationRecoveryJournal($pinned))->snapshot());file_put_contents($head,$saved);
    // Tombstone survives a simulated older DATABASE row still saying retained.
    $j->append('tombstone',$op('d'),$e['public_id'],$binding);unlink($source);$deny(fn()=>$w->restore($op('e'),$op('2'),$e['intake_public'],$e['public_id']));
    $ok(!file_exists($source));$ok(RegistrationRecoveryJournal::disposition($j->snapshot(),$e['public_id'],$binding)['deleted']);
    $deny(fn()=>RegistrationRecoveryJournal::disposition($j->snapshot(),$e['public_id'],str_repeat('f',64)));
    $ok(count($audit)>=4);
    echo json_encode(['status'=>'PASS','checks'=>$n,'database_calls'=>0,'fixture'=>'encrypted fictional PNG and private temp journal','real_backup_operations'=>0,'native_DB_restore'=>'NOT TESTED']),PHP_EOL;
}finally{
    // Exact files exclusively created under this verified synthetic root only.
    foreach($dirs as $dir){foreach(new DirectoryIterator($dir)as $f)if(!$f->isDot()&&$f->isFile()&&!$f->isLink())unlink($f->getPathname());rmdir($dir);}unlink($key);rmdir($root);
}
