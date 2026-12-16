<?php
declare(strict_types=1);
require_once __DIR__.'/DocumentFinanceService.php';
require_once __DIR__.'/kyc/RegistrationRuntimeConfiguration.php';

/** Transport for an institution-approved cashier/ledger producer, not a payment
 * provider or permission to assert fictional settlement. Never called with an
 * upload path, URL or paid Boolean from an applicant. Reads only; no dispatch.
 */
final class DocumentLedgerInbox
{
    private readonly string $root;
    private readonly string $key;
    public function __construct(private readonly array $policy, bool $syntheticLab)
    {
        if (($policy['contract']??null)!=='document-ledger-inbox.v1'
            || ($policy['approved']??null)!==true
            || ($policy['synthetic_only']??null)!==$syntheticLab
            || !is_string($policy['approval_reference']??null)
            || !preg_match('/^[A-Za-z0-9._:\/-]{1,120}$/D',$policy['approval_reference'])
            || !is_string($policy['approval_sha256']??null)
            || !preg_match('/^[a-f0-9]{64}$/D',$policy['approval_sha256'])
            || !is_string($policy['issuer']??null)
            || !preg_match('/^[A-Za-z0-9._-]{1,80}$/D',$policy['issuer'])
            || !is_int($policy['max_age_seconds']??null)
            || $policy['max_age_seconds']<1 || $policy['max_age_seconds']>3600
            || !is_int($policy['expires_at']??null) || $policy['expires_at']<=time()
            || !is_string($policy['directory']??null) || !is_string($policy['key_file']??null)) {
            throw new RuntimeException('DOCUMENT_LEDGER_APPROVED_POLICY_REQUIRED');
        }
        $root=realpath($policy['directory']);
        $norm=static fn(string $v):string=>strtolower(str_replace('\\','/',$v));
        if (!$root || $norm($root)!==$norm($policy['directory']) || is_link($policy['directory'])
            || !is_dir($root) || str_contains($norm($root),'/htdocs/')
            || (PHP_OS_FAMILY!=='Windows' && (fileperms($root)&0077)!==0)) {
            throw new RuntimeException('DOCUMENT_LEDGER_PRIVATE_DIRECTORY_REQUIRED');
        }
        $this->root=$root;
        $this->key=RegistrationRuntimeConfiguration::privateBytes($policy['key_file'],32);
        if (strlen($this->key)!==32) throw new RuntimeException('DOCUMENT_LEDGER_PRIVATE_KEY_REQUIRED');
    }
    public function resolve(string $reference,?int $now=null): ?array
    {
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._:\/-]{0,119}$/D',$reference)) return null;
        $path=$this->root.DIRECTORY_SEPARATOR.hash('sha256',$reference).'.json';
        if (!file_exists($path) && !is_link($path)) return null;
        try {
            if($this->policy['expires_at']<=($now??time()))throw new RuntimeException();
            $raw=RegistrationRuntimeConfiguration::privateBytes($path,16384);
            $e=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
            // Canonical JSON rejects duplicate keys, lossy numbers and extra bytes.
            // The producer uses exactly these PHP JSON flags and field ordering.
            if (!is_array($e) || array_keys($e)!==['payload','hmac_sha256']
                || json_encode($e,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)!==$raw
                || !is_string($e['payload']) || !is_string($e['hmac_sha256'])
                || !preg_match('/^[a-f0-9]{64}$/D',$e['hmac_sha256'])
                || !hash_equals(hash_hmac('sha256',$e['payload'],$this->key),$e['hmac_sha256'])) throw new RuntimeException();
            $p=json_decode($e['payload'],true,4,JSON_THROW_ON_ERROR);
            $fields=['contract','issuer','approval_sha256','synthetic_only','reference','kind','request_id',
                'owner_user_id','resident_id','amount_centavos','currency','state','receipt_id',
                'source_evidence_sha256','issued_at','expires_at'];
            $now??=time();
            if (!is_array($p) || array_keys($p)!==$fields
                || json_encode($p,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)!==$e['payload']
                || $p['contract']!=='document-ledger-fact.v1' || $p['issuer']!==$this->policy['issuer']
                || $p['approval_sha256']!==$this->policy['approval_sha256']
                || $p['synthetic_only']!==$this->policy['synthetic_only'] || $p['reference']!==$reference
                || !in_array($p['kind'],['payment','waiver','refund','void'],true)
                || !is_int($p['request_id']) || $p['request_id']<1
                || !is_int($p['amount_centavos']) || $p['amount_centavos']<0 || $p['amount_centavos']>2147483647
                || $p['currency']!=='PHP' || $p['state']!=='settled'
                || !is_string($p['source_evidence_sha256']) || !preg_match('/^[a-f0-9]{64}$/D',$p['source_evidence_sha256'])
                || !is_int($p['issued_at']) || !is_int($p['expires_at'])
                || $p['issued_at']>$now || $now>=$p['expires_at'] || $p['issued_at']<0
                || $p['expires_at']-$p['issued_at']>$this->policy['max_age_seconds']
                || $now-$p['issued_at']>$this->policy['max_age_seconds']) throw new RuntimeException();
            foreach (['owner_user_id','resident_id'] as $k) if ($p[$k]!==null && (!is_int($p[$k]) || $p[$k]<1)) throw new RuntimeException();
            if (in_array($p['kind'],['payment','waiver'],true)) {
                if ($p['receipt_id']!==null || (($p['kind']==='waiver')!==($p['amount_centavos']===0))) throw new RuntimeException();
            } elseif (!is_string($p['receipt_id']) || !preg_match('/^[a-f0-9]{32}$/D',$p['receipt_id'])) throw new RuntimeException();
            // Bind the retained receipt to the complete signed fact. Do not expose
            // the source evidence, issuer key, private paths or envelope to clients.
            return ['reference'=>$reference,'kind'=>$p['kind'],'request_id'=>$p['request_id'],
                'owner_user_id'=>$p['owner_user_id'],'resident_id'=>$p['resident_id'],
                'amount_centavos'=>$p['amount_centavos'],'currency'=>'PHP','state'=>'settled',
                'receipt_id'=>$p['receipt_id'],'evidence_sha256'=>hash('sha256',$e['payload']),
                'expires_at'=>min($p['expires_at'],$this->policy['expires_at'])];
        } catch (Throwable) {
            throw new DocumentWorkflowException('Trusted ledger evidence is unavailable or invalid.',503);
        }
    }
}
