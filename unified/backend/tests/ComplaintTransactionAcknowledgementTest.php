<?php
/** Guarded synthetic DB + real multipart regression for uncertain transaction outcomes. */
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/support/FunctionalCgiClient.php';
require_once __DIR__ . '/support/EnrichmentFixtures.php';
require_once __DIR__ . '/support/SyntheticIdentityImage.php';
require_once __DIR__ . '/../services/ComplaintEvidenceService.php';
$pdo=oc05FunctionalDatabase(); $config=oroconnect_func_load_config(); $root=realpath($config['upload_root']);
$client=new FunctionalCgiClient(); $users=[]; $references=[]; $checks=0; $failed=0;
$check=static function(bool $ok,string $label) use(&$checks,&$failed): void { ++$checks; if (!$ok) ++$failed; echo ($ok?'PASS: ':'FAIL: ') . $label . PHP_EOL; };
$prior=ComplaintEvidenceService::store(['bytes'=>syntheticIdentityPng(),'extension'=>'png']);
$priorPath=ComplaintEvidenceService::resolve($prior->reference)['path']; $priorDigest=hash_file('sha256',$priorPath);
try {
    foreach (['success','begin_false','commit_false','commit_lost','rollback_ok','rollback_false','rollback_throw','rollback_committed_throw'] as $mode) {
        $actor=oc06User($pdo); $users[]=$actor;
        $boundary='Phase5h' . bin2hex(random_bytes(12)); $body='';
        foreach (['user_id'=>$actor,'category'=>'Noise','complaint_text'=>'Phase5H synthetic transaction ' . $mode] as $key=>$value) $body.="--$boundary\r\nContent-Disposition: form-data; name=\"$key\"\r\n\r\n$value\r\n";
        $body.="--$boundary\r\nContent-Disposition: form-data; name=\"image\"; filename=\"synthetic.png\"\r\nContent-Type: image/png\r\n\r\n" . syntheticIdentityPng() . "\r\n--$boundary--\r\n";
        $entry=__DIR__ . '/support/ComplaintTransactionFaultEntry.php';
        $env=array_merge(getenv(),['REDIRECT_STATUS'=>'200','REQUEST_METHOD'=>'POST','SCRIPT_FILENAME'=>$entry,'SCRIPT_NAME'=>'/synthetic-complaint-transaction',
            'CONTENT_TYPE'=>'multipart/form-data; boundary=' . $boundary,'CONTENT_LENGTH'=>(string)strlen($body),'REMOTE_ADDR'=>'phase5h-' . bin2hex(random_bytes(12)),
            'OROCONNECT_ENV'=>'testing','OROCONNECT_COMPLAINT_TRANSACTION_FAULT'=>$mode]);
        $cmd=[dirname(PHP_BINARY) . '/php-cgi.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql','-d','extension=mbstring','-d','extension=fileinfo',
            '-d','allow_url_fopen=0','-d','disable_functions=stream_socket_client,fsockopen,pfsockopen,mail,curl_exec','-d','display_errors=0','-f',$entry];
        $process=proc_open($cmd,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env,['bypass_shell'=>true]);
        if (!is_resource($process)) throw new RuntimeException('Synthetic CGI unavailable.');
        fwrite($pipes[0],$body); fclose($pipes[0]); $response=$client->finish([$process,$pipes]); $r=$response['json'];
        if ($response['status']!==200 || !is_array($r)) throw new RuntimeException('Synthetic fault harness rejected.');
        if (is_string($r['reference'])) $references[]=$r['reference'];
        $check($r['fault']===($mode!=='success'),'intended fault reached: ' . $mode);
        $check($r['success']===($mode==='success'),'success requires confirmed commit: ' . $mode);
        if ($mode==='begin_false') $check(!$r['row_visible'] && $r['reference']===null && !$r['transaction_open'],'failed begin cannot perform complaint work');
        elseif (in_array($mode,['rollback_ok','commit_false'],true)) $check(!$r['file_exists'] && !$r['row_visible'] && !$r['transaction_open'],'confirmed rollback discards only new evidence: ' . $mode);
        else $check($r['file_exists'],'committed or uncertain outcome preserves evidence: ' . $mode);
        $s=$pdo->prepare('SELECT image FROM complaints WHERE user_id=?'); $s->execute([$actor]); $committed=$s->fetchColumn();
        $expectedCommitted=in_array($mode,['success','commit_lost','rollback_committed_throw'],true);
        $check(is_string($committed)===$expectedCommitted,'independent connection confirms final row outcome: ' . $mode);
        if (is_string($committed)) $check($r['file_exists'],'durable reference retains its image: ' . $mode);
        $check(is_file($priorPath) && hash_file('sha256',$priorPath)===$priorDigest,'historical unrelated evidence preserved: ' . $mode);
    }
} finally {
    foreach ($users as $actor) {
        $pdo->prepare('DELETE FROM complaints WHERE user_id=?')->execute([$actor]);
        $pdo->prepare('DELETE FROM admin_action_audit_logs WHERE actor_user_id=? OR target_user_id=?')->execute([$actor,$actor]);
        $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$actor]);
    }
    foreach ($references as $ref) {
        if (!preg_match('#\Acomplaint_evidence/[a-f0-9]{64}\.png\z#D',$ref)) throw new RuntimeException('Synthetic cleanup reference refused.');
        $path=$root . DIRECTORY_SEPARATOR . str_replace('/',DIRECTORY_SEPARATOR,$ref);
        if (is_file($path) && !is_link($path) && dirname(realpath($path))===$root . DIRECTORY_SEPARATOR . 'complaint_evidence') unlink($path);
    }
    $prior->discard(); $client->cleanup();
}
echo "$checks complaint transaction acknowledgement checks; $failed failed.\n";
exit($failed===0?0:1);
