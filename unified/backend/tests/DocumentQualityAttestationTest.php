<?php
declare(strict_types=1);
require_once __DIR__.'/../services/DocumentImageQualityAttestation.php';
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE registration_intake_revisions(id INTEGER,intake_id INTEGER,revision INTEGER)');
$db->exec('CREATE TABLE registration_intake_evidence(public_id TEXT,content_sha256 BLOB,revision_id INTEGER,retention_state TEXT)');
$db->exec('CREATE TABLE registration_intake_operations(intake_id INTEGER,revision INTEGER,action TEXT,status TEXT,response_schema_json TEXT)');
$db->exec('INSERT INTO registration_intake_revisions VALUES(1,7,1),(2,8,1)');
$checks=0;
$check=function(bool $ok,string $why)use(&$checks){$checks++;if(!$ok)throw new RuntimeException('FAIL '.$why);};
$deny=function(callable $f,string $why)use($check){$refused=false;try{$f();}catch(Throwable){$refused=true;}$check($refused,$why);};
$policy=DocumentImageQuality::developmentPolicy();$policy['calibrated']=true;$policy['calibration_sha256']=hash('sha256','FICTIONAL CALIBRATION SCHEMA NOT APPROVAL');
$id=str_repeat('a',32);$hash=hash('sha256','FICTIONAL IMAGE ONLY');$e=['public_id'=>$id,'content_sha256'=>strtoupper($hash)];
$q=['detector'=>DocumentImageQuality::VERSION,'decision'=>'measured_checks_pass','calibrated'=>true,'reasons'=>[],
    'policy_version'=>$policy['version'],'policy_sha256'=>hash('sha256',json_encode($policy,JSON_THROW_ON_ERROR)),'content_sha256'=>$hash];
$op=['evidence_id'=>$id,'content_sha256'=>$hash,'image_quality'=>$q];
$deny(fn()=>DocumentImageQualityAttestation::assertRevision($db,1,$policy),'missing evidence denied');
$s=$db->prepare("INSERT INTO registration_intake_evidence VALUES(?,?,1,'retained')");$s->execute([$id,hex2bin($hash)]);
$deny(fn()=>DocumentImageQualityAttestation::assertRevision($db,1,$policy),'historical unassessed image denied');
$insert=function(int $case,string $status,array $body)use($db){$db->prepare("INSERT INTO registration_intake_operations VALUES(?,1,'upload',?,?)")->execute([$case,$status,json_encode($body,JSON_THROW_ON_ERROR)]);};
$insert(8,'succeeded',$op);$insert(7,'running',$op);
$deny(fn()=>DocumentImageQualityAttestation::assertRevision($db,1,$policy),'wrong intake and unfinished operation cannot attest');
$insert(7,'succeeded',$op);DocumentImageQualityAttestation::assertRevision($db,1,$policy);$check(true,'exact committed server upload receipt accepted');
$check(DocumentImageQualityAttestation::matches($e,$op,$policy),'same image and current policy');
foreach(['content_sha256'=>str_repeat('b',64),'policy_sha256'=>str_repeat('c',64),'calibrated'=>false,'decision'=>'retake_required','reasons'=>['low_focus']]as $field=>$bad){
    $changed=$op;$changed['image_quality'][$field]=$bad;$check(!DocumentImageQualityAttestation::matches($e,$changed,$policy),'quality mismatch '.$field);
}
$check(!DocumentImageQualityAttestation::matches($e,['approved'=>true,'quality_passed'=>true],$policy),'client Boolean cannot replace server receipt');
$other=$e;$other['public_id']=str_repeat('d',32);$check(!DocumentImageQualityAttestation::matches($other,$op,$policy),'cross evidence denied');
$changed=$policy;$changed['laplacian_min']++;$deny(fn()=>DocumentImageQualityAttestation::assertRevision($db,1,$changed),'changed calibration requires fresh retake');
$insert(7,'succeeded',$op);$deny(fn()=>DocumentImageQualityAttestation::assertRevision($db,1,$policy),'duplicate attestation conflicts, never choose one');
$check((int)$db->query('SELECT COUNT(*) FROM registration_intake_evidence')->fetchColumn()===1,'original evidence never repaired/deleted');
echo json_encode(['status'=>'PASS','checks'=>$checks,'database'=>'fictional SQLite in-memory','historical_records_rewritten'=>false,'provider_calls'=>0]),PHP_EOL;
