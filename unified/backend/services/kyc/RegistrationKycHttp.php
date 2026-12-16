<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationKycAuthentication.php';
require_once __DIR__.'/RegistrationKycNativeSessionBroker.php';
require_once __DIR__.'/../RegistrationIntakeJson.php';
require_once __DIR__.'/../../helpers/csrf.php';
require_once __DIR__.'/../local/LocalKycCaptureOperations.php';

/** Authenticated development dispatcher, not mounted in public index/routes.
 * Composition factory/enable gate are trusted server configuration, not headers.
 * No automatic retries, client ownership, results, storage paths or raw uploads. */
final class RegistrationKycHttp
{
    public function __construct(private readonly ?RegistrationKycAuthentication $auth=null,
        private readonly ?Closure $factory=null,private readonly ?Closure $enabled=null){}
    public function handle(string $method,string $path,#[SensitiveParameter] string $body,string $type,array $server,array &$session,array $security,array $fields=[],array $files=[]):array
    {
        try{
            if(!$this->auth||!$this->factory||!$this->enabled||!(($this->enabled)()))throw new RegistrationKycException('KYC_HTTP_DISABLED',503);
            if(!in_array($method,['GET','POST'],true)||!preg_match('~^(login|logout|policy|current|begin|session|assess|cancel|local-session|local-capture|status/[a-f0-9]{32})$~D',$path))throw new RegistrationKycException('KYC_ROUTE_NOT_FOUND',404);
            $server['REQUEST_METHOD']=$method;
            if(isset($server['HTTP_ORIGIN'])&&!in_array($server['HTTP_ORIGIN'],array_merge([$security['api_origin']],$security['cors_origins']),true))throw new RegistrationKycException('CSRF_INVALID',403);
            if(!oroconnect_csrf_valid($server,$session,$security))throw new RegistrationKycException('CSRF_INVALID',403);
            if($method==='POST'&&$path==='local-capture'){
                if(!preg_match('~^multipart/form-data;~i',$type))throw new RegistrationKycException('KYC_REQUEST_INVALID',415);
                $request=[]; // Closed multipart fields are inspected by the local coordinator.
            }elseif($method==='POST'){
                $op=$path==='login'?'login':($path==='begin'?'kyc_begin':($path==='logout'?'kyc_empty':'kyc_attempt'));
                $decoded=RegistrationIntakeJson::decode($body,$op,$type);
                if(!$decoded['valid'])throw new RegistrationKycException('KYC_REQUEST_INVALID',$decoded['http_status']);
                $request=json_decode(json_encode($decoded['data'],JSON_THROW_ON_ERROR),true,16,JSON_THROW_ON_ERROR);
            }elseif($body!=='')throw new RegistrationKycException('KYC_REQUEST_INVALID',400);
            if($path==='login'&&$method==='POST')return self::ok($this->auth->login($request,$session));
            $principal=$this->auth->principal($session);$user=$principal['user_id'];
            if($path==='logout'&&$method==='POST'){$this->auth->logout($session);return self::ok(['logged_out'=>true]);}
            $c=($this->factory)($user);
            $local=($c['local_capture']??null)instanceof LocalKycHttpOperations?$c['local_capture']:null;
            if($path==='policy'&&$method==='GET')return self::ok(['intake_id'=>$principal['intake_id'],'notices'=>$c['notices'],'synthetic_only'=>$c['synthetic_only'],'automatic_activation'=>false]+($local?['capture_mode'=>'local_advisory']:[]));
            if($path==='current'&&$method==='GET')return self::ok(['attempt'=>$c['service']->current($user,$principal['intake_id'])]);
            if($path==='begin'&&$method==='POST')return self::ok($c['service']->begin($user,['intake_id'=>$principal['intake_id']]+$request));
            if(str_starts_with($path,'status/')&&$method==='GET')return self::ok($c['service']->status($user,substr($path,7)));
            if($method!=='POST')throw new RegistrationKycException('KYC_ROUTE_NOT_FOUND',404);
            if($path==='local-capture'){
                if(!$local||!is_bool($c['synthetic_only']??null))throw new RegistrationKycException('LOCAL_CAPTURE_DISABLED',503);
                return self::ok($local->upload($user,$fields,$files,$server));
            }
            $id=$request['attempt_id']??null;RegistrationIntakePersistenceData::hex($id,32);
            if($local&&in_array($path,['session','assess'],true))throw new RegistrationKycException('LOCAL_CAPTURE_ROUTE_REQUIRED',403);
            if($path==='local-session'){
                if(!$local||!is_bool($c['synthetic_only']??null))throw new RegistrationKycException('LOCAL_CAPTURE_DISABLED',503);
                return self::ok($local->session($user,$id));
            }
            if($path==='session'){
                if(!$c['synthetic_only'])return self::ok($c['broker']->create($user,$id));
                // Mocked coordinator is explicit and cannot hand credentials to native.
                return self::ok($c['assessment']->start($user,$id)+['capture_mode'=>'synthetic','credentials'=>null]);
            }
            if($path==='assess')return self::ok($c['assessment']->assess($user,$id));
            if($path==='cancel')return self::ok($local?$local->cancel($user,$id):$c['assessment']->cancel($user,$id));
            throw new RegistrationKycException('KYC_ROUTE_NOT_FOUND',404);
        }catch(RegistrationKycException $e){return ['status'=>$e->httpStatus,'body'=>['success'=>false,'message'=>'KYC operation was not accepted.','data'=>['code'=>$e->reason]]];}
        catch(Throwable){return ['status'=>503,'body'=>['success'=>false,'message'=>'KYC unavailable; reconcile before retrying.','data'=>['code'=>'KYC_UNAVAILABLE']]];}
    }
    private static function ok(array $data):array{return ['status'=>200,'body'=>['success'=>true,'message'=>'Development KYC step.','data'=>$data]];}
}
