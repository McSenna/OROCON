<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(2);
require_once __DIR__.'/../../tools/defense-staging/FixtureReconciler.php';
require_once __DIR__.'/../../tools/defense-staging/Fixtures.php';
$n=0;function expectReconciliation(bool $ok):void{global $n;if(!$ok)throw new RuntimeException('Reconciliation regression failed');$n++;}
foreach(DefenseFixtures::residents() as $i=>$fixture){
    $row=['id'=>$i+100,'user_id'=>null,'first_name'=>$fixture['first_name'],'middle_name'=>$fixture['middle_name'],'last_name'=>$fixture['last_name'],'suffix'=>$fixture['suffix'],'masterlist_status'=>'active','verification_status'=>'pending'];
    $receipt=['namespace'=>DefenseFixtures::VERSION,'source'=>'generated-defense-fixture','resident_id'=>$i+100,'row_sha256'=>DefenseFixtureReconciler::fingerprint($row),'email'=>$fixture['email']];
    expectReconciliation(DefenseFixtureReconciler::decision($row,$receipt,null,[],1)==='create_account');
    $row['user_id']=$i+200;$account=['id'=>$i+200,'email'=>$fixture['email'],'role'=>'resident'];
    expectReconciliation(DefenseFixtureReconciler::decision($row,$receipt,$account,[$i+100],1)==='unchanged_link');
    expectReconciliation(DefenseFixtureReconciler::decision($row,$receipt,$account,[$i+100],2)==='conflict_ambiguous_identity');
    expectReconciliation(DefenseFixtureReconciler::decision($row,$receipt,$account,[$i+999],1)==='conflict_existing_link');
}
$row=['id'=>1,'user_id'=>null,'first_name'=>'Fictional','middle_name'=>'','last_name'=>'Case','suffix'=>'','masterlist_status'=>'active','verification_status'=>'pending'];
$receipt=['namespace'=>DefenseFixtures::VERSION,'source'=>'generated-defense-fixture','resident_id'=>1,'row_sha256'=>DefenseFixtureReconciler::fingerprint($row),'email'=>'reconcilecase@defense.invalid'];
expectReconciliation(DefenseFixtureReconciler::decision($row,$receipt,null,[],1)==='create_account');
foreach([['source'=>'operator_says_test'],['namespace'=>'production']] as $change)expectReconciliation(DefenseFixtureReconciler::decision($row,array_replace($receipt,$change),null,[],1)==='skipped_unverified_source');
expectReconciliation(DefenseFixtureReconciler::decision(null,$receipt,null,[],1)==='conflict_changed_resident');
$changed=$row;$changed['last_name']='Different';expectReconciliation(DefenseFixtureReconciler::decision($changed,$receipt,null,[],1)==='conflict_changed_resident');
$inactive=$row;$inactive['masterlist_status']='inactive';$r=$receipt;$r['row_sha256']=DefenseFixtureReconciler::fingerprint($inactive);expectReconciliation(DefenseFixtureReconciler::decision($inactive,$r,null,[],1)==='skipped_inactive');
$invalid=$row;$invalid['first_name']=' ';$r=$receipt;$r['row_sha256']=DefenseFixtureReconciler::fingerprint($invalid);expectReconciliation(DefenseFixtureReconciler::decision($invalid,$r,null,[],1)==='skipped_invalid_name');
$r=$receipt;$r['email']='someone@gmail.com';expectReconciliation(DefenseFixtureReconciler::decision($row,$r,null,[],1)==='skipped_invalid_email');
expectReconciliation(DefenseFixtureReconciler::decision($row,$receipt,['id'=>99,'email'=>$receipt['email'],'role'=>'resident'],[999],1)==='conflict_email_or_link');
expectReconciliation(DefenseFixtureReconciler::fingerprint($row)!==DefenseFixtureReconciler::fingerprint(array_replace($row,['first_name'=>'fictional'])));
echo "$n database-free synthetic reconciliation decisions passed; no connections or credentials created.\n";
