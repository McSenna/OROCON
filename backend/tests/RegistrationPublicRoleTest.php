<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==[]) { exit(2); }
if (($argv[1]??'')==='--attempt') {
    require_once __DIR__.'/../controllers/AuthController.php';
    $_SERVER['REQUEST_METHOD']='POST';
    $_POST=['role'=>json_decode(base64_decode($argv[2]),true),'first_name'=>'Synthetic','last_name'=>'Applicant',
        'email'=>'applicant@synthetic.invalid','password'=>'synthetic-password','phone_number'=>'09000000000'];
    AuthController::register(); exit(3);
}
$checks=0;
foreach(['admin','official','Resident',' resident ',['admin'],true,1] as $role){
    $cmd=[PHP_BINARY,'-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=mbstring',
        '-d','display_errors=0','-d','disable_functions=mail,fsockopen,pfsockopen,stream_socket_client,curl_exec',
        __FILE__,'--attempt',base64_encode(json_encode($role,JSON_THROW_ON_ERROR))];
    $p=proc_open($cmd,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($p))throw new RuntimeException('Cannot run role regression.');
    fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);
    fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($p);
    $response=json_decode($out,true);
    if($code!==0 || ($response['message']??'')!=='Public registration accepts resident accounts only.'
        || ($response['success']??true)!==false || $err!=='')throw new RuntimeException('FAIL: public role rejected before database and provider access');
    $checks++;
}
echo "$checks actual-controller role escalation checks passed; no database drivers.\n";
