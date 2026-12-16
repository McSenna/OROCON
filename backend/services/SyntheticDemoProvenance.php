<?php
declare(strict_types=1);
require_once __DIR__.'/DemoAccountPolicy.php';

/** A caller-supplied independent authority must approve the exact manifest/target.
 * No environment flags, database row counts or self-issued approval are accepted.
 * The HTTP API never constructs this object. Missing authority fails closed.
 */
final class SyntheticDemoProvenance
{
    private function __construct(public readonly string $digest, public readonly string $target, private array $members) {}

    public static function fromManifest(array $manifest, ?callable $independentVerifier = null): self
    {
        if ($independentVerifier === null) throw new RuntimeException('Independent synthetic provenance verification required.');
        $keys=array_keys($manifest);sort($keys);
        if ($keys!==['dataset_sha256','format','residents','target','verification_receipt_sha256']
            || $manifest['format']!=='oroconnect-synthetic-residents-v1'
            || !is_string($manifest['target']) || !preg_match('/\A[a-zA-Z0-9_.:@\/-]{1,128}\z/D',$manifest['target'])
            || !is_string($manifest['dataset_sha256']) || !preg_match('/\A[a-f0-9]{64}\z/D',$manifest['dataset_sha256'])
            || !is_string($manifest['verification_receipt_sha256']) || !preg_match('/\A[a-f0-9]{64}\z/D',$manifest['verification_receipt_sha256'])
            || !is_array($manifest['residents']) || !array_is_list($manifest['residents'])
            || count($manifest['residents'])<357 || count($manifest['residents'])>5000) throw new RuntimeException('Invalid synthetic provenance manifest.');
        $members=[];$last=0;
        foreach ($manifest['residents'] as $entry) {
            if (!is_array($entry) || array_keys($entry)!==['resident_id','resident_sha256']
                || !is_int($entry['resident_id']) || $entry['resident_id']<=$last
                || !is_string($entry['resident_sha256']) || !preg_match('/\A[a-f0-9]{64}\z/D',$entry['resident_sha256'])) throw new RuntimeException('Invalid or duplicate provenance membership.');
            $last=$entry['resident_id'];$members[$last]=$entry['resident_sha256'];
        }
        // Fixed serialization: transport key order cannot change the approved digest.
        $canonical=['format'=>$manifest['format'],'target'=>$manifest['target'],'dataset_sha256'=>$manifest['dataset_sha256'],
            'verification_receipt_sha256'=>$manifest['verification_receipt_sha256'],'residents'=>$manifest['residents']];
        $digest=hash('sha256',json_encode($canonical,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
        if ($independentVerifier($digest,$manifest['target'],$manifest['dataset_sha256'],$manifest['verification_receipt_sha256'])!==true) throw new RuntimeException('Synthetic provenance authority refused.');
        return new self($digest,$manifest['target'],$members);
    }
    public function ids(): array { return array_keys($this->members); }
    public static function connectionTarget(PDO $pdo): string
    {
        $identity=$pdo->query('SELECT DATABASE() AS db,@@hostname AS host,@@server_id AS server_id,@@port AS port')->fetch(PDO::FETCH_ASSOC);
        if (!is_array($identity) || !is_string($identity['db']??null) || $identity['db']==='' || !is_string($identity['host']??null) || $identity['host']===''
            || !ctype_digit((string)($identity['server_id']??'')) || !ctype_digit((string)($identity['port']??''))) throw new RuntimeException('Provenance target identity unavailable.');
        return 'sha256:'.hash('sha256',json_encode([$identity['db'],$identity['host'],(string)$identity['server_id'],(string)$identity['port']],JSON_THROW_ON_ERROR));
    }
    public function assertTarget(mixed $verifiedTarget): void
    {
        if (!is_string($verifiedTarget) || !hash_equals($this->target,$verifiedTarget)) throw new RuntimeException('Synthetic provenance target mismatch.');
    }
    public function assertResident(array $resident): void
    {
        $expected=$this->members[(int)($resident['id']??0)]??null;
        if ($expected===null || !hash_equals($expected,DemoAccountPolicy::fingerprint($resident))) throw new RuntimeException('Resident outside verified synthetic provenance or changed.');
    }
}
