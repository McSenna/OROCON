<?php
declare(strict_types=1);
require_once __DIR__.'/DocumentWorkflowException.php';
require_once __DIR__.'/TrustedFactEnvelope.php';
require_once __DIR__.'/kyc/RegistrationRuntimeConfiguration.php';

/** Read-only alternative to an external ledger producer. The institution must
 * authorize and pin an export of its actual cashier ledger. This class never
 * creates a settlement, accepts a client assertion, or reads the receipt table
 * to prove its own payment. No network, write, background import or key exists.
 */
final class DocumentCashierExport
{
    public function __construct(private readonly array $policy,bool $synthetic)
    {
        if (array_keys($policy)!==['contract','approved','synthetic_only','approval_reference','approval_sha256',
            'expires_at','max_age_seconds','export_file','export_sha256']
            ||$policy['contract']!=='document-cashier-export.v1'||$policy['approved']!==true
            ||$policy['synthetic_only']!==$synthetic
            ||!is_string($policy['approval_reference'])||!preg_match('/^[A-Za-z0-9._:\/-]{1,120}$/D',$policy['approval_reference'])
            ||!is_string($policy['approval_sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$policy['approval_sha256'])
            ||!is_int($policy['expires_at'])||$policy['expires_at']<=time()
            ||!is_int($policy['max_age_seconds'])||$policy['max_age_seconds']<1||$policy['max_age_seconds']>3600
            ||!is_string($policy['export_file'])||!is_string($policy['export_sha256'])
            ||!preg_match('/^[a-f0-9]{64}$/D',$policy['export_sha256'])) {
            throw new RuntimeException('DOCUMENT_CASHIER_APPROVED_EXPORT_REQUIRED');
        }
        // Same custody requirements as other approved server artifacts. Realpath,
        // link/generation/mode and bounded-read checks run again on every resolve.
        TrustedFactEnvelope::directory(dirname($policy['export_file']));
    }
    private static function reference(mixed $v):bool
    {return is_string($v)&&preg_match('/^[A-Za-z0-9][A-Za-z0-9._:\/-]{0,119}$/D',$v)===1;}
    private static function positive(mixed $v):bool{return is_int($v)&&$v>0&&$v<=2147483647;}

    public function resolve(string $reference,?int $now=null):?array
    {
        if(!self::reference($reference))return null;
        $now??=time();
        try{
            if($now<1||$this->policy['expires_at']<=$now)throw new RuntimeException();
            $raw=RegistrationRuntimeConfiguration::privateBytes($this->policy['export_file'],524288);
            if(!hash_equals($this->policy['export_sha256'],hash('sha256',$raw)))throw new RuntimeException();
            $v=TrustedFactEnvelope::object($raw,8);
            if(array_keys($v)!==['contract','approval_sha256','synthetic_only','exported_at','expires_at','records']
                ||$v['contract']!=='document-cashier-records.v1'||$v['approval_sha256']!==$this->policy['approval_sha256']
                ||$v['synthetic_only']!==$this->policy['synthetic_only']
                ||!is_int($v['exported_at'])||!is_int($v['expires_at'])||$v['exported_at']<1||$v['exported_at']>$now
                ||$v['expires_at']<=$now||$v['expires_at']>$this->policy['expires_at']
                ||$v['expires_at']-$v['exported_at']>$this->policy['max_age_seconds']
                ||!is_array($v['records'])||!array_is_list($v['records'])||count($v['records'])>1000)throw new RuntimeException();
            $records=[];$payments=[];$reversed=[];$sources=[];
            foreach($v['records']as $row){
                if(!is_array($row)||array_keys($row)!==['reference','kind','request_id','owner_user_id','resident_id',
                    'amount_centavos','currency','state','receipt_id','reverses_reference','settled_at','source_record_reference']
                    ||!self::reference($row['reference'])||isset($records[$row['reference']])
                    ||!in_array($row['kind'],['payment','waiver','refund','void'],true)||!self::positive($row['request_id'])
                    ||!is_int($row['amount_centavos'])||$row['amount_centavos']<0||$row['amount_centavos']>2147483647
                    ||$row['currency']!=='PHP'||$row['state']!=='settled'
                    ||!is_int($row['settled_at'])||$row['settled_at']<1||$row['settled_at']>$v['exported_at']
                    ||!self::reference($row['source_record_reference'])||isset($sources[$row['source_record_reference']]))throw new RuntimeException();
                $sources[$row['source_record_reference']]=true;
                foreach(['owner_user_id','resident_id']as $k)if($row[$k]!==null&&!self::positive($row[$k]))throw new RuntimeException();
                if($row['owner_user_id']===null&&$row['resident_id']===null)throw new RuntimeException();
                if(in_array($row['kind'],['payment','waiver'],true)){
                    if($row['receipt_id']!==null||$row['reverses_reference']!==null
                        ||(($row['kind']==='waiver')!==($row['amount_centavos']===0))
                        ||isset($payments[$row['request_id']]))throw new RuntimeException();
                    $payments[$row['request_id']]=$row['reference'];
                }elseif(!is_string($row['receipt_id'])||!preg_match('/^[a-f0-9]{32}$/D',$row['receipt_id'])
                    ||!self::reference($row['reverses_reference'])||isset($reversed[$row['reverses_reference']]))throw new RuntimeException();
                else $reversed[$row['reverses_reference']]=true;
                $records[$row['reference']]=$row;
            }
            // Validate all reversal relationships, even if a different row is
            // requested. Ambiguous/partial exports cannot certify settlement.
            foreach($records as $row)if(in_array($row['kind'],['refund','void'],true)){
                $original=$records[$row['reverses_reference']]??null;
                if(!$original||!in_array($original['kind'],['payment','waiver'],true)
                    ||($row['kind']==='refund'&&$original['kind']!=='payment')
                    ||$original['settled_at']>$row['settled_at'])throw new RuntimeException();
                foreach(['request_id','owner_user_id','resident_id','amount_centavos','currency']as $k)
                    if($original[$k]!==$row[$k])throw new RuntimeException();
            }
            $row=$records[$reference]??null;if($row===null)return null;
            // A later approved export may contain a reversal before OroConnect
            // has imported it. Never issue a new receipt for that reversed payment.
            if(isset($reversed[$reference]))throw new RuntimeException();
            return ['reference'=>$reference,'kind'=>$row['kind'],'request_id'=>$row['request_id'],
                'owner_user_id'=>$row['owner_user_id'],'resident_id'=>$row['resident_id'],
                'amount_centavos'=>$row['amount_centavos'],'currency'=>'PHP','state'=>'settled','receipt_id'=>$row['receipt_id'],
                'evidence_sha256'=>hash('sha256',TrustedFactEnvelope::json([$this->policy['export_sha256'],$row])),
                'expires_at'=>min($this->policy['expires_at'],$v['expires_at'])];
        }catch(Throwable){throw new DocumentWorkflowException('Approved cashier evidence is unavailable, invalid or expired.',503);}
    }
}
