<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeCScope.php';
require_once __DIR__.'/../services/RegistrationIntakeOcrEngine.php';
require_once __DIR__.'/../services/RegistrationIntakeOcrParser.php';
if(PHP_SAPI!=='cli')exit(2);
$root=RegistrationIntakeCScope::root();$checks=0;$failures=[];
$check=function(bool $ok,string $name)use(&$checks,&$failures):void{$checks++;if(!$ok)$failures[]=$name;};
$engine=new RegistrationIntakeTesseractEngine('C:/Program Files/Tesseract-OCR/tesseract.exe');
$fixtures=json_decode(file_get_contents($root.'/fixtures/manifest.json'),true,16,JSON_THROW_ON_ERROR);
foreach($fixtures as $name=>$fixture) {
    $raw=$engine->extract($root.'/fixtures/'.$name.'.png',microtime(true)+25);
    $parsed=RegistrationIntakeOcrParser::parse($raw,$fixture['profile_id'],$fixture['id_type'],str_repeat('a',32),'front');
    $check($parsed['recognized_type']===$fixture['id_type'],'real Tesseract synthetic '.$name.' type');
    $check($parsed['fields']['birthdate']['value']==='1990-01-23','real Tesseract synthetic '.$name.' DOB');
    $check($parsed['fields']['id_number']['quality']==='observed','real Tesseract synthetic '.$name.' labeled identifier');
    $expectedNumber=match($name){'national'=>'1234567890123456','driver'=>'A01-23-456789','postal'=>'TEST123456'};
    $check($parsed['fields']['id_number']['value']===$expectedNumber,'real synthetic '.$name.' exact identifier oracle');
    $check($name==='postal'?$parsed['fields']['full_name']['value']==='FICTIONAL EXAMPLE':($parsed['fields']['first_name']['value']==='ANA' && $parsed['fields']['last_name']['value']==='SAMPLE'),'real synthetic '.$name.' exact name oracle');
    $check($parsed['outcome']===($name==='postal'?'review_required':'content_recognized'),'real synthetic '.$name.' expected review outcome');
    // Raw stdout remains private in the lab. No claimed real-card accuracy.
    $saved=$root.'/engine-only-'.$name.'.txt';
    if(is_file($saved)) { if(!hash_equals(hash('sha256',file_get_contents($saved)),hash('sha256',$raw)))throw new RuntimeException('C_PRIOR_RAW_OBSERVATION_DIFFERS_PRESERVED'); }
    else file_put_contents($saved,$raw);
}
try{$engine->extract($root.'/fixtures/no-such-image.png',microtime(true)+1);$check(false,'native engine failure');}
catch(OCRRuntimeException $e){$check($e->category==='process_failed','native engine failure classified');}
// Real bounded process termination, deliberately using only a test-owned PHP child.
$script=$root.'/scratch/owned-timeout.php';$f=fopen($script,'x');fwrite($f,'<?php while(true){usleep(100000);}');fclose($f);
$start=microtime(true);
try{TesseractProcess::run(PHP_BINARY,$script,false,$start+.10);$check(false,'native child deadline');}
catch(OCRRuntimeException $e){$check($e->category==='timeout' && microtime(true)-$start<3,'native child deadline terminates bounded process');}
finally{unlink($script);}
echo json_encode(['suite'=>'C real Tesseract fixtures/native errors','checks'=>$checks,'failures'=>$failures,'real_tesseract'=>true,'issued_card_accuracy'=>'NOT_TESTED'],JSON_THROW_ON_ERROR).PHP_EOL;exit($failures===[]?0:1);
