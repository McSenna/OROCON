<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||count($argv)!==3||!in_array($argv[2],['test','race-a','race-b','after'],true))exit(2);
try{
    $file=realpath($argv[1]);$root=$file?realpath(dirname($file)):false;
    if(!$root||is_link($argv[1])||basename($file)!=='connection.json'||!str_contains(str_replace('\\','/',$root),'/unified/.test-infrastructure/documents-'))throw new RuntimeException('PRIVATE_NATIVE_TEST_CONFIG_REQUIRED');
    $c=json_decode(file_get_contents($file),true,16,JSON_THROW_ON_ERROR);
    if($c['host']!=='127.0.0.1'||$c['port']!==33963||!preg_match('/^oroconnect_defense2_unified_[a-f0-9]{16}$/D',$c['database'])
        ||$c['user']!=='oro_unified_test'||strlen($c['password'])!==64||realpath($c['datadir'])!==realpath($root.'/data'))throw new RuntimeException('NATIVE_TEST_ISOLATION_REQUIRED');
    $db=new PDO('mysql:host=127.0.0.1;port=33963;dbname='.$c['database'].';charset=utf8mb4',$c['user'],$c['password'],
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_TIMEOUT=>3,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false]);
    $live=$db->query('SELECT DATABASE() AS db,@@port AS port,@@datadir AS datadir,CURRENT_USER() AS account,@@foreign_key_checks AS fk,@@check_constraint_checks AS ck,@@sql_mode AS mode')->fetch(PDO::FETCH_ASSOC);
    if($live['db']!==$c['database']||(int)$live['port']!==33963||realpath($live['datadir'])!==realpath($c['datadir'])
        ||$live['account']!=='oro_unified_test@127.0.0.1'||(int)$live['fk']!==1||(int)$live['ck']!==1||!str_contains($live['mode'],'STRICT_ALL_TABLES'))throw new RuntimeException('NATIVE_LIVE_DATABASE_IDENTITY_MISMATCH');
    $db->exec("SET time_zone='+00:00'");$db->exec('SET innodb_lock_wait_timeout=5');
    if($argv[2]==='test'){
        define('UNIFIED_NATIVE_TEST_ACTIVE',true);$GLOBALS['unified_native_db']=$db;
        require __DIR__.'/unified-workflows.php';
        request($db,$s,15,'Barangay Certification');
        $constraints=0;
        foreach(["INSERT INTO document_request_fees(request_id,fee_version_id,amount_centavos,currency,created_at) VALUES(99999,NULL,NULL,'PHP',UTC_TIMESTAMP())",
            "INSERT INTO document_fee_versions(id,document_type,amount_centavos,currency,policy_ref,actor_id,operation_key,payload_sha256,created_at) VALUES(REPEAT('0',32),'Barangay Certification',-1,'PHP','SYNTHETIC',1,REPEAT('0',64),REPEAT('0',64),UTC_TIMESTAMP())"]as $sql){
            $denied=false;try{$db->exec($sql);}catch(PDOException){$denied=true;}if(!$denied)throw new RuntimeException('NATIVE_CONSTRAINT_NOT_ENFORCED');$constraints++;
        }
        echo json_encode(['status'=>'PASS','native_constraints'=>$constraints,'race_request_prepared'=>true]),PHP_EOL;exit;
    }
    require_once __DIR__.'/../services/DocumentFinanceService.php';
    if($argv[2]==='after'){
        $r=$db->query('SELECT COUNT(*) FROM document_receipts WHERE request_id=15')->fetchColumn();
        $u=$db->query('SELECT COUNT(*) FROM users')->fetchColumn();
        if((int)$r!==1||(int)$u!==6)throw new RuntimeException('NATIVE_CONCURRENT_RESULT_INVALID');
        echo json_encode(['status'=>'PASS','race_receipts'=>(int)$r,'unchanged_users'=>(int)$u,'pending_users'=>(int)$db->query("SELECT COUNT(*) FROM users WHERE verification_status='pending'")->fetchColumn()]),PHP_EOL;exit;
    }
    final class NativeFictionalLedger implements DocumentFinanceAuthority {
        public function permits(int $actor,string $capability):bool{return in_array($actor,[1,5],true)&&$capability==='receipts.issue';}
        public function policy(string $reference,string $capability):bool{return false;}
        public function payment(string $reference):?array{return $reference==='SYNTHETIC-race-payment'?['reference'=>$reference,'kind'=>'payment','request_id'=>15,'owner_user_id'=>2,'resident_id'=>1,'amount_centavos'=>15000,'currency'=>'PHP','state'=>'settled','receipt_id'=>null,'evidence_sha256'=>hash('sha256','SYNTHETIC NOT REAL PAYMENT')]:null;}
    }
    try{$r=(new DocumentFinanceService($db,new NativeFictionalLedger()))->issueReceipt($argv[2]==='race-a'?1:5,15,'SYNTHETIC-race-payment','operation-native-'.$argv[2]);echo json_encode(['status'=>'CREATED','receipt_id'=>$r['id']]),PHP_EOL;}
    catch(DocumentWorkflowException $e){if($e->httpStatus!==409)throw $e;echo '{"status":"CONFLICT_NO_DUPLICATE"}',PHP_EOL;}
}catch(Throwable $e){fwrite(STDERR,json_encode(['status'=>'FAIL_PRESERVE_STATE','error_type'=>get_class($e)]).PHP_EOL);exit(1);}
