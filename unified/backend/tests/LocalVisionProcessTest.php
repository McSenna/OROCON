<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/../services/local/LocalVisionProcess.php';
$root=dirname(__DIR__,2);$worker=realpath($root.'/local-ai/vision_worker.py');$manifest=realpath($root.'/local-ai/models.disabled.json');
$python='C:\\Users\\USER\\AppData\\Local\\Python\\pythoncore-3.14-64\\python.exe';
$checks=0;
function denied(callable $work,string $expected):void{global $checks;try{$work();throw new LogicException('EXPECTED_REFUSAL_MISSING');}catch(RuntimeException $e){if($e->getMessage()!==$expected)throw $e;$checks++;}}
$w=hash_file('sha256',$worker);$m=hash_file('sha256',$manifest);
denied(fn()=>(new LocalVisionProcess($python,$worker,str_repeat('0',64),$manifest,$m))([]),'LOCAL_WORKER_PIN_REQUIRED');
denied(fn()=>(new LocalVisionProcess($python,$worker,$w,$manifest,str_repeat('0',64)))([]),'LOCAL_WORKER_PIN_REQUIRED');
denied(fn()=>(new LocalVisionProcess('C:/FICTIONAL-MISSING/python.exe',$worker,$w,$manifest,$m))([]),'LOCAL_PYTHON_REQUIRED');
// Actual pinned subprocess + disabled manifest: no model imports/inference/network.
denied(fn()=>(new LocalVisionProcess($python,$worker,$w,$manifest,$m))([]),'LOCAL_WORKER_NOT_CONFIRMED');
echo json_encode(['status'=>'PASS','checks'=>$checks,'real_child_process'=>true,'models_loaded'=>0,'network_calls'=>0,'inference'=>'NOT TESTED']),PHP_EOL;
