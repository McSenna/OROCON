<?php
declare(strict_types=1);
require_once __DIR__.'/../Profile.php';
require_once __DIR__.'/../../tests/RegistrationIntakeA2Migration.php';
$db=Module01AProfile::control();$root=Module01AProfile::root();
if((int)$db->query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')->fetchColumn()!==0)throw new RuntimeException('INTEGRATION_FRESH_DB_REQUIRED');
preg_match_all('/CREATE TABLE IF NOT EXISTS `\w+` \([\s\S]*?\) ENGINE=InnoDB[^;]*;/',file_get_contents(__DIR__.'/../../schema.sql'),$tables);if(count($tables[0])<20)throw new RuntimeException('INTEGRATION_SCHEMA_REQUIRED');foreach($tables[0] as $sql)$db->exec($sql);
foreach(RegistrationIntakeA2Migration::statements() as $sql)$db->exec($sql);
foreach(array_map('trim',array_slice(explode('-- @statement',file_get_contents(__DIR__.'/../../migrations/20261130_registration_kyc_development.sql')),1))as $sql)$db->exec($sql);
$setup=Module01AProfile::config();
// Original 01A-only labs retain their absolute no-activation fences. The NEW
// automatic-approval campaign is an explicitly admitted CLI setup on a verified
// empty disposable DB; it does not drop/disable any existing trigger or lab.
$approvalFixture=($setup['automatic_approval_fixture_setup']??null)===true;
if($approvalFixture&&($setup['environment']!=='isolated-development'||PHP_SAPI!=='cli'
    ||!is_string($setup['setup_token']??null)||!hash_equals($setup['setup_token'],getenv('OROCONNECT_UNIFIED_NATIVE_SETUP')?:'')))throw new RuntimeException('INTEGRATION_APPROVAL_FIXTURE_SETUP_REFUSED');
if(!$approvalFixture)foreach(array_map('trim',array_slice(explode('-- @statement',file_get_contents(__DIR__.'/../activation-fences.sql')),1)) as $sql)$db->exec($sql);
$accounts=[];
foreach(['resident','admin'] as $role){$pass=bin2hex(random_bytes(16));$email=$role.'@fixture.invalid';$q=$db->prepare("INSERT INTO users(name,email,password,phone_number,role,verification_status) VALUES(?,?,?,'09000000000',?,'verified')");$q->execute(['Synthetic '.$role,$email,password_hash($pass,PASSWORD_BCRYPT,['cost'=>12]),$role]);$accounts[$role]=['email'=>$email,'password'=>$pass,'id'=>(int)$db->lastInsertId()];}
file_put_contents($root.'/accounts.json',json_encode($accounts,JSON_THROW_ON_ERROR));
$db->exec("INSERT INTO users(name,email,password,phone_number,role,verification_status) VALUES('Synthetic old pending','old-pending@fixture.invalid','not-a-login-hash','09000000000','resident','pending')");
$q=$db->prepare("INSERT INTO face_verification_logs(user_id,verification_status,masterlist_match_status) VALUES(?,'pending','no_match')");$q->execute([(int)$db->lastInsertId()]);
$manifest=[];
foreach(['national'=>["SYNTHETIC NATIONAL ID - NOT AN ID","First Name: ANA","Last Name: SAMPLE","Date of Birth: 1990-01-23","PCN: 1234-5678-9012-3456","Address: SYNTHETIC STREET"],
 'driver'=>["SYNTHETIC DRIVER'S LICENSE - NOT AN ID","First Name: ANA","Last Name: SAMPLE","Date of Birth: 1990-01-23","License Number: A01-23-456789","Address: SYNTHETIC STREET"]] as $kind=>$lines){
 $im=imagecreatetruecolor(1500,900);imagefill($im,0,0,imagecolorallocate($im,255,255,255));$black=imagecolorallocate($im,0,0,0);$font='C:/Windows/Fonts/arial.ttf';imagettftext($im,26,0,40,55,$black,$font,'TEST DATA - NOT AN ID');
 foreach($lines as $i=>$line)imagettftext($im,26,0,40,125+$i*85,$black,$font,$line);imagettftext($im,24,0,40,815,$black,$font,'FICTIONAL PERSON / NO ISSUER / SYNTHETIC LAYOUT');
 $p=$root.'/fixtures/'.$kind.'.png';imagepng($im,$p);imagedestroy($im);$manifest[$kind]=['sha256'=>hash_file('sha256',$p)];
}
file_put_contents($root.'/fixtures/manifest.json',json_encode($manifest,JSON_THROW_ON_ERROR));
echo "INTEGRATION_FRESH_SCHEMA_SYNTHETIC_FIXTURES_READY\n";
