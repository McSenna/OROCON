<?php
declare(strict_types=1);
require_once __DIR__.'/DocumentFinanceService.php';

/** Only the server composition supplies these grants. A ledger adapter must be
 * separately accepted; an arbitrary reference/client Boolean cannot settle money.
 */
final class UnifiedServerAuthority implements DocumentPhysicalCashierAuthority
{
    public static function fromConfiguration(array $configuration): self
    {
        $ledger=null;
        if (array_key_exists('document_ledger',$configuration)) {
            require_once __DIR__.'/DocumentLedgerInbox.php';
            if (!is_array($configuration['document_ledger'])) throw new RuntimeException('DOCUMENT_LEDGER_POLICY_INVALID');
            $synthetic=($configuration['environment']??null)==='isolated-development';
            if (!$synthetic && !in_array($configuration['environment']??null,['genuine-development','official-release'],true)
                && !isset($configuration['_official_release'])) throw new RuntimeException('DOCUMENT_LEDGER_RUNTIME_NOT_ADMITTED');
            if (($configuration['document_ledger']['contract']??null)==='document-cashier-export.v1') {
                require_once __DIR__.'/DocumentCashierExport.php';
                $inbox=new DocumentCashierExport($configuration['document_ledger'],$synthetic);
            } else {
                $inbox=new DocumentLedgerInbox($configuration['document_ledger'],$synthetic);
            }
            $ledger=$inbox->resolve(...);
        }
        $cashier=$configuration['document_cashier']??null;
        if($cashier!==null){
            if(!is_array($cashier)||($cashier['contract']??null)!=='document-physical-cashier.v1'
                ||($cashier['approved']??null)!==true
                ||($cashier['synthetic_only']??null)!==(($configuration['environment']??null)==='isolated-development')
                ||!in_array($configuration['environment']??null,['isolated-development','genuine-development','official-release'],true)
                ||!is_string($cashier['approval_reference']??null)||!preg_match('/^[A-Za-z0-9][A-Za-z0-9._:\/-]{0,119}$/D',$cashier['approval_reference'])
                ||!is_string($cashier['approval_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$cashier['approval_sha256'])
                ||!is_int($cashier['expires_at']??null)||$cashier['expires_at']<=time())throw new RuntimeException('DOCUMENT_CASHIER_POLICY_INVALID');
        }
        return new self($configuration['staff_capabilities']??[],$ledger,$configuration['approved_service_policies']??[],$cashier);
    }
    public function __construct(private readonly array $grants=[],private readonly ?Closure $ledger=null,private readonly array $policies=[],private readonly ?array $cashier=null) {}
    public function cashierPolicy(): ?string
    {
        if($this->cashier===null)return null;
        if($this->cashier['expires_at']<=time())throw new DocumentWorkflowException('Cashier policy expired. No collection was recorded.',503);
        return $this->cashier['approval_reference'];
    }
    public function permits(int $actor,string $capability): bool
    {return in_array($capability,$this->grants[(string)$actor]??[],true);}
    public function policy(string $reference,string $capability):bool
    {return in_array($reference,$this->policies[$capability]??[],true);}
    public function payment(string $reference): ?array
    {return $this->ledger===null?null:($this->ledger)($reference);}
}
