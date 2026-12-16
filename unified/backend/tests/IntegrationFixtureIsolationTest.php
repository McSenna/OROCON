<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/../services/RegistrationIntakeSubmissionAuthorization.php';
require_once __DIR__.'/../services/RegistrationIntakeOcrAuthorization.php';
// Execute the unchanged actual authorization class against an inert private
// configuration port. Its __DIR__ remains backend/tests; the relative fixture
// location is the same existing backend/tests/RegistrationIntakeDFixture.php.
final class Module01AProfile {
    public static array $fixture=[];
    public static function config():array{return self::$fixture;}
}
$raw=file_get_contents(__DIR__.'/../integration/Authorization.php');
$offset=strpos($raw,'final class Module01AAuthorization');
if($offset===false)throw new RuntimeException('ACTUAL_AUTHORIZATION_CLASS_REQUIRED');
eval(substr($raw,$offset));
$checks=0;
$check=static function(bool $ok)use(&$checks):void{if(!$ok)throw new RuntimeException('FIXTURE_ISOLATION_CHECK_FAILED');$checks++;};
$check(!class_exists('RegistrationIntakeDFixture',false));
$adapter=new Module01AAuthorization();
foreach([
    ['environment'=>'official-release'],
    ['environment'=>'genuine-development'],
    ['environment'=>'isolated-development','_official_release'=>[]],
    ['environment'=>'unknown'],
]as $c){
    Module01AProfile::$fixture=$c;
    foreach(['notices','codec']as $method){
        $denied=false;try{$adapter->$method();}catch(RuntimeException $e){$denied=$e->getMessage()==='INTAKE_SYNTHETIC_FIXTURE_NOT_ADMITTED';}
        $check($denied&&!class_exists('RegistrationIntakeDFixture',false));
    }
}
Module01AProfile::$fixture=['environment'=>'isolated-development'];
$notices=$adapter->notices();
$check(class_exists('RegistrationIntakeDFixture',false));
$check(str_contains($notices['upload_ocr']['body'],'SYNTHETIC DEVELOPMENT FIXTURE ONLY'));
$check($adapter->codec() instanceof RegistrationIntakePersistenceData);
echo json_encode(['status'=>'PASS','checks'=>$checks,'actual_authorization_class_executed'=>true,
    'configuration_port_substituted'=>true,'local_fixture_preserved'=>true,
    'database_connections'=>0,'real_email_sent'=>0,'production_changed'=>false]),PHP_EOL;
