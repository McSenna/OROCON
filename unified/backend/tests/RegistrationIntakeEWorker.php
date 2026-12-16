<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeEFixture.php';
// Only an exclusive private lab fixture, never command-line credentials or URLs.
$root=RegistrationIntakeEScope::root();$db=RegistrationIntakeEScope::connect();$g=new EGate();$r=json_decode(file_get_contents($root.'/worker.json'),false,16,JSON_THROW_ON_ERROR);
try{$s=new RegistrationIntakeSubmissionService($db,RegistrationIntakeDFixture::codec(),$g);$v=$s->submit((array)$r->scope,json_encode($r->request,JSON_THROW_ON_ERROR));echo json_encode(['ok'=>true,'replayed'=>$v['replayed']]);}
catch(RegistrationIntakePersistenceException $e){echo json_encode(['ok'=>false,'code'=>$e->reason]);}
catch(RuntimeException $e){if($e->getMessage()!=='REGISTRATION_BUSY_RECONCILE_BEFORE_RETRY')throw $e;echo json_encode(['ok'=>false,'code'=>$e->getMessage()]);} // DB-scoped guard: contention fails closed.
