<?php
declare(strict_types=1);
require_once __DIR__.'/../services/RegistrationMailAcceptance.php';
$db=new PDO('sqlite::memory:');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$db->sqliteCreateFunction('SHA2',static fn(string $v,int $bits):string=>$bits===256?hash('sha256',$v):throw new RuntimeException());
$db->exec('CREATE TABLE users(email TEXT NOT NULL,role TEXT NOT NULL)');$q=$db->prepare('INSERT INTO users VALUES(?,?)');$checks=0;
foreach([['admin@fixture.invalid','admin'],['resident@fixture.invalid','resident']]as $row)$q->execute($row);
$pin=hash('sha256','approved@example.invalid');
foreach([null,$pin]as $p){if(RegistrationMailAcceptance::foreignUserCount($db,$p)!==0)throw new RuntimeException();$checks++;}
foreach([['approved@example.invalid','resident',0],['APPROVED@example.invalid','resident',0],['approved@example.invalid','admin',1],['other@example.invalid','resident',1],['admin@fixture.invalid','cashier',1]]as [$email,$role,$foreign]){
 $db->beginTransaction();$q->execute([$email,$role]);if(RegistrationMailAcceptance::foreignUserCount($db,$pin)!==$foreign)throw new RuntimeException();$checks++;
 if(RegistrationMailAcceptance::foreignUserCount($db,null)!==1)throw new RuntimeException();$checks++;$db->rollBack();
}
echo json_encode(['status'=>'PASS','checks'=>$checks,'database'=>'in-memory-sqlite-only','network_calls'=>0,'production_changed'=>false]),PHP_EOL;
