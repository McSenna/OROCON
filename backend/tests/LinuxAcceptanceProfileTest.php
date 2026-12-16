<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==[]) { exit(2); }
require_once __DIR__.'/support/LinuxAcceptanceFixtures.php';
$checks=0;
$check=static function(bool $ok,string $label) use (&$checks): void {
    ++$checks; if (!$ok) { throw new RuntimeException('FAIL: '.$label); }
};
$refuses=static function(callable $operation): bool {
    try { $operation(); return false; } catch (InvalidArgumentException|RuntimeException) { return true; }
};
$check(is_file(__DIR__.'/../staging/LinuxAcceptanceProfile.php'),'explicit Linux profile exists');
require_once __DIR__.'/../staging/LinuxAcceptanceProfile.php';
require_once __DIR__.'/../staging/LinuxAcceptancePdoProvider.php';
require_once __DIR__.'/../staging/LinuxAcceptanceSecretProvider.php';
$config=linuxAcceptanceFixture();
$check(LinuxAcceptanceProfile::validate($config)===$config,'complete Linux model preserved without installing authority');
foreach (array_keys($config) as $key) {
    $bad=$config; unset($bad[$key]);
    $check($refuses(static fn()=>LinuxAcceptanceProfile::validate($bad)),'missing Linux contract field refused');
}
foreach ([['profile'=>'staging-v1'],['environment'=>'production'],['platform'=>'Windows'],['sapi'=>'fpm-fcgi'],
    ['instance_id'=>'<UNVERIFIED>'],['source_sha256'=>'head'],['app_uid'=>0],['app_gid'=>0],['app_uid'=>'1501'],
    ['db_host'=>'localhost'],['db_host'=>'192.0.2.1'],['db_port'=>'3306'],['db_port'=>'3307'],['db_port'=>'3317'],
    ['db_name'=>'oroconnect_db'],['db_user'=>'root'],['db_account'=>'root@localhost'],
    ['expected_datadir'=>'/VAR/lib/oroconnect-acceptance/mariadb'],['upload_root'=>'C:/xampp/uploads'],
    ['upload_root'=>'/var/lib/oroconnect-acceptance/private/../uploads'],['capture_root'=>'/tmp/capture'],
    ['credential_file'=>'/etc/shadow'],['session_name'=>'oroconnect_session'],['site_domain'=>'example.com'],
    ['api_origin'=>'http://accept-api.synthetic-oroconnect.org'],['admin_origin'=>'https://other.vercel.app'],
    ['api_origin'=>'https://accept-api.synthetic-oroconnect.org/'],['admin_origin'=>'https://accept-admin.synthetic-oroconnect.org:8444'],
    ['capture_manifest'=>[]],['synthetic_sms_recipients'=>[]],['verified'=>true],['db_password'=>'caller-value']] as $patch) {
    $check($refuses(static fn()=>LinuxAcceptanceProfile::validate(array_replace($config,$patch))),'unsafe platform target origin or caller claim refused');
}
$identity=['instance_id'=>'synthetic-instance-001','platform'=>'Linux','sapi'=>'apache2handler','uid'=>1501,'gid'=>1501,'source_sha256'=>str_repeat('a',64)];
LinuxAcceptanceProfile::assertRuntimeIdentity($config,$identity); $check(true,'matching supplied runtime metadata validates only as data');
foreach (['instance_id'=>'other-instance','platform'=>'Windows','sapi'=>'cli','uid'=>0,'gid'=>0,'source_sha256'=>str_repeat('c',64)] as $key=>$value) {
    $check($refuses(static fn()=>LinuxAcceptanceProfile::assertRuntimeIdentity($config,array_replace($identity,[$key=>$value]))),'runtime metadata mismatch refused');
}
$check($refuses(static fn()=>LinuxAcceptanceProfile::assertRuntimeIdentity($config,['verified'=>true])),'claimed verification cannot replace runtime observations');
$path=['path'=>$config['capture_root'],'realpath'=>$config['capture_root'],'uid'=>1501,'gid'=>1501,'mode'=>0700,'symlink'=>false];
LinuxAcceptanceProfile::assertPrivateDirectory($config,$config['capture_root'],$path); $check(true,'POSIX private capture metadata accepted');
foreach ([['realpath'=>'/run/OROCONNECT-acceptance/capture'],['path'=>'/run/oroconnect-acceptance//capture'],
    ['realpath'=>'/run/oroconnect-acceptance/../capture'],['uid'=>0],['gid'=>0],['mode'=>0777],['mode'=>'0700'],['symlink'=>true],['verified'=>true]] as $patch) {
    $check($refuses(static fn()=>LinuxAcceptanceProfile::assertPrivateDirectory($config,$config['capture_root'],array_replace($path,$patch))),'alias case ownership mode or unverifiable directory refused');
}
$check($refuses(static fn()=>LinuxAcceptanceProfile::assertPrivateDirectory($config,'/tmp/unowned',$path)),'unlisted private root refused');
$database=['host'=>'127.0.0.1','port'=>'33317','database'=>'oroconnect_acceptance_linux','datadir'=>'/var/lib/oroconnect-acceptance/mariadb/','account'=>'oroconnect_acceptance_linux_app@localhost'];
$grants=['GRANT USAGE ON *.* TO `oroconnect_acceptance_linux_app`@`localhost`',
    'GRANT SELECT, INSERT, UPDATE, DELETE ON `oroconnect_acceptance_linux`.* TO `oroconnect_acceptance_linux_app`@`localhost`'];
LinuxAcceptancePdoProvider::assertIdentity($config,$database,$grants); $check(true,'exact supplied Linux database identity and DML grants accepted as data');
foreach (['host'=>'localhost','port'=>'3306','database'=>'oroconnect_db','datadir'=>'/VAR/lib/oroconnect-acceptance/mariadb/','account'=>'oroconnect_acceptance_linux_app_extra@localhost'] as $key=>$value) {
    $check($refuses(static fn()=>LinuxAcceptancePdoProvider::assertIdentity($config,array_replace($database,[$key=>$value]),$grants)),'database identity mismatch refused');
}
foreach ([[],['GRANT USAGE ON *.* TO `x`@`localhost`'],['GRANT ALL PRIVILEGES ON *.* TO `x`@`localhost`'],
    ['GRANT SELECT ON `oroconnect_db`.* TO `x`@`localhost`'],
    ['GRANT SELECT ON `oroconnect_acceptance_linux`.* TO `oroconnect_acceptance_linux_app`@`localhost`'],
    ['GRANT SELECT, INSERT, UPDATE ON `oroconnect_acceptance_linux`.* TO `oroconnect_acceptance_linux_app`@`localhost`'],
    ['GRANT SELECT ON `oroconnect_acceptance_linux`.* TO `x`@`localhost` WITH GRANT OPTION']] as $bad) {
    $check($refuses(static fn()=>LinuxAcceptancePdoProvider::assertIdentity($config,$database,$bad)),'broad foreign insufficient or grantable privileges refused');
}
$spec=LinuxAcceptancePdoProvider::specification($config);
$check($spec['dsn']==='mysql:host=127.0.0.1;port=33317;dbname=oroconnect_acceptance_linux;charset=utf8mb4'
    && $spec['user']==='oroconnect_acceptance_linux_app' && $spec['options'][PDO::ATTR_PERSISTENT]===false
    && $spec['options'][PDO::ATTR_EMULATE_PREPARES]===false && !isset($spec['password']),'explicit connection data has no defaults password or native connection');
$secret=['path'=>$config['credential_file'],'realpath'=>$config['credential_file'],'uid'=>1501,'gid'=>1501,
    'mode'=>0400,'symlink'=>false,'size'=>43,'read_only'=>true];
LinuxAcceptanceSecretProvider::assertMetadata($config,$secret); $check(true,'private service credential metadata accepted without reading content');
foreach ([['path'=>'/etc/shadow'],['realpath'=>'/run/credentials/Other/db-password'],['mode'=>0600],['mode'=>0444],
    ['uid'=>0],['gid'=>0],['symlink'=>true],['size'=>0],['size'=>44],['read_only'=>false],['secret'=>'caller-value']] as $patch) {
    $check($refuses(static fn()=>LinuxAcceptanceSecretProvider::assertMetadata($config,array_replace($secret,$patch))),'unprotected mismatched or caller-supplied credential refused');
}
$check(StagingCaptureRetention::allowsEmail('resident@synthetic.invalid',$config['capture_manifest'],1000)
    && !StagingCaptureRetention::allowsEmail('other@synthetic.invalid',$config['capture_manifest'],1000)
    && !StagingCaptureRetention::allowsEmail('resident@synthetic.invalid',$config['capture_manifest'],1600),'exact synthetic membership and expiry retained');
echo "PASS: $checks Linux acceptance profile checks; supplied data only, no runtime authority.\n";
