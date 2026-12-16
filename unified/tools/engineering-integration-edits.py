"""Explicit one-time source edits in this unified candidate; never starts services."""
from pathlib import Path
r=Path(__file__).resolve().parents[1]
def edit(path,old,new):
 p=r/path;s=p.read_text(encoding='utf-8');assert old in s,(path,old[:60]);p.write_text(s.replace(old,new),encoding='utf-8',newline='\n')
edit('backend/services/UnifiedAnalytics.php',
 'public function dashboard(int $actor,string $from,string $to): array\n    {',
 '''public function dashboard(int $actor,string $from,string $to): array
    {
        // Own a read-only consistent snapshot. Never commit a caller's transaction.
        if($this->db->inTransaction())throw new DocumentWorkflowException('Analytics requires an independent read snapshot.',409);
        if($this->db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql')$this->db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->db->beginTransaction();
        try{$v=$this->snapshot($actor,$from,$to);$this->db->commit();return $v;}
        catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    private function snapshot(int $actor,string $from,string $to):array
    {''')
edit('backend/services/UnifiedAnalytics.php',
 "'registration_intakes'=>$this->group('registration_intakes','workflow_state',$range),",
 "'registration_intakes'=>$this->group('registration_intakes','workflow_state',$range),\n            'resident_verification'=>$this->group('residents','verification_status',$range),\n            'resident_masterlist'=>$this->group('residents','masterlist_status',$range),")
edit('backend/services/UnifiedAnalytics.php',
 "return ['timezone'=>'Asia/Manila'",
 '''$s=$this->db->prepare('SELECT COUNT(*) AS records,SUM(CASE WHEN user_id IS NULL THEN 1 ELSE 0 END) AS unlinked_records FROM residents WHERE created_at>=? AND created_at<?');$s->execute($range);
        $residents=array_map('intval',$s->fetch(PDO::FETCH_ASSOC));$residents['linked_records']=$residents['records']-$residents['unlinked_records'];
        $s=$this->db->prepare("SELECT COALESCE(SUM(amount_centavos),0) FROM document_receipts WHERE created_at>=? AND created_at<?");$s->execute($range);$cash=['recorded_centavos'=>(int)$s->fetchColumn(),'refunded_centavos'=>0,'voided_centavos'=>0];
        $s=$this->db->prepare("SELECT e.kind,COALESCE(SUM(r.amount_centavos),0) AS total FROM document_receipt_events e JOIN document_receipts r ON r.id=e.receipt_id WHERE e.created_at>=? AND e.created_at<? GROUP BY e.kind");$s->execute($range);
        foreach($s->fetchAll(PDO::FETCH_ASSOC)as $event)$cash[$event['kind']==='refund'?'refunded_centavos':'voided_centavos']=(int)$event['total'];
        $cash['net_recorded_centavos']=$cash['recorded_centavos']-$cash['refunded_centavos']-$cash['voided_centavos'];
        return ['snapshot_consistent'=>true,'resident_records'=>$residents,'resident_definition'=>'Resident records created in range, grouped by current verification/masterlist state. Accounts and activity are separate cohorts; this is not a census population estimate.',
            'financial_events'=>$cash,'financial_events_definition'=>'Recorded collections and trusted reversals dated in range, independently of original receipt date. Not an official revenue statement.',
            'timezone'=>'Asia/Manila' '''.rstrip())
edit('backend/tests/unified-workflows.php',
 'CREATE TABLE residents(id $uid PRIMARY KEY,user_id $uid,created_at DATETIME)',
 "CREATE TABLE residents(id $uid PRIMARY KEY,user_id $uid,created_at DATETIME,verification_status VARCHAR(30) DEFAULT 'verified',masterlist_status VARCHAR(30) DEFAULT 'active')")
edit('backend/tests/unified-workflows.php','INSERT INTO residents VALUES(1,2,', 'INSERT INTO residents(id,user_id,created_at) VALUES(1,2,')
edit('backend/services/DocumentFinanceService.php',
 "SELECT kind FROM document_receipt_events WHERE receipt_id=?",
 "SELECT kind FROM document_receipt_events WHERE receipt_id=?") # context guard
edit('backend/services/DocumentFinanceService.php',
 "'document_kind'=>'payment_record_not_an_official_tax_receipt'];",
 "'reversal_history'=>$this->q('SELECT id,kind,reason_code,created_at FROM document_receipt_events WHERE receipt_id=? ORDER BY created_at,id',[$r['id']])->fetchAll(PDO::FETCH_ASSOC),\n            'document_kind'=>'payment_record_not_an_official_tax_receipt'];")
edit('mobile/src/types/document.ts', '  fee?: { id:', '''  policy?: { configured: boolean; version?: string; sha256?: string; required_resident_fields?: string[]; supporting_requirements?: { id: string; label: string }[]; representatives_allowed?: boolean };
  fee?: { id:''')
edit('mobile/src/screens/RequestDocumentScreen.tsx','    if (isBusinessClearance && [businessName', '''    if (!selectedType.policy?.configured || !/^[a-f0-9]{64}$/.test(selectedType.policy.sha256 ?? '') || !selectedType.fee?.id) {
      Alert.alert('Service not ready', 'Approved requirements and a current fee must be available. Reload the catalogue before requesting.');
      return;
    }
    if (isBusinessClearance && [businessName''')
edit('mobile/src/screens/RequestDocumentScreen.tsx','        document_type: selectedType.name,', '        document_type: selectedType.name,\n        expected_policy_sha256: selectedType.policy.sha256,')
edit('mobile/src/screens/RequestDocumentScreen.tsx', '      <Text style={globalStyles.label}>Document type</Text>', '''      {selectedType && <Card><Text>Requirements: {selectedType.policy?.configured ? selectedType.policy.version : 'Awaiting approved policy'}</Text>
        <Text>Fee: {selectedType.fee ? `PHP ${(selectedType.fee.amount_centavos / 100).toFixed(2)}` : 'Not configured'}</Text>
        {(selectedType.policy?.supporting_requirements ?? []).map(item => <Text key={item.id}>{item.label}</Text>)}
        <Text>Applicant information: {(selectedType.policy?.required_resident_fields ?? []).join(', ')}</Text>
        <Text>Representative collection: {selectedType.policy?.representatives_allowed ? 'Subject to approved checks' : 'Not authorized'}</Text></Card>}
      <Text style={globalStyles.label}>Document type</Text>''')
edit('frontend/src/admin/documents/WalkInDocumentModal.jsx', '    submitLock.current = true', '''    if (!selectedDocumentType?.policy?.configured || !/^[a-f0-9]{64}$/.test(selectedDocumentType.policy.sha256 ?? '') || !selectedDocumentType.fee?.id) {
      setError('Approved requirements and a current fee are required. Reload the catalogue.'); return
    }
    submitLock.current = true''')
edit('frontend/src/admin/documents/WalkInDocumentModal.jsx','        document_type_id: Number(documentTypeId),', '''        document_type_id: Number(documentTypeId),
        expected_fee_version: selectedDocumentType.fee.id,
        expected_policy_sha256: selectedDocumentType.policy.sha256,''')
edit('frontend/src/admin/documents/WalkInDocumentModal.jsx','        {selectedResident ? (', '''        {selectedDocumentType && <div><p>Requirements: {selectedDocumentType.policy?.configured ? selectedDocumentType.policy.version : 'Awaiting approved policy'}</p>
          <p>Fee: {selectedDocumentType.fee ? `PHP ${(selectedDocumentType.fee.amount_centavos / 100).toFixed(2)}` : 'Not configured'}</p>
          <ul>{(selectedDocumentType.policy?.supporting_requirements ?? []).map(v => <li key={v.id}>{v.label}</li>)}</ul></div>}
        {selectedResident ? (''')
print('SOURCE_EDITS_COMPLETED_NO_SERVICES')
