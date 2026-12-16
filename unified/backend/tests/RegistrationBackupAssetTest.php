<?php
declare(strict_types=1);
require_once __DIR__.'/../services/RegistrationBackupAsset.php';
$n=0;$check=function(bool $v)use(&$n){$n++;if(!$v)throw new RuntimeException('BACKUP_CHECK_'.$n);};
$deny=function(callable $f)use($check){try{$f();}catch(Throwable){$check(true);return;}$check(false);};
$dir=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oro-backup-synthetic-'.bin2hex(random_bytes(8));
if(!mkdir($dir,0700))throw new RuntimeException('EXCLUSIVE_FIXTURE_REQUIRED');$owned=[];
$write=function($name,$body)use($dir,&$owned){$path=$dir.DIRECTORY_SEPARATOR.$name;$f=fopen($path,'xb');if(!$f)throw new RuntimeException();fwrite($f,$body);fclose($f);chmod($path,0600);$owned[]=$path;return $path;};
$id=str_repeat('a',32);$sha=hash('sha256','FICTIONAL DOCUMENT');$bytes='FICTIONAL ENCRYPTED BACKUP COPY NOT AN ID';
$name=str_repeat('b',64).'.enc';$path=$write($name,$bytes);
$inventory=['contract'=>'registration-local-backups.v1','approval_reference'=>'FICTIONAL TEST ONLY','expires_at'=>time()+60,
    'complete_local_scope'=>true,'writers_frozen'=>true,'roots'=>['test'=>$dir],
    'copies'=>[['evidence_id'=>$id,'plaintext_sha256'=>$sha,'root'=>'test','name'=>$name,'ciphertext_sha256'=>hash('sha256',$bytes),'bytes'=>strlen($bytes)]]];
$index=0;$make=function($v)use(&$index,$write){$raw=TrustedFactEnvelope::json($v);return new RegistrationBackupAsset(['execution_authorized'=>true,
    'inventory_file'=>$write('inventory-'.(++$index).'.json',$raw),'inventory_sha256'=>hash('sha256',$raw)]);};
$e=['public_id'=>$id,'content_sha256'=>hex2bin($sha)];
try{
    $a=$make($inventory);$r=$a->inspect($e);$check($r===['evidence_id'=>$id,'plaintext_sha256'=>$sha]);
    $check(!$a->absent($r));$deny(fn()=>$a->inspect(array_replace($e,['public_id'=>str_repeat('c',32)])));
    $deny(fn()=>$a->inspect(array_replace($e,['content_sha256'=>str_repeat('x',32)])));
    foreach(['writers_frozen'=>false,'complete_local_scope'=>false,'expires_at'=>time()]as $key=>$value){$v=$inventory;$v[$key]=$value;$q=$make($v);$deny(fn()=>$q->inspect($e));}
    foreach(['name'=>'../outside.enc','bytes'=>0,'ciphertext_sha256'=>str_repeat('0',64)]as $key=>$value){$v=$inventory;$v['copies'][0][$key]=$value;$q=$make($v);$deny(fn()=>$q->inspect($e));}
    $v=$inventory;$v['copies'][]=$v['copies'][0];$q=$make($v);$deny(fn()=>$q->inspect($e));
    $deny(fn()=>(new RegistrationBackupAsset([]))->inspect($e));
    $check(file_get_contents($path)===$bytes); // negative checks did not erase
    file_put_contents($path,$bytes.'TAMPER');$deny(fn()=>$a->erase($r));$check(is_file($path));file_put_contents($path,$bytes);
    $a->erase($r);$check($a->absent($r));$check(!file_exists($path));
    // Resume only with the same approved reserved scope; no real worker invoked.
    $a->erase($r);$check($a->absent($r));
    echo json_encode(['status'=>'PASS','checks'=>$n,'fixture_files_only'=>true,'database_connections'=>0,
        'provider_deletion'=>'NOT ASSERTED','remote_backup_deletion'=>'NOT IMPLEMENTED']),PHP_EOL;
}finally{foreach($owned as $p)if(is_file($p))unlink($p);rmdir($dir);}
