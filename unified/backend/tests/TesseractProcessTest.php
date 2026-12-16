<?php
declare(strict_types=1);
namespace OroConnectTesseractProcessTest {
    function state(): object { return $GLOBALS['tesseractProcessState']; }
    function function_exists(string $name): bool { return state()->fault !== 'unavailable'; }
    function microtime(bool $asFloat = false): float { return state()->now; }
    function usleep(int $delay): void { state()->now += $delay / 1_000_000; }
    function tmpfile() {
        ++state()->bufferCalls;
        if (state()->fault==='temp' || (state()->fault==='partial-temp' && state()->bufferCalls===2)) return false;
        $buffer=fopen('php://memory','w+b'); state()->buffers[]=$buffer; return $buffer;
    }
    function proc_open(array $command, array $descriptors, ?array &$pipes, $cwd, $env, array $options) {
        state()->command=$command; state()->options=$options;
        if (state()->fault === 'start') return false;
        $pipes=[];
        $pipes[] = fopen('php://memory','w+b');
        foreach ([1=>state()->stdout,2=>state()->stderr] as $index=>$value) fwrite($descriptors[$index],$value);
        state()->pipes=[$pipes[0],$descriptors[1],$descriptors[2]];
        return fopen('php://memory','w+b');
    }
    function proc_get_status($process): array|false {
        if (state()->fault === 'status') return false;
        return ['running'=>state()->fault === 'timeout', 'exitcode'=>state()->exit];
    }
    function proc_terminate($process, int $signal): bool { ++state()->terminated; return true; }
    function proc_close($process): int { fclose($process); ++state()->closed; return state()->exit; }
}
namespace {
    if (PHP_SAPI !== 'cli' || PDO::getAvailableDrivers() !== [] || function_exists('proc_open')) exit(2);
    require_once __DIR__.'/../services/OCRRuntimeException.php';
    $source=file_get_contents(__DIR__.'/../services/TesseractProcess.php');
    eval('namespace OroConnectTesseractProcessTest; use OCRRuntimeException; '.substr($source,strpos($source,'final class TesseractProcess')));
    $checks=0;
    $check=static function(bool $ok,string $label) use (&$checks): void { if (!$ok) throw new RuntimeException('FAIL: '.$label); ++$checks; };
    $reset=static function(string $fault=''): object { return $GLOBALS['tesseractProcessState']=(object)['fault'=>$fault,'now'=>0.0,'stdout'=>'Synthetic Resident','stderr'=>'PRIVATE warning /sensitive/path','exit'=>0,'terminated'=>0,'closed'=>0,'command'=>[],'options'=>[],'pipes'=>[],'bufferCalls'=>0,'buffers'=>[]]; };
    $run=static fn(bool $fallback=false): array => OroConnectTesseractProcessTest\TesseractProcess::run('/synthetic/bin with spaces/tesseract','/synthetic/id with spaces.jpg',$fallback,0.025);
    $s=$reset(); $result=$run();
    $check($result['stdout']==='Synthetic Resident' && $result['stderr']===$s->stderr && $result['exit_code']===0,'stdout/stderr stay separate');
    $check($s->command===['/synthetic/bin with spaces/tesseract','/synthetic/id with spaces.jpg','stdout','--oem','1','--psm','6','-l','eng'] && $s->options===['bypass_shell'=>true],'fixed argv safely preserves spaced paths without shell');
    $check($s->closed===1 && $s->terminated===0 && !array_filter($s->pipes,'is_resource'),'successful child and every pipe drained/closed');
    $s=$reset(); $run(true); $check(count($s->command)===3,'fallback has fixed default argv');
    $s=$reset(); OroConnectTesseractProcessTest\TesseractProcess::run('/synthetic/tesseract','/synthetic/image.png',false,.025,'osd');
    $check($s->command===['/synthetic/tesseract','/synthetic/image.png','stdout','--psm','0','-l','osd'],'OSD uses only reviewed fixed argv');
    $s=$reset();try{OroConnectTesseractProcessTest\TesseractProcess::run('/synthetic/tesseract','/synthetic/image.png',false,.025,'../arbitrary');$check(false,'unknown OSD mode accepted');}
    catch(OCRRuntimeException $e){$check($e->category==='process_failed'&&$s->command===[],'unknown mode refused before process start');}
    foreach (['unavailable'=>'process_unavailable','start'=>'process_unavailable','temp'=>'process_unavailable','partial-temp'=>'process_unavailable','status'=>'process_failed','timeout'=>'timeout','stdout'=>'output_limit','stderr'=>'output_limit'] as $fault=>$category) {
        $s=$reset($fault);
        if ($fault==='stdout') $s->stdout=str_repeat('x',1_048_577);
        if ($fault==='stderr') $s->stderr=str_repeat('x',16_385);
        try { $run(); $check(false,'failed process accepted'); }
        catch (OCRRuntimeException $e) { $check($e->category===$category && !str_contains($e->getMessage(),'PRIVATE'),'bounded safe failure '.$fault); }
        $check(!array_filter($s->buffers,'is_resource'),'every private output buffer closed after '.$fault);
        if (!in_array($fault,['unavailable','start','temp','partial-temp'],true)) $check($s->closed===1 && !array_filter($s->pipes,'is_resource'),'all resources drained or refused after '.$fault);
        if (in_array($fault,['status','timeout'],true)) $check($s->terminated===1,'uncertain/running child terminated after '.$fault);
    }
    $s=$reset(); $s->exit=1; $check($run()['exit_code']===1,'nonzero exit preserved for service classification');
    $s=$reset(); $s->exit=-1;
    try { $run(); $check(false,'unknown exit accepted'); }
    catch (OCRRuntimeException $e) { $check($e->category==='process_failed','unknown exit fails closed'); }
    echo "$checks database-free bounded Tesseract process checks passed. Native functions are disabled and doubled.\n";
}
