<?php
declare(strict_types=1);
/** PREPARED ONLY. Future controller-operated issuance after artifact/custody
 * approval. No public endpoint, SDK, mail, DB, settings or activation operation.
 * Never print the bearer value. Its private parent must already be approved.
 */
if(PHP_SAPI!=='cli'||count($argv)!==5)exit(2);
require_once __DIR__.'/../backend/services/kyc/RegistrationTrialParticipant.php';
try{
    $raw=RegistrationRuntimeConfiguration::privateBytes($argv[1],16384);
    if(!preg_match('/^[a-f0-9]{64}$/D',$argv[2])||!hash_equals($argv[2],hash('sha256',$raw)))throw new RuntimeException();
    $c=json_decode($raw,true,20,JSON_THROW_ON_ERROR);$a=RegistrationRuntimeConfiguration::inspect($c);
    if(!preg_match('/^[a-f0-9]{64}$/D',$argv[3])||!ctype_digit($argv[4]))throw new RuntimeException();
    $dir=$c['private_root'].DIRECTORY_SEPARATOR.'participant-grants';$real=realpath($dir);
    if(!$real||is_link($dir)||str_contains(strtolower(str_replace('\\','/',$real)),'/htdocs/')
        ||(PHP_OS_FAMILY!=='Windows'&&(fileperms($real)&0077)!==0))throw new RuntimeException();
    $key=RegistrationRuntimeConfiguration::privateBytes($c['trial_grant_key_file']??'',32);
    $grant=RegistrationTrialParticipant::issue($argv[3],$key,$a,(int)$argv[4],time());
    $file=$real.DIRECTORY_SEPARATOR.bin2hex(random_bytes(16)).'.grant';$f=fopen($file,'xb');if(!$f)throw new RuntimeException();
    try{
        if(PHP_OS_FAMILY!=='Windows'&&!chmod($file,0600))throw new RuntimeException();
        if(fwrite($f,$grant)!==strlen($grant)||!fflush($f)||(function_exists('fsync')&&!fsync($f)))throw new RuntimeException();
    }finally{fclose($f);unset($key,$grant);}
    echo json_encode(['status'=>'TRIAL_GRANT_SAVED_NOT_EXECUTED','private_file'=>$file,
        'sha256'=>hash_file('sha256',$file),'bearer_disclosed'=>false,'provider_calls'=>0,'database_connections'=>0,
        'windows_acl'=>'REQUIRES_PRIOR_CONTROLLER_CUSTODY_REVIEW','production_activation'=>false]),PHP_EOL;
}catch(Throwable){echo '{"status":"STOP_PRESERVE_ANY_PARTIAL_FILE_NO_RETRY","bearer_disclosed":false}',PHP_EOL;exit(78);}
