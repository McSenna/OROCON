<?php
declare(strict_types=1);
final class Module01AProfile
{
 public const ORIGIN='http://127.0.0.1:33939';
 public static function root():string{
  if(getenv('OROCONNECT_ENV')!=='development' || getenv('OROCONNECT_MODULE01A_PROFILE')!=='synthetic-integration-v1' || !in_array(PHP_SAPI,['cli','cli-server'],true))throw new RuntimeException('INTEGRATION_DISABLED');
  $name=getenv('OROCONNECT_MODULE01A_LAB');if(!in_array($name,['session'],true))throw new RuntimeException('INTEGRATION_LAB_REQUIRED');
  $r=realpath(__DIR__.'/../../../../.codex-tmp/module01a-evidence-retest-20261130-r2/'.$name);
  if(!$r || is_link($r))throw new RuntimeException('INTEGRATION_ROOT_REQUIRED');
  if(PHP_SAPI==='cli-server' && (($_SERVER['REMOTE_ADDR']??'')!=='127.0.0.1' || ($_SERVER['HTTP_HOST']??'')!=='127.0.0.1:33939' || ($_SERVER['SERVER_PORT']??'')!=='33939' || isset($_SERVER['HTTP_FORWARDED']) || isset($_SERVER['HTTP_X_FORWARDED_FOR']) || isset($_SERVER['HTTP_X_FORWARDED_PROTO'])))throw new RuntimeException('INTEGRATION_LOOPBACK_REQUIRED');
  return $r;
 }
 public static function config():array{
  $r=self::root();$p=$r.'/connection.json';if(is_link($p))throw new RuntimeException('INTEGRATION_CONFIG_REQUIRED');$c=json_decode(file_get_contents($p),true,16,JSON_THROW_ON_ERROR);
  if($c['host']!=='127.0.0.1' || $c['port']!==33938 || $c['user']!=='oro_integration_test' || $c['datadir']!==str_replace('\\','/',$r).'/data/' || strlen($c['password'])!==64)throw new RuntimeException('INTEGRATION_TARGET_REFUSED');return $c;
 }
 public static function db():PDO{
  static $db=null;if($db){self::verify($db);return $db;}$c=self::config();$candidate=new PDO('mysql:host=127.0.0.1;port=33938;dbname=oroconnect_module01a_integration_test;charset=utf8mb4',$c['user'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false]);self::verify($candidate);return $db=$candidate;
 }
 public static function control():PDO{
  if(PHP_SAPI!=='cli')throw new RuntimeException('INTEGRATION_CONTROL_CLI_ONLY');$c=self::config();$db=new PDO('mysql:host=127.0.0.1;port=33938;dbname=oroconnect_module01a_integration_test;charset=utf8mb4','oro_integration_control',$c['control_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false]);self::verify($db,true);return $db;
 }
 public static function verify(PDO $db,bool $control=false):void{
  $c=self::config();$r=$db->query('SELECT DATABASE() AS db,@@port AS port,@@datadir AS dir,CURRENT_USER() AS account,@@hostname AS host,@@foreign_key_checks AS fk,@@check_constraint_checks AS ck,@@sql_mode AS mode')->fetch(PDO::FETCH_ASSOC);
  if(($control && PHP_SAPI!=='cli') || $r['db']!=='oroconnect_module01a_integration_test' || (int)$r['port']!==33938 || $r['account']!==($control?'oro_integration_control@127.0.0.1':'oro_integration_test@127.0.0.1') || strtolower(str_replace('\\','/',$r['dir']))!==strtolower($c['datadir']) || strcasecmp($r['host'],gethostname())!==0 || (int)$r['fk']!==1 || (int)$r['ck']!==1 || !str_contains($r['mode'],'STRICT_ALL_TABLES'))throw new RuntimeException('INTEGRATION_DB_REFUSED');
 }
 /** Private fake inbox, never an API response/provider connection. */
 public static function deliver(#[SensitiveParameter] string $email,#[SensitiveParameter] string $code):bool{
  if(!str_ends_with($email,'@fixture.invalid') || !preg_match('/^[0-9]{6}$/D',$code))throw new RuntimeException('INTEGRATION_FAKE_DELIVERY_ONLY');
  $p=self::root().'/inbox/'.bin2hex(random_bytes(16)).'.json';$f=fopen($p,'xb');if(!$f)throw new RuntimeException('INTEGRATION_INBOX_UNAVAILABLE');try{$b=json_encode(['email'=>$email,'code'=>$code],JSON_THROW_ON_ERROR);return fwrite($f,$b)===strlen($b)&&fflush($f);}finally{fclose($f);}
 }
}
