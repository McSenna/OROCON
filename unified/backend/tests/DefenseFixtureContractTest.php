<?php
declare(strict_types=1);
// Database-free: the only imports are pure fixture definitions and a runtime
// declaration. config() below must refuse THIS source directory before any read/connection.
require_once __DIR__.'/../../tools/defense-staging/Fixtures.php';
require_once __DIR__.'/../../tools/defense-staging/Runtime.php';
$checks=0;
function expectDefense(bool $ok,string $label): void {global $checks;if(!$ok)throw new RuntimeException($label);$checks++;}
$rows=DefenseFixtures::residents();expectDefense(count($rows)===357,'Exact fixture cardinality');
expectDefense($rows===DefenseFixtures::residents(),'Deterministic fixture definitions');
expectDefense(count(array_unique(array_column($rows,'key')))===357,'Unique metadata keys');
expectDefense(count(array_unique(array_column($rows,'email')))===357,'Unique login emails');
expectDefense(count(array_filter($rows,fn($r)=>$r['demo']))===10,'Demo accounts are a ten-account subset');
foreach($rows as $n=>$r){
    expectDefense($r['key']===sprintf('DEMO-RES-%04d',$n+1),'Stable manifest key');
    expectDefense(filter_var($r['email'],FILTER_VALIDATE_EMAIL)!==false&&str_ends_with($r['email'],'@defense.invalid'),'Reserved recipient only');
    expectDefense(strlen($r['first_name'])>0&&strlen($r['first_name'])<=100&&strlen($r['last_name'])<=100,'Required structured names valid');
    expectDefense(!array_key_exists('password',$r)&&!array_key_exists('id_number',$r),'No fixture password or government ID');
    [$y,$m,$d]=array_map('intval',explode('-',$r['birthdate']));expectDefense(checkdate($m,$d,$y),'Valid deterministic dates');
}
expectDefense(count(DefenseFixtures::negative())===4,'Invalid cases kept separately');
expectDefense(DefenseRuntime::DB==='oro_defense_staging'&&DefenseRuntime::PORT===33319,'Dedicated target only');
try{DefenseRuntime::config();throw new LogicException('Source checkout was trusted');}catch(RuntimeException $e){expectDefense($e->getMessage()==='Local test identity refused.','Source checkout and environment-only authority refused');}
echo "DefenseFixtureContractTest: $checks checks passed\n";
