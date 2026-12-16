<?php
declare(strict_types=1);
require_once __DIR__.'/../Profile.php';$db=Module01AProfile::db();$db->exec('SET SESSION innodb_lock_wait_timeout=3');$id=$argv[1]??'';if(!preg_match('/^[1-9][0-9]*$/D',$id))exit(2);
try{$q=$db->prepare("UPDATE users SET verification_status='verified' WHERE id=?");$q->execute([$id]);echo 'ACTIVATION_UNEXPECTED';exit(1);}catch(PDOException $e){if(!str_contains($e->getMessage(),'MODULE01A_ACTIVATION_FORBIDDEN'))exit(2);echo 'ACTIVATION_DENIED';}
