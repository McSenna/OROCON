<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==[]) { exit(2); }
require_once __DIR__.'/../staging/LinuxAcceptanceBootstrap.php';

// Execute only actual boundary prefixes, with inert environment symbols and a
// fallback sentinel. Never evaluate a PDO/provider/local-config fallback body.
$checks=0;
$check=static function(bool $ok,string $label) use (&$checks): void {
    ++$checks; if (!$ok) { throw new RuntimeException('FAIL: '.$label); }
};
$boundary=static function(string $file,string $signature,string $marker): string {
    $source=file_get_contents($file);
    $start=is_string($source)?strpos($source,$signature):false;
    $open=$start===false?false:strpos($source,'{',$start+strlen($signature));
    $end=$open===false?false:strpos($source,$marker,$open);
    if ($open===false || $end===false) { throw new RuntimeException('Reviewed boundary markers changed.'); }
    $prefix=substr($source,$open+1,$end-$open-1);
    $known="require_once __DIR__.'/../staging/LinuxAcceptanceBootstrap.php';";
    if (substr_count($prefix,$known)>1) { throw new RuntimeException('Duplicate boundary import.'); }
    $prefix=str_replace($known,'',$prefix); // Already imported declarations above.
    foreach (token_get_all('<?php '.$prefix) as $token) {
        if (is_array($token) && in_array($token[0],[T_REQUIRE,T_REQUIRE_ONCE,T_INCLUDE,T_INCLUDE_ONCE,T_EVAL,T_EXIT],true)) {
            throw new RuntimeException('Unreviewed boundary import or execution.');
        }
    }
    return $prefix;
};
$definitions=[
    ['database','PDO',__DIR__.'/../config/database.php','function getDatabase(): PDO','// Stage 2D dispatch'],
    ['uploads','string',__DIR__.'/../helpers/paths.php','function oroconnect_uploads_root(): string',"    if (in_array(strtolower(trim((string)getenv('OROCONNECT_ENV')))"],
    ['mailConfig','array',__DIR__.'/../helpers/NotificationConfig.php','public static function mail(): array',"        if (defined('OROCONNECT_STAGING_ACTIVE')"],
    ['smsConfig','array',__DIR__.'/../helpers/NotificationConfig.php','public static function sms(): array',"        if (defined('OROCONNECT_STAGING_ACTIVE')"],
    ['mailSend','bool',__DIR__.'/../services/MailService.php',"    public static function send(","        if ((defined('OROCONNECT_STAGING_ACTIVE')"],
    ['smsSend','bool',__DIR__.'/../services/SMSService.php',"    public static function send(","        if ((defined('OROCONNECT_STAGING_ACTIVE')"],
];
$program='namespace LinuxBoundaryProbe; use \\LinuxAcceptanceBootstrap; use \\PDO; use \\RuntimeException; use \\LogicException;';
// Correct one PHP namespace separator after assembling the quoted source.
$program=str_replace('\\\\','\\',$program);
$program.='function getenv(string $key): mixed { return $GLOBALS["linuxProbeEnv"][$key]??false; }';
$program.='function defined(string $key): bool { return array_key_exists($key,$GLOBALS["linuxProbeConstants"]); }';
foreach ($definitions as [$name,$return,$file,$signature,$marker]) {
    $arguments=in_array($name,['mailSend','smsSend'],true)?'string $to="resident@synthetic.invalid",string $subject="Synthetic",string $body="123456"':'';
    // SMS method prefix uses $phone and $message names; define supplied strings.
    $sms=$name==='smsSend'?'$phone=$to;$message=$body;':'';
    $program.='function '.$name.'('.$arguments.'): '.$return.' {'.$sms.$boundary($file,$signature,$marker).' throw new LogicException("Fallback sentinel."); }';
}
eval($program);
unset($program);
$invoke=static fn(string $name): mixed=>call_user_func('LinuxBoundaryProbe\\'.$name);
$GLOBALS['linuxProbeEnv']=[]; $GLOBALS['linuxProbeConstants']=[]; $sentinelReached=false;
try { $invoke('database'); } catch (LogicException $e) { $sentinelReached=$e->getMessage()==='Fallback sentinel.'; }
$check($sentinelReached,'reviewed probe invokes the actual database boundary prefix safely');
foreach (['linux-acceptance-v1','forged','0',' ','production'] as $selection) {
    $GLOBALS['linuxProbeEnv']=['OROCONNECT_LINUX_ACCEPTANCE_PROFILE'=>$selection,'OROCONNECT_ENV'=>'production'];
    $GLOBALS['linuxProbeConstants']=[];
    foreach ($definitions as [$name]) {
        try { $result=$invoke($name); $ok=in_array($name,['mailSend','smsSend'],true) && $result===false; }
        catch (RuntimeException $e) { $ok=str_contains($e->getMessage(),'Linux acceptance'); }
        catch (Throwable) { $ok=false; }
        $check($ok,'Linux selection denied before '.$name.' fallback');
    }
}
foreach ([true,false] as $claim) {
    $GLOBALS['linuxProbeEnv']=[];
    $GLOBALS['linuxProbeConstants']=['OROCONNECT_LINUX_ACCEPTANCE_ACTIVE'=>$claim];
    foreach ($definitions as [$name]) {
        try { $result=$invoke($name); $ok=in_array($name,['mailSend','smsSend'],true) && $result===false; }
        catch (RuntimeException $e) { $ok=str_contains($e->getMessage(),'Linux acceptance'); }
        catch (Throwable) { $ok=false; }
        $check($ok,'even a false declared Linux activation claim cannot reach '.$name.' fallback');
    }
}
foreach ([false,''] as $absent) {
    $GLOBALS['linuxProbeEnv']=['OROCONNECT_LINUX_ACCEPTANCE_PROFILE'=>$absent]; $GLOBALS['linuxProbeConstants']=[];
    foreach ($definitions as [$name]) {
        $reached=false;
        try { $invoke($name); } catch (LogicException $e) { $reached=$e->getMessage()==='Fallback sentinel.'; }
        $check($reached,'without Linux selection existing '.$name.' branch remains reachable but unexecuted');
    }
}
echo "PASS: $checks Linux boundary checks; fallback bodies never executed.\n";
