<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationKycPdoStore.php';
require_once __DIR__.'/../LoginThrottleService.php';

/** Reuses password/throttle/credential epochs and session rotation. It grants
 * ONLY an explicit KYC capability, never upgrades the read-only status session
 * or sets the normal user_id/admin session. Router must require CSRF first. */
final class RegistrationKycAuthentication
{
    public function __construct(private readonly PDO $db,private readonly RegistrationKycDatabaseBoundary $scope,
        private readonly Closure $rotate,private readonly Closure $clock){}
    public function login(#[SensitiveParameter] array $request,array &$session):array
    {
        $this->scope->verify($this->db);RegistrationIntakePersistenceData::keys($request,['email','password']);
        $email=LoginThrottleService::normalizeAccount($request['email']??null);$password=$request['password']??null;
        if($email===''||!is_string($password)||strlen($password)<1||strlen($password)>1024)throw new RegistrationKycException('KYC_AUTH_REQUIRED',401);
        $r=LoginThrottleService::authenticate($this->db,$email,$password,static fn(#[SensitiveParameter] string $p,#[SensitiveParameter] string $h):bool=>password_verify($p,$h));
        if(!$r['ok'])throw new RegistrationKycException('KYC_AUTH_REQUIRED',($r['status']??0)===429?429:401);
        $u=$r['user'];$id=(int)$u['id'];$version=$u['auth_version']??null;
        if($u['role']!=='resident'||$u['verification_status']!=='pending'||!CredentialVersion::current($this->db,$id,$version))throw new RegistrationKycException('KYC_AUTH_REQUIRED',403);
        $intake=$this->pendingIntake($id);
        if(!(($this->rotate)()))throw new RegistrationKycException('KYC_AUTH_UNAVAILABLE',503);
        $session=['registration_kyc_capability'=>['user_id'=>$id,'intake_id'=>$intake,'auth_version'=>$version,'issued_at'=>($this->clock)()]];
        return ['intake_id'=>$intake,'registration_status'=>'pending','automatic_activation'=>false,'scope'=>'registration_kyc_only'];
    }
    public function principal(array $session):array
    {
        $this->scope->verify($this->db);$c=$session['registration_kyc_capability']??null;$now=($this->clock)();
        if(!is_array($c)||!is_int($c['user_id']??null)||!is_int($c['issued_at']??null)||$c['issued_at']>$now||$now-$c['issued_at']>=900
            ||!CredentialVersion::current($this->db,$c['user_id'],$c['auth_version']??null))throw new RegistrationKycException('KYC_AUTH_REQUIRED',401);
        if($this->pendingIntake($c['user_id'])!==($c['intake_id']??null))throw new RegistrationKycException('KYC_AUTH_REQUIRED',401);
        return $c;
    }
    public function logout(array &$session):void
    {
        $session=[];if(!(($this->rotate)()))throw new RegistrationKycException('KYC_AUTH_UNAVAILABLE',503);$session=[];
    }
    private function pendingIntake(int $id):string
    {
        $q=$this->db->prepare("SELECT i.public_id FROM registration_intakes i JOIN users u ON u.id=i.user_id WHERE i.user_id=? AND i.owner_session_hash IS NULL AND i.workflow_state='awaiting_biometrics' AND u.role='resident' AND u.verification_status='pending' LIMIT 2");$q->execute([$id]);$rows=$q->fetchAll(PDO::FETCH_COLUMN);
        if(count($rows)!==1)throw new RegistrationKycException('KYC_INTAKE_NOT_FOUND',404);return $rows[0];
    }
}
