<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationRetention.php';
require_once __DIR__.'/kyc/RegistrationRuntimeConfiguration.php';
require_once __DIR__.'/TrustedFactEnvelope.php';
/** Existing retention transaction/hold/tombstone engine handles authorization.
 * Only approved, frozen, individually addressable encrypted local backup copies.
 * No archive rewriting, remote/cloud deletion, secure-wipe claim or guessed policy.
 * Inventory completeness and writer freeze require the backup custodian's proof.
 */
final class RegistrationBackupAsset implements RegistrationRetentionAsset
{
    public function __construct(private readonly array $config){}
    private function inventory():array
    {
        $p=$this->config;
        if(array_keys($p)!==['execution_authorized','inventory_file','inventory_sha256']||$p['execution_authorized']!==true
            ||!is_string($p['inventory_file'])||!is_string($p['inventory_sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$p['inventory_sha256']))throw new RuntimeException('BACKUP_APPROVED_INVENTORY_REQUIRED');
        $raw=RegistrationRuntimeConfiguration::privateBytes($p['inventory_file'],1048576);
        if(!hash_equals($p['inventory_sha256'],hash('sha256',$raw)))throw new RuntimeException('BACKUP_INVENTORY_CHANGED');
        $v=TrustedFactEnvelope::object($raw,10);
        if(array_keys($v)!==['contract','approval_reference','expires_at','complete_local_scope','writers_frozen','roots','copies']
            ||$v['contract']!=='registration-local-backups.v1'||!is_string($v['approval_reference'])||trim($v['approval_reference'])===''
            ||strlen($v['approval_reference'])>160||!is_int($v['expires_at'])||$v['expires_at']<=time()
            ||$v['complete_local_scope']!==true||$v['writers_frozen']!==true||!is_array($v['roots'])||array_is_list($v['roots'])
            ||count($v['roots'])<1||count($v['roots'])>10||!is_array($v['copies'])||!array_is_list($v['copies'])||count($v['copies'])>3000)throw new RuntimeException('BACKUP_APPROVED_INVENTORY_REQUIRED');
        foreach($v['roots']as $id=>$path){
            if(!is_string($id)||!preg_match('/^[a-z][a-z0-9_-]{0,31}$/D',$id)||!is_string($path)||!is_dir($path)||is_link($path)
                ||realpath($path)!==$path||str_contains(strtolower(str_replace('\\','/',$path)),'/htdocs/')
                ||(PHP_OS_FAMILY!=='Windows'&&(fileperms($path)&0077)!==0))throw new RuntimeException('BACKUP_PRIVATE_ROOT_REQUIRED');
        }
        $seen=[];
        foreach($v['copies']as $copy){
            if(!is_array($copy)||array_keys($copy)!==['evidence_id','plaintext_sha256','root','name','ciphertext_sha256','bytes']
                ||!is_string($copy['evidence_id'])||!preg_match('/^[a-f0-9]{32}$/D',$copy['evidence_id'])
                ||!is_string($copy['plaintext_sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$copy['plaintext_sha256'])
                ||!is_string($copy['root'])||!isset($v['roots'][$copy['root']])||!is_string($copy['name'])||!preg_match('/^[a-f0-9]{64}\.enc$/D',$copy['name'])
                ||!is_string($copy['ciphertext_sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$copy['ciphertext_sha256'])
                ||!is_int($copy['bytes'])||$copy['bytes']<1||$copy['bytes']>12582912)throw new RuntimeException('BACKUP_COPY_INVALID');
            $key=$v['roots'][$copy['root']].DIRECTORY_SEPARATOR.$copy['name'];if(isset($seen[$key]))throw new RuntimeException('BACKUP_SHARED_COPY');$seen[$key]=true;
        }
        return $v;
    }
    private function copies(array $reservation):array
    {
        $v=$this->inventory();$rows=[];
        if(!is_string($reservation['evidence_id']??null)||!is_string($reservation['plaintext_sha256']??null))throw new RuntimeException('BACKUP_RESERVATION_INVALID');
        foreach($v['copies']as $copy)if($copy['evidence_id']===$reservation['evidence_id']){
            if($copy['plaintext_sha256']!==$reservation['plaintext_sha256'])throw new RuntimeException('BACKUP_OWNERSHIP_MISMATCH');
            $rows[]=['path'=>$v['roots'][$copy['root']].DIRECTORY_SEPARATOR.$copy['name'],'sha256'=>$copy['ciphertext_sha256'],'bytes'=>$copy['bytes']];
        }
        if($rows===[])throw new RuntimeException('BACKUP_COPY_SCOPE_NOT_ESTABLISHED');return $rows;
    }
    private static function verify(array $r):void
    {
        if(is_link($r['path'])||realpath($r['path'])!==$r['path']||!is_file($r['path'])||filesize($r['path'])!==$r['bytes']
            ||(PHP_OS_FAMILY!=='Windows'&&(fileperms($r['path'])&0077)!==0)||lstat($r['path'])['nlink']!==1
            ||!hash_equals($r['sha256'],hash_file('sha256',$r['path'])))throw new RuntimeException('BACKUP_CUSTODY_CHANGED');
    }
    public function inspect(array $e):array
    {
        if(!is_string($e['content_sha256']??null)||strlen($e['content_sha256'])!==32)throw new RuntimeException('BACKUP_EVIDENCE_REQUIRED');
        $r=['evidence_id'=>$e['public_id'],'plaintext_sha256'=>bin2hex($e['content_sha256'])];
        foreach($this->copies($r)as $copy)self::verify($copy);
        return $r; // no private paths in SQL/log receipts
    }
    public function erase(array $r):void
    {
        // Verify ALL present copies before the first deletion; missing copies can
        // only reconcile a durable reservation made by the existing engine.
        $copies=$this->copies($r);
        foreach($copies as $copy)if(file_exists($copy['path'])||is_link($copy['path']))self::verify($copy);
        foreach($copies as $copy){$this->inventory();if(!file_exists($copy['path'])&&!is_link($copy['path']))continue;
            self::verify($copy);if(!unlink($copy['path']))throw new RuntimeException('BACKUP_ERASURE_UNCERTAIN');}
    }
    public function absent(array $r):bool
    {
        foreach($this->copies($r)as $copy)if(file_exists($copy['path'])||is_link($copy['path']))return false;return true;
    }
}
