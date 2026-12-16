<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==[])exit(2);
require_once __DIR__.'/RegistrationIntakeDFixture.php';
require_once __DIR__.'/../services/RegistrationIntakeSubmissionService.php';
require_once __DIR__.'/../services/RegistrationIntakeAdminQueue.php';
final class ENoSqlPDO extends PDO
{public function __construct(){}public function getAttribute(int $key):mixed{return [PDO::ATTR_DRIVER_NAME=>'mysql',PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false][$key];}}
$checks=0;$failed=[];$check=function(bool $ok,string $name)use(&$checks,&$failed):void{$checks++;if(!$ok)$failed[]=$name;};
$db=new ENoSqlPDO();$codec=RegistrationIntakeDFixture::codec();$s=new RegistrationIntakeSubmissionService($db,$codec);$q=new RegistrationIntakeAdminQueue($db,$codec);
foreach(['prepare'=>fn()=>$s->prepare([],str_repeat('a',32),1),'request'=>fn()=>$s->requestOtp([],str_repeat('a',32),1,str_repeat('b',32)),
'verify'=>fn()=>$s->verifyOtp([],str_repeat('a',32),1,str_repeat('b',32),[],'000000'),'submit'=>fn()=>$s->submit([],'{}'),
'queue'=>fn()=>$q->list(),'detail'=>fn()=>$q->detail(str_repeat('a',32))] as $name=>$call){
 try{$call();$check(false,'disabled '.$name);}catch(RegistrationIntakePersistenceException $e){$check($e->httpStatus===503,'default-disabled before SQL/session '.$name);}
}
$html=RegistrationIntakeAdminQueue::preview(['revisions'=>[['revision'=>1,'details'=>['first_name'=>'<img src=x onerror=alert(1)>','last_name'=>'李'],'observations'=>[],'corrections'=>['first_name'=>['reason'=>'other','note'=>'</pre><script>bad</script>']]]]]);
$check(!str_contains($html,'<img') && !str_contains($html,'<script>') && str_contains($html,'&lt;script&gt;'),'safe text/attribute escaping');
$check(str_contains($html,'Approval unavailable') && str_contains($html,'李'),'truthful pending Unicode preview');
$source=file_get_contents(__DIR__.'/../services/RegistrationIntakeAdminQueue.php');$check(str_contains($source,'oroconnect_require_admin()'),'existing admin-session helper retained');
echo json_encode(['suite'=>'E pure default-denial and rendering','checks'=>$checks,'failures'=>$failed],JSON_THROW_ON_ERROR).PHP_EOL;exit($failed?1:0);
