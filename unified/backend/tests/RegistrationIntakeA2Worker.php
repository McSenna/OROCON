<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeA2Fixture.php';
set_time_limit(15);
try {
    if(PHP_SAPI!=='cli' || count($argv)!==6)throw new RuntimeException('A2_WORKER_ARGUMENTS');
    $db=RegistrationIntakeA2Scope::connect($argv[1]);
    $repo=new RegistrationIntakeRepository($db,RegistrationIntakeA2Fixture::codec());
    $db->exec('SET innodb_lock_wait_timeout=2');
    if($argv[2]==='revision') {
        $repo->transaction(fn($r)=>$r->appendRevision(['session_hash'=>$argv[3]],$argv[4],(int)$argv[5],
            'synthetic-national-front','national_id',RegistrationIntakeA2Fixture::notice()));
    } elseif($argv[2]==='create') {
        $repo->transaction(fn($r)=>$r->createDraft($argv[3],RegistrationIntakeA2Fixture::draft($argv[4])));
    } else throw new RuntimeException('A2_WORKER_ARGUMENTS');
    echo "A2_WORKER_COMMITTED\n";
} catch(RegistrationIntakePersistenceException $e) {
    echo "A2_WORKER_REFUSED ".$e->reason."\n";exit(3);
} catch(Throwable) { echo "A2_WORKER_FAILED_SAFE\n";exit(4); }
