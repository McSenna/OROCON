<?php
declare(strict_types=1);
require_once __DIR__.'/support/KycHttpFixture.php';$c=kycFixtureConfig();$db=kycFixtureDb($c);
$n=(int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn();$active=(int)$db->query("SELECT COUNT(*) FROM users WHERE id>=5 AND verification_status<>'pending'")->fetchColumn();
$attempts=(int)$db->query('SELECT COUNT(*) FROM registration_kyc_attempts')->fetchColumn();$audit=(int)$db->query('SELECT COUNT(*) FROM registration_kyc_audit')->fetchColumn();
$rows=$db->query('SELECT attempt_id,user_id FROM registration_kyc_attempts WHERE user_id>=5')->fetchAll(PDO::FETCH_ASSOC);$scope=new KycHttpFixtureScope($c);$store=new RegistrationKycPdoStore($db,new RegistrationKycEvidenceEnvelope(hex2bin($c['test_key']),'private-test-key'),$scope);$bad=0;
foreach($rows as $row){$r=$store->transaction(fn()=>$store->find($row['attempt_id']));if(($r['assessment']['biometric_verified']??false)!==false)$bad++;}
$ok=$n===9&&$active===0&&$attempts===6&&$audit>=20&&$bad===0;
echo json_encode(['checks'=>5,'failures'=>$ok?[]:['FINAL_COUNTS_OR_APPROVAL'],'users'=>$n,'new_active_users'=>$active,'attempts'=>$attempts,'audit_events'=>$audit,'mocked_identity_passes'=>$bad,'production_connections'=>0]).PHP_EOL;exit($ok?0:1);
