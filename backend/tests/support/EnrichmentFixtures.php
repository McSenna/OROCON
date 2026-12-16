<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
function oc06User(PDO $pdo,string $role='resident',string $status='verified'): int
{
    $s=$pdo->prepare('INSERT INTO users (name,email,password,phone_number,role,verification_status) VALUES (:name,:email,:password,:phone,:role,:status)');
    $s->execute(['name'=>'OC06 Synthetic','email'=>'oc06-' . bin2hex(random_bytes(12)) . '@example.invalid',
        'password'=>password_hash(bin2hex(random_bytes(32)),PASSWORD_DEFAULT),'phone'=>'09000000000','role'=>$role,'status'=>$status]);
    return (int)$pdo->lastInsertId();
}
function oc06Proposal(PDO $pdo,int $admin,?string $address=null,bool $nameOnly=false): array
{
    $user=oc06User($pdo);
    $pdo->prepare("INSERT INTO residents (user_id,first_name,last_name,record_source,masterlist_status,verification_status,address) VALUES (:user,'OC06','Synthetic','admin_entry','active',:status,:address)")->execute(['user'=>$user,'address'=>$address,'status'=>$nameOnly?'pending':'verified']);
    $resident=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO face_verification_logs (user_id,verification_status,masterlist_match_status,matched_resident_id) VALUES (:user,:status,'possible_match',:resident)")->execute(['user'=>$user,'resident'=>$resident,'status'=>$nameOnly?'auto_approved':'manually_approved']);
    $log=(int)$pdo->lastInsertId();
    ResidentEnrichmentService::enrichFromSnapshot($pdo,$resident,['address'=>'Synthetic proposed address'],[
        'user_id'=>$user,'verification_log_id'=>$log,'admin_id'=>$nameOnly?null:$admin,'approval_method'=>$nameOnly?'automatic':'manual','mode'=>'propose']);
    $s=$pdo->prepare('SELECT id FROM resident_field_history WHERE resident_id=:id AND field_name=:field');
    $s->execute(['id'=>$resident,'field'=>'address']);
    return ['user'=>$user,'resident'=>$resident,'log'=>$log,'history'=>(int)$s->fetchColumn()];
}
