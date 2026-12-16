<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==[]) exit(2);
require_once __DIR__.'/../helpers/paths.php'; // Declarations only, no config/database import.
$checks=0;$failed=0;
$check=static function(bool $ok,string $label) use(&$checks,&$failed): void { $checks++;if (!$ok) $failed++;echo ($ok?'PASS: ':'FAIL: ').$label.PHP_EOL; };
$check(function_exists('oroconnect_validate_production_upload_root'),'production storage validation exists');
if (function_exists('oroconnect_validate_production_upload_root')) {
    $backend='/srv/oroconnect/releases/r1/backend';$public='/srv/oroconnect/public';$root='/srv/oroconnect/shared/uploads';
    $check(oroconnect_validate_production_upload_root($root,$root,$backend,$public)===$root,'separate canonical private storage accepted as data');
    foreach ([['',$root,$backend,$public],['relative',$root,$backend,$public],[$root,'',$backend,$public],
        [$root,'/other/root',$backend,$public],[$root,$root,$backend,''],
        [$public,$public,$backend,$public],[$public.'/uploads',$public.'/uploads',$backend,$public],
        [$backend.'/uploads',$backend.'/uploads',$backend,$public],['/srv','/srv',$backend,$public],
        [$root.'/../secret',$root,$backend,$public],[$root."\0",$root,$backend,$public],['https://host/path',$root,$backend,$public]] as $input) {
        try { oroconnect_validate_production_upload_root(...$input);$check(false,'unverified/aliased/public/application storage rejected'); }
        catch (RuntimeException) { $check(true,'unverified/aliased/public/application storage rejected'); }
    }
}
$source=file_get_contents(__DIR__.'/../helpers/paths.php');
$check(str_contains($source,"getenv('OROCONNECT_UPLOAD_ROOT')"),'production has a dedicated storage setting');
$check(strpos($source,"getenv('OROCONNECT_UPLOAD_ROOT')")!==false && strpos($source,"getenv('OROCONNECT_UPLOAD_ROOT')")<strpos($source,"getenv('OROCONNECT_TEST_UPLOAD_ROOT')"),'production storage cannot fall back to a test/default upload root');
echo "$checks production storage checks; $failed failed. No files created or runtime root resolved.\n";exit($failed?1:0);
