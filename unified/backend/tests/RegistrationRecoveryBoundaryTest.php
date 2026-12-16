<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(2);
require_once __DIR__.'/../services/RegistrationRecoveryRuntime.php';
$n=0;$ok=function($v)use(&$n){$n++;if(!$v)throw new RuntimeException('RECOVERY_BOUNDARY_'.$n);};
$deny=function($f)use($ok){try{$f();}catch(Throwable){$ok(true);return;}$ok(false);};
$deny(fn()=>RegistrationRecoveryRuntime::journal([]));
$fake=new class extends PDO{public function __construct(){}};
foreach([[],['environment'=>'production'],['environment'=>'genuine-development','production_enabled'=>false,'_official_release'=>[]]]as $c)
    $deny(fn()=>RegistrationRecoveryRuntime::run($fake,$c,[],'restore',str_repeat('a',32),str_repeat('b',32),str_repeat('c',32),str_repeat('d',32)));
$deny(fn()=>RegistrationRecoveryRuntime::journal(['registration_recovery'=>['execution_authorized'=>true,'backup_directory'=>'C:/private/backup','journal'=>['directory'=>'C:/private/backup/journal']]]));
$root=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oro-recovery-boundary-'.bin2hex(random_bytes(8));mkdir($root,0700);$key=$root.DIRECTORY_SEPARATOR.'key';file_put_contents($key,str_repeat('K',32));chmod($key,0600);
$journalDir=$root.DIRECTORY_SEPARATOR.'journal';mkdir($journalDir,0700);$dataset=str_repeat('1',32);
$p=['execution_authorized'=>true,'dataset_id'=>$dataset,'directory'=>$journalDir,'key_file'=>$key,'minimum_sequence'=>0,
    'checkpoint_sha256'=>hash('sha256','oroconnect-recovery-v1:'.$dataset),'expires_at'=>time()+60,'approval_reference'=>'FICTIONAL'];
$e=['intake_public'=>str_repeat('a',32),'public_id'=>str_repeat('b',32),'revision'=>1,'side'=>'front','storage_reference'=>'uploads/id_verify/'.str_repeat('c',64).'.png','content_sha256'=>str_repeat('D',32)];
try{
    $j=new RegistrationRecoveryJournal($p,1);$j->initialize();$binding=RegistrationRecoveryJournal::binding($e);
    foreach([['revision'=>1.5],['side'=>'other'],['storage_reference'=>'../unsafe']]as $bad)$deny(fn()=>RegistrationRecoveryJournal::binding(array_replace($e,$bad)));
    $asset=new class($j,$e,$ok)implements RegistrationRetentionAsset{
        public int $erases=0;
        public function __construct(private $j,private $e,private $ok){}
        public function inspect(array $e):array{return ['fixture_only'=>true];}
        public function erase(array $r):void{
            ($this->ok)(RegistrationRecoveryJournal::disposition($this->j->snapshot(),$this->e['public_id'],RegistrationRecoveryJournal::binding($this->e))['deleted']);
            $this->erases++;throw new RuntimeException('FICTIONAL ERASURE FAILURE');
        }
        public function absent(array $r):bool{return false;}
    };
    $wrapped=new RegistrationJournaledRetentionAsset($asset,$j,str_repeat('e',32));$reservation=$wrapped->inspect($e);
    $deny(fn()=>$wrapped->erase($reservation));$ok($asset->erases===1);
    $ok(RegistrationRecoveryJournal::disposition($j->snapshot(),$e['public_id'],$binding)['deleted']);
    $before=$j->snapshot();$p2=$p;$p2['execution_authorized']=false;$deny(fn()=>(new RegistrationRecoveryJournal($p2,1))->snapshot());$ok($j->snapshot()===$before);
    echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'real journal wrapper with deliberately failing fictional asset','database_calls'=>0,'real_erasure'=>0]),PHP_EOL;
}finally{foreach(new DirectoryIterator($journalDir)as $f)if(!$f->isDot()&&$f->isFile()&&!$f->isLink())unlink($f->getPathname());rmdir($journalDir);unlink($key);rmdir($root);}
