<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit('Forbidden.');}

$checks=0;
$check=static function(bool $ok,string $label)use(&$checks):void{
    if(!$ok)throw new RuntimeException('FAIL: '.$label);
    $checks++;
};
$providerPath=__DIR__.'/../staging/WindowsDpapiSecretProvider.php';
$helperPath=__DIR__.'/../staging/Read-StagingDbSecret.ps1';
$bootstrapPath=__DIR__.'/../staging/StagingBootstrap.php';
$templatePath=__DIR__.'/../staging/staging.config.example.php';
$mailPath=__DIR__.'/../services/MailService.php';
$smsPath=__DIR__.'/../services/SMSService.php';

$check(is_file($providerPath),'DPAPI credential provider source exists');
$check(is_file($helperPath),'DPAPI decryption helper source exists');

if(is_file($providerPath) && is_file($helperPath)){
    require_once $providerPath;
    require_once $bootstrapPath;

    if (getenv('OROCONNECT_STAGE2D_DPAPI_TEST_IDENTITY') === '1') {
        $synthetic=rtrim(strtr(base64_encode(random_bytes(32)),'+/','-_'),'=');
        $tempRoot=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oroconnect-stage2d-'.bin2hex(random_bytes(8));
        if(!mkdir($tempRoot,0700))throw new RuntimeException('FAIL: temporary test fixture could not be created');
        $secretFile=$tempRoot.DIRECTORY_SEPARATOR.'secret.dpapi';
        $fixtureScript=__DIR__.'/support/Create-DpapiTestFixture.ps1';
        $fixtureSource=(string)file_get_contents($fixtureScript);
        $quotedFixturePath="'".str_replace("'","''",$secretFile)."'";
        $command=['powershell.exe','-NoLogo','-NoProfile','-NonInteractive','-Command','& {'.PHP_EOL.$fixtureSource.PHP_EOL.'} '.$quotedFixturePath];
        $pipes=[];
        $process=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
        if(!is_resource($process))throw new RuntimeException('FAIL: synthetic DPAPI fixture process failed to start');
        fwrite($pipes[0],$synthetic);
        fclose($pipes[0]);
        try {
            $fixtureOutput=stream_get_contents($pipes[1]);
            stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $fixtureExit=proc_close($process);
            $fixtureStatus=trim((string)$fixtureOutput);
            $fixtureStatus=$fixtureStatus==='OK'?'OK':($fixtureStatus==='DPAPI_UNAVAILABLE'?'DPAPI_UNAVAILABLE':'OTHER');
            $check(($fixtureExit===0 && $fixtureStatus==='OK')
                || ($fixtureExit===1 && $fixtureStatus==='DPAPI_UNAVAILABLE'),
                'synthetic DPAPI fixture status '.$fixtureStatus.' exit '.$fixtureExit);

            if($fixtureExit===0){
                $decrypted=WindowsDpapiSecretProvider::read($secretFile);
                $check(hash_equals($synthetic,$decrypted),'DPAPI provider decrypts only to in-memory synthetic credential');
                if(function_exists('sodium_memzero'))sodium_memzero($decrypted);
            } else {
                echo "SKIP: successful DPAPI round-trip; test identity CurrentUser DPAPI is unavailable.\n";
            }

            $invalidFile=$tempRoot.DIRECTORY_SEPARATOR.'invalid.dpapi';
            file_put_contents($invalidFile,'not-a-dpapi-blob');
            try{WindowsDpapiSecretProvider::read($invalidFile);$check(false,'rejects invalid protected credential');}
            catch(RuntimeException $e){$check($e->getMessage()==='Staging credential unavailable.','provider returns generic decryption failure');}
            try{WindowsDpapiSecretProvider::read($tempRoot.DIRECTORY_SEPARATOR.'missing.dpapi');$check(false,'rejects missing credential file');}
            catch(RuntimeException $e){$check($e->getMessage()==='Staging credential unavailable.','provider returns generic missing-file failure');}
        } finally {
            foreach(glob($tempRoot.DIRECTORY_SEPARATOR.'*')?:[] as $path)if(is_file($path))unlink($path);
            rmdir($tempRoot);
        }
    } else {
        echo "SKIP: DPAPI round-trip; set OROCONNECT_STAGE2D_DPAPI_TEST_IDENTITY=1 only in the isolated test identity with a loaded profile.\n";
    }
}

$template=(string)file_get_contents($templatePath);
$check(str_contains($template,"'db_secret_file'") && !str_contains($template,"'db_pass'"),
    'template references protected credential file and contains no plaintext password field');
$bootstrap=(string)file_get_contents($bootstrapPath);
$check(str_contains($bootstrap,'WindowsDpapiSecretProvider::read')
    && str_contains($bootstrap,'StagingPdoProvider::connect($config,$secret)')
    && !str_contains($bootstrap,"'OROCONNECT_TEST_DB_PASS'=>\$secret")
    && !str_contains($bootstrap,"require_once __DIR__.'/../config/database.php'"),
    'bootstrap passes DPAPI credential directly to staging PDO without env or shared connector handoff');
$check(StagingBootstrap::SECRET_FILE==='C:/xampp/oroconnect-staging/config/staging-db-secret.dpapi',
    'bootstrap pins the protected credential file to the staging config root');

$mail=(string)file_get_contents($mailPath);
$sms=(string)file_get_contents($smsPath);
require_once __DIR__.'/../staging/StagingNotificationAdapters.php';
require_once $mailPath;
require_once $smsPath;
putenv('OROCONNECT_STAGING_PROFILE=staging-v1');
$check(MailService::send('resident@synthetic.test','Synthetic test','Synthetic body')===false,
    'mail service fails closed through inert adapter before mail transport when staging is selected');
$check(SMSService::send('STAGING-SMS-RESIDENT-1','Synthetic test')===false,
    'SMS service fails closed through inert adapter before provider transport when staging is selected');
putenv('OROCONNECT_STAGING_PROFILE');

echo 'PASS: '.$checks.' synthetic-only staging credential-provider checks'.PHP_EOL;
