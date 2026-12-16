<?php
declare(strict_types=1);
require_once __DIR__.'/support/FunctionalCgiClient.php';
require_once __DIR__.'/support/EnrichmentFixtures.php';
$pdo=oc05FunctionalDatabase();$client=new FunctionalCgiClient();$users=[];$checks=0;$failed=false;
$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException('FAIL: '.$label);$checks++;};
try{
    foreach(['update','commit_before','commit_lost']as$fault){
        $id=oc06User($pdo);$users[]=$id;$current=bin2hex(random_bytes(20));$next=bin2hex(random_bytes(20));
        $pdo->prepare('UPDATE users SET password=? WHERE id=?')->execute([password_hash($current,PASSWORD_DEFAULT),$id]);
        $caller=$client->session(['user_id'=>$id]);$other=$client->session(['user_id'=>$id]);
        $r=$client->passwordFault(['current_password'=>$current,'new_password'=>$next],$caller,$fault);
        $check($r['status']===503 && !$r['json']['success'],'failed acknowledgement never reports successful replacement');
        $state=$pdo->query('SELECT password,auth_version FROM users WHERE id='.(int)$id)->fetch(PDO::FETCH_ASSOC);
        $committed=$fault==='commit_lost';
        $check((string)$state['auth_version']===($committed?'1':'0') && password_verify($committed?$next:$current,$state['password']),'actual credential hash and version commit or roll back together');
        $check($client->call('me','GET',[],$other)['status']===($committed?401:200),'other-device authority follows durable commit state');
        $check($client->call('me','GET',[],$caller)['status']===($fault==='update'?200:401),'uncertain caller is cleared while known rejection preserves valid session');
    }
    echo "$checks credential-version commit-failure checks passed.\n";
}catch(Throwable $e){fwrite(STDERR,str_starts_with($e->getMessage(),'FAIL:')?$e->getMessage()."\n":"Credential-version failure test failed; diagnostics suppressed.\n");$failed=true;}
finally{foreach($users as$id){$pdo->prepare("DELETE FROM rate_limit_events WHERE scope='password_change' AND subject_key=?")->execute([(string)$id]);$pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);}$client->cleanup();}
exit($failed?1:0);
