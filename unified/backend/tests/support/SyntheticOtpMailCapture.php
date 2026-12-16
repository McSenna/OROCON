<?php
declare(strict_types=1);

/**
 * Inert memory adapter for explicit contract tests, never a runtime authority.
 * No application imports, providers, environment loader or durable writer.
 * Captured delivery does not attest to a challenge transaction's commit.
 */
final class SyntheticOtpMailCapture
{
    private array $records=[];
    private ?int $lastTime=null;

    private function __construct(private ?array $manifest) {}

    public static function disabled(): self { return new self(null); }

    /** Caller claims cannot establish independent isolation or private storage. */
    public static function forRuntime(#[SensitiveParameter] array $claims=[]): self
    {
        throw new RuntimeException('Independent OTP capture activation and private storage are unavailable.');
    }

    /** Model configuration only: this never grants execution/activation rights. */
    public static function forContractTest(array $manifest): self
    {
        $keys=['run_id','recipients','not_before','expires_at','retention_seconds','max_messages'];
        $bad=static function(): never { throw new InvalidArgumentException('Synthetic OTP fixture manifest refused.'); };
        if (array_diff($keys,array_keys($manifest))!==[] || array_diff(array_keys($manifest),$keys)!==[]
            || !is_string($manifest['run_id']) || preg_match('/\A[a-f0-9]{64}\z/D',$manifest['run_id'])!==1
            || !is_array($manifest['recipients']) || !array_is_list($manifest['recipients'])
            || count($manifest['recipients'])<1 || count($manifest['recipients'])>32
            || !is_int($manifest['not_before']) || $manifest['not_before']<0
            || !is_int($manifest['expires_at']) || $manifest['expires_at']<=$manifest['not_before']
            || $manifest['expires_at']-$manifest['not_before']>3600
            || !is_int($manifest['retention_seconds']) || $manifest['retention_seconds']<1 || $manifest['retention_seconds']>300
            || !is_int($manifest['max_messages']) || $manifest['max_messages']<1 || $manifest['max_messages']>64) $bad();
        $seen=[];
        foreach ($manifest['recipients'] as $recipient) {
            if (!is_string($recipient) || strlen($recipient)>254 || $recipient!==strtolower($recipient)
                || filter_var($recipient,FILTER_VALIDATE_EMAIL)===false || !str_ends_with($recipient,'.invalid')
                || isset($seen[$recipient])) $bad();
            $seen[$recipient]=true;
        }
        return new self($manifest);
    }

    private function advance(int $now): bool
    {
        if ($this->manifest===null || ($this->lastTime!==null && $now<$this->lastTime)) return false;
        $this->lastTime=$now;
        if ($now>=$this->manifest['expires_at']) { $this->records=[];return false; }
        if ($now<$this->manifest['not_before']) return false;
        $this->records=array_values(array_filter($this->records,static fn(array $record)=>$record['expires_at']>$now));
        return true;
    }

    /** Boolean acknowledgment only; failure has no real-delivery fallback. */
    public function send(string $purpose,string $recipient,#[SensitiveParameter] ?string $otp,int $now): bool
    {
        if (!$this->advance($now) || !in_array($purpose,['registration','admin_login','password_recovery'],true)
            || !in_array($recipient,$this->manifest['recipients'],true)
            || ($otp===null ? $purpose!=='password_recovery' : preg_match('/\A[0-9]{6}\z/D',$otp)!==1)
            || count($this->records)>=$this->manifest['max_messages']) return false;
        $this->records[]=['run_id'=>$this->manifest['run_id'],'purpose'=>$purpose,'recipient'=>$recipient,'otp'=>$otp,
            'captured_at'=>$now,'expires_at'=>min($now+$this->manifest['retention_seconds'],$this->manifest['expires_at'])];
        return true;
    }

    /** Private test-process inspection, never an HTTP route or application result. */
    public function messages(int $now): array { return $this->advance($now)?$this->records:[]; }

    public function __debugInfo(): array { return ['mode'=>'inert-memory-contract-only','records'=>count($this->records)]; }
    public function __serialize(): array { throw new LogicException('OTP capture serialization is forbidden.'); }
}
