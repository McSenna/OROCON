from pathlib import Path
r=Path(__file__).resolve().parents[1]
def edit(path,old,new):
 p=r/path;s=p.read_text(encoding='utf-8');assert old in s,(path,old[:70]);p.write_text(s.replace(old,new),encoding='utf-8',newline='\n')
p=r/'backend/controllers/DocumentController.php';s=p.read_text(encoding='utf-8');start=s.index("            $pdo=getDatabase();",s.index('public static function getDocumentTypes'))
end=s.index("            jsonResponse(true,'Document types loaded.'",start)
s=s[:start]+'''            require_once __DIR__.'/../services/DocumentServiceCatalog.php';
            $policy=null;
            try{$policy=DocumentServicePolicy::fromConfiguration(UnifiedDevelopment::configuration());}catch(Throwable){/* Await institutional policy. */}
            $requestable=DocumentServiceCatalog::read(getDatabase(),$policy);
'''+s[end:];p.write_text(s,encoding='utf-8',newline='\n')
edit('backend/services/DocumentWorkflowService.php', '            if($expectedFeeVersion!==null && !hash_equals', "            if(defined('OROCONNECT_UNIFIED_ACTIVE')&&OROCONNECT_UNIFIED_ACTIVE===true&&$expectedFeeVersion===null)throw new DocumentWorkflowException('Review the current fee quote before submitting.',409);\n            if($expectedFeeVersion!==null && !hash_equals")
edit('frontend/src/admin/documents/WalkInDocumentModal.race.test.jsx', ': { document_types: typeRows }', ": { document_types: typeRows.map(t => ({ ...t, fee: { id: 'f'.repeat(32), amount_centavos: 12500 }, policy: { configured: true, version: 'FICTIONAL', sha256: 'a'.repeat(64), supporting_requirements: [] } })) }")
edit('frontend/src/pages/DocumentFinance.race.test.jsx', ": { receipts: [] } } }))", ": path === '/services/document-review' ? { policy: { configured: true, version: 'FICTIONAL', proof_codes: ['fixture_seen'], supporting_requirements: [{ id: 'fixture', label: 'Synthetic original' }] }, review_history: [], latest_checks: { processing: { id: 'c'.repeat(32), outcome: 'verified', current_context: true } } } : { receipts: [] } } }))")
edit('frontend/src/pages/DocumentFinance.jsx', "  const [ledger, setLedger]", "  const processingReady = review?.latest_checks?.processing?.outcome === 'verified' && review.latest_checks.processing.current_context === true\n  const [ledger, setLedger]")
edit('frontend/src/pages/DocumentFinance.jsx', 'disabled={busy || mutationBlocked || !summary || !ledger}', 'disabled={busy || mutationBlocked || !summary || !processingReady || !ledger}')
print('FINAL_SOURCE_EDITS_NO_RUNTIME')
