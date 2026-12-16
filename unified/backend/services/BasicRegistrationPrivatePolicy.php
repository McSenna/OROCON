<?php
declare(strict_types=1);
require_once __DIR__.'/BasicRegistrationProductionPolicy.php';
require_once __DIR__.'/kyc/RegistrationRuntimeConfiguration.php';

/** Immutable,private-file-bound basic policy inspection. No HTTP wiring/default.
 * Runtime construction must explicitly choose fromServer();inspection alone does
 * not grant public registration or change the current core release scope.
 */
final class BasicRegistrationPrivatePolicy
{
 private function __construct(private readonly array $configuration,private readonly array $release,private readonly array $artifacts,private readonly BasicRegistrationCapabilities $capabilities){}
 private static function require(bool $ok,string $code):void{if(!$ok)throw new RuntimeException($code);}
 private static function object(string $raw):array{$v=json_decode($raw,true,24,JSON_THROW_ON_ERROR);self::require(is_array($v)&&!array_is_list($v),'BASIC_PRIVATE_OBJECT_REQUIRED');return $v;}
 private static function pinned(array $ref,int $limit):string
 {
  self::require(is_string($ref['path']??null)&&is_string($ref['sha256']??null)&&preg_match('/^[a-f0-9]{64}$/D',$ref['sha256'])===1,'BASIC_PRIVATE_REFERENCE_REQUIRED');
  $raw=RegistrationRuntimeConfiguration::privateBytes($ref['path'],$limit);self::require(hash_equals($ref['sha256'],hash('sha256',$raw)),'BASIC_PRIVATE_PIN_CHANGED');return $raw;
 }
 private static function directory(mixed $path):void
 {
  self::require(is_string($path)&&$path!==''&&!is_link($path)&&is_dir($path),'BASIC_PRIVATE_DIRECTORY_REQUIRED');$real=realpath($path);self::require($real!==false&&strtolower(str_replace('\\','/',$real))===strtolower(str_replace('\\','/',$path))&&!str_contains(strtolower(str_replace('\\','/',$real)),'/htdocs/'),'BASIC_PRIVATE_DIRECTORY_CUSTODY_REQUIRED');
  if(PHP_OS_FAMILY!=='Windows')self::require((fileperms($real)&0022)===0,'BASIC_PRIVATE_DIRECTORY_PERMISSIONS_REQUIRED');
 }
 /** Read-only inspector for a separately reviewed server configuration. */
 public static function inspect(string $configurationFile,string $configurationSha256,?int $now=null):self
 {
  $now??=time();$c=self::object(self::pinned(['path'=>$configurationFile,'sha256'=>$configurationSha256],16384));
  self::directory($c['private_root']??null);self::directory($c['private_datadir']??null);
  $ref=$c['official_release']??null;self::require(is_array($ref),'BASIC_PRIVATE_RELEASE_REQUIRED');$release=self::object(self::pinned($ref,131072));
  $expected=BasicRegistrationProductionPolicy::artifactKeys(BasicRegistrationProductionPolicy::hybridRequested($c,$release));
  $references=$c['basic_registration_artifacts']??null;self::require(is_array($references)&&array_diff(array_keys($references),$expected)===[]&&array_diff($expected,array_keys($references))===[],'BASIC_PRIVATE_ARTIFACT_SET_REQUIRED');
  $artifacts=[];foreach($expected as $key){self::require(is_array($references[$key]),'BASIC_PRIVATE_REFERENCE_REQUIRED');$artifacts[$key]=self::object(self::pinned($references[$key],131072));}
  $capabilities=BasicRegistrationProductionPolicy::validate($c,$release,$artifacts,$now);
  self::require(($c['source_manifest']['sha256']??null)===$release['source_manifest_sha256'],'BASIC_SOURCE_MANIFEST_BINDING_REQUIRED');
  $manifest=self::pinned($c['source_manifest'],1048576);$root=realpath(__DIR__.'/../..');self::require($root!==false,'BASIC_SOURCE_ROOT_REQUIRED');$seen=[];
  foreach(explode("\n",rtrim($manifest,"\n"))as $line){
   self::require(preg_match('~^([a-f0-9]{64})  ([A-Za-z0-9_.-]+(?:/[A-Za-z0-9_.-]+)*)$~D',$line,$match)===1,'BASIC_SOURCE_MANIFEST_FORMAT_REQUIRED');$name=$match[2];$parts=explode('/',$name);self::require(!isset($seen[$name])&&!in_array('..',$parts,true)&&!in_array('.',$parts,true)&&!str_starts_with($name,'.')&&!preg_match('~(?:^|/)(?:\.env|[^/]+\.(?:jks|keystore|apk|sql))$~i',$name),'BASIC_SOURCE_MANIFEST_PATH_REQUIRED');
   $file=$root.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$name);$real=realpath($file);self::require($real!==false&&!is_link($file)&&is_file($file)&&str_starts_with($real,$root.DIRECTORY_SEPARATOR)&&hash_equals($match[1],hash_file('sha256',$file)),'BASIC_SOURCE_MANIFEST_CHANGED');$seen[$name]=true;
  }
  foreach(['backend/services/BasicRegistrationProductionPolicy.php','backend/services/BasicRegistrationPrivatePolicy.php']as $name)self::require(isset($seen[$name]),'BASIC_ADMISSION_SOURCE_NOT_PINNED');
  if(isset($artifacts['automatic_approval']))foreach(['backend/services/HybridRegistrationAutoApproval.php','backend/services/ResidentMatchingService.php','backend/services/RegistrationIntakeSubmissionService.php']as $name)self::require(isset($seen[$name]),'HYBRID_DECISION_SOURCE_NOT_PINNED');
  return new self($c,$release,$artifacts,$capabilities);
 }
 /** Trusted environment only. No request/query/header/session flag is consulted. */
 public static function fromServer():self
 {
  self::require(getenv('OROCONNECT_BASIC_REGISTRATION_EXECUTION_ENABLED')==='1','BASIC_PRODUCTION_RUNTIME_DISABLED');$path=getenv('OROCONNECT_UNIFIED_CONFIG');$pin=getenv('OROCONNECT_UNIFIED_CONFIG_SHA256');$approval=getenv('OROCONNECT_BASIC_REGISTRATION_APPROVAL_SHA256');
  self::require(is_string($path)&&is_string($pin)&&is_string($approval)&&preg_match('/^[a-f0-9]{64}$/D',$approval)===1,'BASIC_SERVER_PIN_REQUIRED');$self=self::inspect($path,$pin);self::require(hash_equals($approval,$self->configuration['official_release']['sha256']),'BASIC_SERVER_APPROVAL_CHANGED');return $self;
 }
 public function configuration():array{return $this->configuration;}
 /** Only a pinned, separately enabled server policy may enter shared runtime
  * composition. Preserve the original configuration for repeated comparisons. */
 public static function normalizeFromServer(array $configuration):array
 {
  $policy=self::fromServer();self::require($policy->configuration===$configuration,'BASIC_ACTIVE_CONFIGURATION_CHANGED');
  $configuration['_official_release']=$policy->release;$configuration['environment']='genuine-development';$configuration['production_enabled']=false;
  return $configuration;
 }
 public static function verifyNormalized(array $configuration):void
 {
  $policy=self::fromServer();$expected=$policy->configuration;$expected['_official_release']=$policy->release;
  $expected['environment']='genuine-development';$expected['production_enabled']=false;
  self::require($configuration===$expected,'BASIC_ACTIVE_CONFIGURATION_CHANGED');
 }
 public function release():array{return $this->release;}
 public function artifacts():array{return $this->artifacts;}
 public function capabilities():BasicRegistrationCapabilities{$this->capabilities->assertCurrent();return $this->capabilities;}
}
