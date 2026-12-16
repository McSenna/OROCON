<?php
declare(strict_types=1);
namespace CEngineContract {
    function realpath(string $p):string|false{return $p==='/synthetic/fixed-tesseract'?$p:false;}
    function is_file(string $p):bool{return true;}
    function is_link(string $p):bool{return false;}
    function is_executable(string $p):bool{return true;}
    function microtime(bool $float=false):float{return 100;}
    final class TesseractProcess {
        public static array $queue=[];public static array $calls=[];
        public static function run(string $binary,string $image,bool $fallback,float $deadline):array {
            self::$calls[]=[$binary,$image,$fallback,$deadline];$r=array_shift(self::$queue);
            if($r instanceof \Throwable)throw $r;if(!is_array($r))throw new \LogicException('NO_UNEXPECTED_RETRY');return $r;
        }
    }
}
namespace {
    if(PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==[] || function_exists('proc_open'))exit(2);
    require_once __DIR__.'/../services/RegistrationIntakeOcrEngine.php';
    $source=file_get_contents(__DIR__.'/../services/RegistrationIntakeOcrEngine.php');
    eval('namespace CEngineContract; use RegistrationIntakeOcrEngine; use RegistrationOrientationAwareOcrEngine; use OCRRuntimeException; use OCRService; '.substr($source,strpos($source,'final class RegistrationIntakeTesseractEngine')));
    $engine=new CEngineContract\RegistrationIntakeTesseractEngine('/synthetic/fixed-tesseract');
    $checks=0;$failures=[];$check=function(bool $ok,string $name)use(&$checks,&$failures):void{$checks++;if(!$ok)$failures[]=$name;};
    $runner=CEngineContract\TesseractProcess::class;
    $runner::$queue=[['stdout'=>"  SYNTHETIC\r\nTEXT  ",'stderr'=>'PRIVATE diagnostic','exit_code'=>0]];
    $check($engine->extract('/synthetic/owned.png',200)==="  SYNTHETIC\r\nTEXT  ",'exact original stdout whitespace preserved');
    $check($runner::$calls[0]===['/synthetic/fixed-tesseract','/synthetic/owned.png',false,125.0],'fixed primary command and capped deadline');
    $runner::$calls=[];
    $runner::$queue=[['stdout'=>'','stderr'=>'Failed loading language eng','exit_code'=>1],['stdout'=>'SYNTHETIC','stderr'=>'PRIVATE warning','exit_code'=>0]];
    $check($engine->extract('/synthetic/owned.png',110)==='SYNTHETIC','existing one-time language fallback');
    $check(count($runner::$calls)===2 && $runner::$calls[0][3]===110.0 && $runner::$calls[1][3]===110.0 && $runner::$calls[1][2]===true,'fallback cannot extend original deadline');
    foreach([
        [['stdout'=>'PRIVATE partial','stderr'=>'PRIVATE failure','exit_code'=>1],'process_failed'],
        [['stdout'=>'sh: PRIVATE failure','stderr'=>'','exit_code'=>0],'process_failed'],
        [new OCRRuntimeException('timeout'),'timeout'],
        [new OCRRuntimeException('output_limit'),'output_limit'],
    ] as [$r,$code]) {
        $runner::$queue=[$r];
        try{$engine->extract('/synthetic/owned.png',120);$check(false,'failure closed');}
        catch(OCRRuntimeException $e){$check($e->category===$code && !str_contains($e->getMessage(),'PRIVATE'),'safe typed error '.$code);}
    }
    $runner::$queue=[['stdout'=>'','stderr'=>'Failed loading language eng','exit_code'=>1],['stdout'=>'PRIVATE','stderr'=>'PRIVATE','exit_code'=>1]];
    try{$engine->extract('/synthetic/owned.png',120);$check(false,'fallback failure');}catch(OCRRuntimeException $e){$check($e->category==='process_failed','fallback failure closed');}
    try{new CEngineContract\RegistrationIntakeTesseractEngine('untrusted-relative');$check(false,'binary unavailable');}catch(OCRRuntimeException $e){$check($e->category==='binary_unavailable','unresolved binary refused');}
    echo json_encode(['suite'=>'C engine adapter contract (mock process)','checks'=>$checks,'failures'=>$failures,'real_tesseract'=>false],JSON_THROW_ON_ERROR).PHP_EOL;exit($failures===[]?0:1);
}
