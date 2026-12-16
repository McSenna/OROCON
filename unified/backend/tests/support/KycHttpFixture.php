<?php
declare(strict_types=1);
require_once __DIR__.'/../../services/kyc/RegistrationKycHttp.php';
require_once __DIR__.'/../../services/kyc/RegistrationKycPdoBoundary.php';
final class KycHttpFixtureScope implements RegistrationKycDatabaseBoundary
{
    public function __construct(private readonly array $c){}
    public function verify(PDO $db):void{
        $r=$db->query('SELECT DATABASE() AS db,@@port AS port,@@datadir AS dir,@@bind_address AS addr,CURRENT_USER() AS account,@@foreign_key_checks AS fk,@@check_constraint_checks AS ck,@@sql_mode AS mode')->fetch(PDO::FETCH_ASSOC);
        if($r['db']!=='oroconnect_kyc_development_test'||(int)$r['port']!==33957||$r['addr']!=='127.0.0.1'||$r['account']!=='oro_kyc_test@127.0.0.1'||strtolower(str_replace('\\','/',$r['dir']))!==strtolower($this->c['datadir'])||(int)$r['fk']!==1||(int)$r['ck']!==1||!str_contains($r['mode'],'STRICT_ALL_TABLES'))throw new RuntimeException('KYC_FIXTURE_IDENTITY_REFUSED');
    }
}
function kycFixtureConfig():array{
    $p=getenv('OROCONNECT_KYC_HTTP_FIXTURE');$base=realpath(__DIR__.'/../../../.test-infrastructure');$resolved=is_string($p)?realpath($p):false;
    if(getenv('OROCONNECT_ENV')!=='testing'||!$base||!$resolved||!str_starts_with($resolved,$base.DIRECTORY_SEPARATOR)||is_link($p)||basename($p)!=='connection.json')throw new RuntimeException('KYC_FIXTURE_DISABLED');
    $c=json_decode(file_get_contents($p),true,16,JSON_THROW_ON_ERROR);
    if($c['host']!=='127.0.0.1'||$c['port']!==33957||!str_starts_with($c['datadir'],str_replace('\\','/',$base).'/'))throw new RuntimeException('KYC_FIXTURE_DISABLED');return $c+['fixture'=>dirname($p)];
}
function kycFixtureDb(array $c):PDO{
    $db=new PDO('mysql:host=127.0.0.1;port=33957;dbname=oroconnect_kyc_development_test;charset=utf8mb4','oro_kyc_test',$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false]);(new KycHttpFixtureScope($c))->verify($db);return $db;
}
function kycFixtureNotices():array{
    $out=[];foreach(RegistrationKycService::PURPOSES as $p){$body='SYNTHETIC DEVELOPMENT FIXTURE ONLY: '.$p.'. No legal notice, real face or production consent.';$out[$p]=['version'=>'synthetic-'.$p.'-http-v1','sha256'=>hash('sha256',$body),'body'=>$body];}return $out;
}
/** Only loaded by the explicit private unit HTTP entry, never live composition. */
final class KycHttpMockProvider implements RegistrationKycProvider
{
    public function __construct(private readonly string $image,private readonly bool $fail){}
    public function create(string $token):array{$h=substr($token,0,32);return ['SessionId'=>substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20,12)];}
    public function results(string $id):array{return ['SessionId'=>$id,'Status'=>$this->fail?'FAILED':'SUCCEEDED','Confidence'=>99,'ReferenceImage'=>['Bytes'=>$this->image]];}
    public function faces(string $image):array{return ['FaceDetails'=>[['Confidence'=>99]]];}
    public function compare(string $portrait,string $reference):array{return ['FaceMatches'=>[['Similarity'=>99]],'UnmatchedFaces'=>[]];}
}
function kycFixtureComposition(PDO $db,array $c,int $user):array{
    $scope=new KycHttpFixtureScope($c);$notices=kycFixtureNotices();$portrait=function(int $id,array $context)use($c){
        $path=$c['fixture'].'/synthetic-evidence-'.$id.'.png';$bytes=file_get_contents($path);
        if(!hash_equals($context['id_evidence_sha256'],hash('sha256',$bytes)))throw new RegistrationKycException('KYC_PORTRAIT_DIGEST');
        return ['bytes'=>$bytes,'sha256'=>hash('sha256',$bytes),'source_evidence_id'=>$context['id_evidence_id'],'source_sha256'=>$context['id_evidence_sha256'],'synthetic_only'=>true];
    };
    $boundary=new RegistrationKycPdoBoundary($db,$scope,$user,['mode'=>'synthetic','synthetic_authorized'=>true,'provider_processing_authorized'=>true,'notices'=>$notices],$portrait);
    $store=new RegistrationKycPdoStore($db,new RegistrationKycEvidenceEnvelope(hex2bin($c['test_key']),'private-test-key'),$scope);
    $provider=new KycHttpMockProvider(file_get_contents($c['fixture'].'/synthetic-reference.png'),$user===7);
    return ['service'=>new RegistrationKycService($boundary,$store,$user===8?1:180),'assessment'=>new RegistrationKycAssessment($boundary,$store,$provider),'broker'=>new RegistrationKycNativeSessionBroker(),'notices'=>$notices,'synthetic_only'=>true];
}
