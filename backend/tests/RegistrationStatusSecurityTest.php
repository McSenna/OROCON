<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/support/FunctionalCgiClient.php';
$pdo=oc05FunctionalDatabase(); $client=new FunctionalCgiClient(); $users=[]; $emails=[]; $checks=0;
$check=static function(bool $ok,string $label) use (&$checks): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
    $checks++; echo 'PASS: ' . $label . PHP_EOL;
};
$password=bin2hex(random_bytes(24));
try {
    foreach (['pending','rejected','suspended','unverified','verified'] as $status) {
        $email='oc07-' . $status . '-' . bin2hex(random_bytes(8)) . '@example.invalid'; $emails[]=$email;
        $s=$pdo->prepare('INSERT INTO users (name,email,password,phone_number,role,verification_status,verification_notes) VALUES (:name,:email,:password,:phone,:role,:status,:notes)');
        $s->execute(['name'=>'OC07 Synthetic','email'=>$email,'password'=>password_hash($password,PASSWORD_DEFAULT),'phone'=>'09000000000',
            'role'=>'resident','status'=>$status,'notes'=>'INTERNAL REVIEW DETAILS MUST REMAIN PRIVATE']);
        $id=(int)$pdo->lastInsertId(); $users[$status]=['id'=>$id,'email'=>$email];
    }
    $check(in_array($client->call('registration/status')['status'],[401,403],true),'anonymous applicant status access denied');
    $login=$client->call('login','POST',['email'=>$users['pending']['email'],'password'=>$password]);
    $check($login['status']===403 && ($login['json']['data']['status_only']??false)===true && $login['session']!=='','valid pending credentials create status-only session');
    $cookie=$login['session'];
    $view=$client->call('registration/status','GET',[],$cookie);
    $check($view['status']===200 && ($view['json']['data']['registration_status']??'')==='pending','pending applicant can read current own status');
    $check(!isset($view['json']['data']['user']) && !str_contains(json_encode($view['json']),'INTERNAL REVIEW DETAILS'),'status response omits normal user authority and internal notes');
    $check(($view['json']['data']['can_resubmit']??null)===false,'status flow does not invent self-resubmission policy');
    $check($client->call('registration/status?user_id=' . $users['rejected']['id'],'GET',[],$cookie)['status']===403,'cross-account status scope denied');
    $check($client->call('me','GET',[],$cookie)['status']===401,'status capability is not a normal login session');
    foreach (['document/create','appointment/create','complaint/create','profile/change-password','face/verify','admin/enrichment/approve'] as $route) {
        $response=$client->call($route,'POST',['user_id'=>$users['pending']['id'],'history_id'=>1,'reason'=>'Synthetic',
            'document_type'=>'Barangay Clearance','purpose'=>'Synthetic security check','date'=>'2030-01-08',
            'appointment_time'=>'09:00:00','category'=>'Other','description'=>'Synthetic complaint'], $cookie);
        $check(in_array($response['status'],[401,403],true),'status-only session denied restricted route ' . $route . ' (HTTP ' . $response['status'] . ')');
    }
    foreach (['rejected','suspended','unverified'] as $status) {
        $login=$client->call('login','POST',['email'=>$users[$status]['email'],'password'=>$password]);
        $view=$client->call('registration/status','GET',[],$login['session']);
        $check($login['status']===403 && $view['status']===200 && $view['json']['data']['registration_status']===$status,$status . ' applicant receives status access only');
    }
    $wrong=$client->call('login','POST',['email'=>$users['pending']['email'],'password'=>'incorrect-synthetic-password']);
    $check(!($wrong['json']['data']['status_only']??false) && $wrong['session']==='','incorrect credentials cannot create status capability');
    $expired=$client->session(['registration_status_user_id'=>$users['pending']['id'],'registration_status_issued_at'=>time()-1801]);
    $check($client->call('registration/status','GET',[],$expired)['status']===401,'expired applicant status session rejected');
    $pdo->exec("UPDATE users SET verification_status='verified' WHERE id=" . $users['pending']['id']);
    $view=$client->call('registration/status','GET',[],$cookie);
    $check($view['json']['data']['registration_status']==='verified' && $client->call('me','GET',[],$cookie)['status']===401,'approval refresh never upgrades status-only capability');
    $normal=$client->call('login','POST',['email'=>$users['pending']['email'],'password'=>$password]);
    $check($normal['status']===200 && isset($normal['json']['data']['user']) && $client->call('me','GET',[],$normal['session'])['status']===200,'approved applicant signs in normally with fresh credentials');
    $pdo->exec("UPDATE users SET verification_status='rejected' WHERE id=" . $users['pending']['id']);
    $check($client->call('me','GET',[],$normal['session'])['status']===401,'existing normal session loses authority after rejection');
    $check($client->call('complaint/create','POST',['user_id'=>$users['pending']['id']],$normal['session'])['status']===401,'rejected live session cannot use session-only resident service');
    $client->call('logout','POST',[],$cookie);
    $check($client->call('registration/status','GET',[],$cookie)['status']===401,'logout removes status capability');
} finally {
    foreach ($users as $u) { $pdo->prepare('DELETE FROM users WHERE id=:id')->execute(['id'=>$u['id']]); }
    foreach ($emails as $email) { $pdo->prepare("DELETE FROM rate_limit_events WHERE scope='auth_login' AND subject_key=:email")->execute(['email'=>$email]); }
    $client->cleanup();
}
echo "$checks applicant status security checks passed.\n";
