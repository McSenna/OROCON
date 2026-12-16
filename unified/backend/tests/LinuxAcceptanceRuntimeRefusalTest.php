<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==[]) { exit(2); }
require_once __DIR__.'/support/LinuxAcceptanceFixtures.php';
require_once __DIR__.'/../staging/LinuxAcceptanceBootstrap.php';
$checks=0;
$check=static function(bool $ok,string $label) use (&$checks): void { ++$checks;if (!$ok) throw new RuntimeException('FAIL: '.$label); };
$refuses=static function(callable $call): bool { try { $call();return false; } catch (RuntimeException) { return true; } };
foreach ([[],['verified'=>true],['OROCONNECT_LINUX_ACCEPTANCE_PROFILE'=>'linux-acceptance-v1'],
    ['host'=>'accept-api.synthetic-oroconnect.org','uid'=>1501],linuxAcceptanceFixture()] as $claims) {
    $check($refuses(static fn()=>LinuxAcceptanceBootstrap::requireRuntime($claims)),'self-reported config identity or environment cannot grant authority');
    $check($refuses(static fn()=>LinuxAcceptancePdoProvider::connect($claims)),'native PDO construction unavailable even with matching model config');
    $check($refuses(static fn()=>LinuxAcceptanceSecretProvider::read($claims)),'no credential file can be read from caller claims');
}
$check($refuses(static fn()=>LinuxAcceptanceBootstrap::boot()),'CLI cannot bootstrap Linux Apache runtime');
$check($refuses(static fn()=>LinuxAcceptanceBootstrap::database()),'no ordinary database fallback');
$check($refuses(static fn()=>LinuxAcceptanceBootstrap::uploadsRoot()),'no ordinary upload fallback');
$check($refuses(static fn()=>LinuxAcceptancePdoProvider::getDatabase()),'uninstalled cache refused');
$probe=new class extends PDO { public function __construct() {} };
$check($refuses(static fn()=>LinuxAcceptancePdoProvider::install($probe)),'unknown cached connection cannot be installed');
$check(!LinuxAcceptanceBootstrap::email('resident@synthetic.invalid','Synthetic','123456'),'inert email unavailable without runtime');
$check(!LinuxAcceptanceBootstrap::email('real@gmail.com','Synthetic','123456'),'real email cannot escape unavailable capture');
$check(!LinuxAcceptanceBootstrap::sms('STAGING-SMS-RESIDENT-1','123456'),'inert SMS unavailable without runtime');
$check(!LinuxAcceptanceBootstrap::sms('09123456789','123456'),'real SMS cannot fall back to a provider');
$check(!defined('OROCONNECT_LINUX_ACCEPTANCE_ACTIVE') && !defined('OROCONNECT_STAGING_ACTIVE') && !function_exists('getDatabase'),'tests install no authority profile or app database function');
$entry=file_get_contents(__DIR__.'/../staging/linux-index.php');
$stop=is_string($entry)?strpos($entry,'exit;'):false;
$router=is_string($entry)?strpos($entry,"require dirname(__DIR__).'/index.php';"):false;
$check(is_string($entry) && strpos($entry,'LinuxAcceptanceBootstrap::boot()')!==false
    && $stop!==false && $router!==false && $stop<$router
    && !str_contains($entry,'getMessage('),'entry source stops before router and exposes no exception payload');
echo "PASS: $checks Linux runtime refusal checks; no native capabilities installed.\n";
