<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(1);
require_once __DIR__.'/support/Phase7gPreflightDiagnostics.php';
$n=0;$ok=static function(bool $v)use(&$n):void{if(!$v)throw new RuntimeException('preflight diagnostic assertion');++$n;};
$cases=[
    ['arguments','invocation','PREFLIGHT_ARGUMENTS_INVALID'],
    ['historical_recovery','evidence','HISTORICAL_EVIDENCE_INVALID'],
    ['historical_recovery','evidence','HISTORICAL_EVIDENCE_MISSING','recovery_result'],
    ['historical_recovery','evidence','HISTORICAL_EVIDENCE_NOT_REGULAR','recovery_journal'],
    ['historical_recovery','evidence','HISTORICAL_EVIDENCE_LINK_REJECTED','lease_archive'],
    ['historical_recovery','evidence','HISTORICAL_EVIDENCE_ACCESS_DENIED','recovery_result'],
    ['historical_recovery','evidence','HISTORICAL_EVIDENCE_HASH_MISMATCH','recovery_journal'],
    ['historical_recovery','evidence','HISTORICAL_EVIDENCE_UNKNOWN','lease_archive'],
    ['historical_recovery','evidence','HISTORICAL_MANIFEST_INVALID','recovery_result'],
    ['database_metadata','database_metadata','DATABASE_METADATA_UNAVAILABLE'],
    ['active_lease','lease','LEASE_CONFLICT'],
    ['schema_identity','database_identity','DATABASE_IDENTITY_OR_SCHEMA_MISMATCH'],
    ['current_baseline','baseline','BASELINE_READ_FAILED'],
    ['current_baseline','baseline','ROW_MANIFEST_MISMATCH'],
    ['current_baseline','baseline','FILE_MANIFEST_MISMATCH'],
    ['current_baseline','rate_limit','RATE_CAPACITY_INSUFFICIENT'],
];
foreach($cases as $case){
    [$stage,$category,$code]=$case;$artifactId=$case[3]??null;
    $r=Phase7gPreflightDiagnostics::report($stage,$category,$code,$artifactId);
    $ok($r['preflight']==='BLOCKED'&&$r['stage']===$stage&&$r['category']===$category&&$r['code']===$code);
    $ok($r['exit_code']===1&&$r['mutation_occurred']===false&&$r['lease_created']===false&&$r['evidence_log']===null);
}
$artifactCases=[
    ['/phase7fr-recovery-result.json','recovery_result'],
    ['/phase7fr-recovery.jsonl','recovery_journal'],
    ['/phase7d-active.lock.completed','lease_archive'],
];
foreach($artifactCases as [$relative,$id]){
    $ok(Phase7gPreflightDiagnostics::artifactIdForPath($relative)===$id);
    $r=Phase7gPreflightDiagnostics::report('historical_recovery','evidence','HISTORICAL_EVIDENCE_MISSING',$id);
    $ok($r['artifact_id']===$id&&$r['stage']==='historical_recovery'&&$r['exit_code']===1);
}
$ok(Phase7gPreflightDiagnostics::artifactIdForPath('/other-private-file.json')===null);
$forged=Phase7gPreflightDiagnostics::report('historical_recovery','evidence','HISTORICAL_EVIDENCE_MISSING','C:\\private\\receipt.json');
$ok($forged['stage']==='unknown'&&$forged['code']==='PREFLIGHT_DIAGNOSTIC_INVALID');
$missingId=Phase7gPreflightDiagnostics::report('historical_recovery','evidence','HISTORICAL_EVIDENCE_MISSING');
$ok($missingId['stage']==='unknown'&&$missingId['code']==='PREFLIGHT_DIAGNOSTIC_INVALID');
$invalid=Phase7gPreflightDiagnostics::report('C:\\private\\user@example.test','private','OTP=123456');
$json=json_encode($invalid,JSON_THROW_ON_ERROR);
$ok($invalid['stage']==='unknown'&&$invalid['code']==='PREFLIGHT_DIAGNOSTIC_INVALID');
$ok(!str_contains($json,'private')&&!str_contains($json,'user@example.test')&&!str_contains($json,'123456'));

$artifactStateCases=[
    [['directory_listed'=>true,'present'=>false], 'HISTORICAL_EVIDENCE_MISSING'],
    [['directory_listed'=>true,'present'=>true,'link'=>true], 'HISTORICAL_EVIDENCE_LINK_REJECTED'],
    [['directory_listed'=>true,'present'=>true,'link'=>false,'regular'=>false], 'HISTORICAL_EVIDENCE_NOT_REGULAR'],
    [['directory_listed'=>true,'present'=>true,'link'=>false,'regular'=>true,'readable'=>false], 'HISTORICAL_EVIDENCE_ACCESS_DENIED'],
    [['directory_listed'=>true,'present'=>true,'link'=>false,'regular'=>true,'readable'=>true,'hash_matches'=>false], 'HISTORICAL_EVIDENCE_HASH_MISMATCH'],
    [['directory_listed'=>false], 'HISTORICAL_EVIDENCE_UNKNOWN'],
    [['directory_listed'=>true,'present'=>true,'link'=>false,'regular'=>true,'readable'=>true,'hash_matches'=>null], 'HISTORICAL_EVIDENCE_UNKNOWN'],
];
foreach($artifactStateCases as [$observation,$expectedCode]){
    $code=Phase7gPreflightDiagnostics::classifyArtifactObservation($observation);
    $ok($code===$expectedCode);
    $r=Phase7gPreflightDiagnostics::report('historical_recovery','evidence',$code,'recovery_result');
    $ok($r['code']===$expectedCode&&$r['artifact_id']==='recovery_result');
}
$tempBase=realpath(sys_get_temp_dir());
if(!is_string($tempBase))throw new RuntimeException('temporary artifact probe root unavailable');
$temp=$tempBase.DIRECTORY_SEPARATOR.'phase7g-artifact-probe-'.bin2hex(random_bytes(8));
if(!mkdir($temp,0700))throw new RuntimeException('temporary artifact probe setup');
try{
    $ok(Phase7gPreflightDiagnostics::inspectPinnedArtifact($temp,'/phase7fr-recovery-result.json')==='HISTORICAL_EVIDENCE_MISSING');
    $directory=$temp.DIRECTORY_SEPARATOR.'phase7fr-recovery-result.json';mkdir($directory);
    $observed=Phase7gPreflightDiagnostics::inspectPinnedArtifact($temp,'/phase7fr-recovery-result.json');
    $ok($observed==='HISTORICAL_EVIDENCE_NOT_REGULAR');
    rmdir($directory);
    file_put_contents($directory,'synthetic altered fixture');
    $observed=Phase7gPreflightDiagnostics::inspectPinnedArtifact($temp,'/phase7fr-recovery-result.json');
    $ok($observed==='HISTORICAL_EVIDENCE_HASH_MISMATCH');
    unlink($directory);
}finally{
    $ownedPath=$temp.DIRECTORY_SEPARATOR.'phase7fr-recovery-result.json';
    if(is_file($ownedPath))unlink($ownedPath);
    if(is_dir($ownedPath))rmdir($ownedPath);
    if(is_dir($temp))rmdir($temp);
}
$manifest=Phase7gPreflightDiagnostics::report('historical_recovery','evidence','HISTORICAL_MANIFEST_INVALID','recovery_result');
$ok($manifest['code']==='HISTORICAL_MANIFEST_INVALID'&&$manifest['artifact_id']==='recovery_result');
$unknownArtifact=Phase7gPreflightDiagnostics::report('historical_recovery','evidence','HISTORICAL_EVIDENCE_HASH_MISMATCH','C:\\private\\result.json');
$ok($unknownArtifact['stage']==='unknown'&&$unknownArtifact['code']==='PREFLIGHT_DIAGNOSTIC_INVALID');
echo "$n database-free Phase 7G sanitized PHP diagnostic checks passed.\n";
