<?php
declare(strict_types=1);
// Actual PDF bytes and SQLite memory only; no HTTP,MySQL,mail or official issuance.
if(PHP_SAPI!=='cli'||extension_loaded('pdo_mysql'))exit(78);
require_once __DIR__.'/../services/DocumentPdfWorkflow.php';
require_once __DIR__.'/../migrations/UnifiedDocumentSchema.php';
require_once __DIR__.'/../migrations/UnifiedServicePolicySchema.php';
require_once __DIR__.'/../migrations/DocumentPdfSchema.php';
require_once __DIR__.'/../vendor/tecnickcom/tcpdf/tcpdf_parser.php';
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$db->exec('PRAGMA foreign_keys=ON');$n=0;
function okPdf(bool $v,string $name):void{global $n;if(!$v)throw new RuntimeException('PDF_TEST_FAILED:'.$name);$n++;}
function denyPdf(Closure $f,int $status,string $name):void{try{$f();}catch(DocumentWorkflowException $e){okPdf($e->httpStatus===$status,$name);return;}throw new RuntimeException('EXPECTED_PDF_DENIAL:'.$name);}
$db->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,role TEXT,verification_status TEXT);INSERT INTO users VALUES(1,'admin','verified'),(2,'resident','verified'),(3,'admin','verified'),(4,'admin','verified')");
$db->exec("CREATE TABLE residents(id INTEGER PRIMARY KEY,user_id INTEGER,first_name TEXT,middle_name TEXT,last_name TEXT,suffix TEXT,birthdate TEXT,house_no TEXT,purok TEXT,address TEXT,masterlist_status TEXT,verification_status TEXT);INSERT INTO residents VALUES(1,2,'ANA','','FICTIONAL','','1990-01-23','12','2','FICTIONAL STREET','active','verified')");
$db->exec('CREATE TABLE document_requests(id INTEGER PRIMARY KEY,user_id INTEGER,resident_id INTEGER,document_type TEXT,purpose TEXT,status TEXT)');
$db->exec('CREATE TABLE business_clearance_details(id INTEGER PRIMARY KEY,document_request_id INTEGER,application_type TEXT,business_name TEXT,business_location TEXT,owner_manager TEXT,postal_address TEXT,created_at TEXT,updated_at TEXT)');
$db->exec('CREATE TABLE admin_action_audit_logs(id INTEGER PRIMARY KEY,action_type TEXT,actor_user_id INTEGER,target_user_id INTEGER,metadata_json TEXT)');
foreach([UnifiedDocumentSchema::statements('sqlite'),UnifiedServicePolicySchema::statements('sqlite'),DocumentPdfSchema::statements('sqlite')]as $group)foreach($group as $sql)$db->exec($sql);
$policy=['approved'=>true,'synthetic_only'=>true,'version'=>'FICTIONAL-PDF-v1','approval_ref'=>'FICTIONAL-ONLY','approval_sha256'=>str_repeat('a',64),'expires_at'=>time()+3600,'services'=>[]];
$pdfPolicy=['contract'=>'document-pdf-review.v1','approved'=>true,'synthetic_only'=>true,'generation_actor_id'=>1,'approval_reference'=>'FICTIONAL-NOT-INSTITUTIONAL','approval_sha256'=>str_repeat('b',64),'expires_at'=>time()+3600,'templates'=>[]];
foreach(DocumentServicePolicy::TEMPLATES as $type=>$template){$pin=hash_file('sha256',__DIR__.'/../templates/'.$template);$policy['services'][$type]=['required_resident_fields'=>['first_name','last_name'],'supporting_requirements'=>[],'proof_codes'=>['fictional-proof'],'processing_required'=>false,'pickup_required'=>false,'representatives_allowed'=>false,'automatic_approval_enabled'=>false,'printable_statuses'=>['approved','ready_for_pickup','released'],'template'=>$template,'template_sha256'=>$pin,'signatory_approval_ref'=>'FICTIONAL-TEST-ONLY'];$pdfPolicy['templates'][$type]=['sha256'=>$pin,'paper'=>'A4','calendar_year'=>2026,'content_approval_reference'=>'FICTIONAL-NOT-OFFICIAL-APPROVAL','static_control_number_semantics'=>'approved-form-code'];}
$authority=new UnifiedServerAuthority([1=>['documents.review','documents.print'],4=>['documents.review']]);$p=new DocumentServicePolicy($policy,true);$compliance=new DocumentComplianceService($db,$p,$authority);$service=new DocumentPdfWorkflow($db,$compliance,$authority,$pdfPolicy,true);
$cases=[];$id=0;
foreach(array_keys(DocumentServicePolicy::TEMPLATES)as $type){$id++;$db->prepare('INSERT INTO document_requests VALUES(?,2,1,?,?,?)')->execute([$id,$type,'FICTIONAL PDF PURPOSE','approved']);if($type==='Barangay Business Clearance')$db->prepare("INSERT INTO business_clearance_details VALUES(?,?,'new','FICTIONAL STORE','FICTIONAL STREET','ANA FICTIONAL','FICTIONAL POSTAL',NULL,NULL)")->execute([$id,$id]);$db->prepare("INSERT INTO document_request_fees VALUES(?,NULL,NULL,'PHP','2026-12-10')")->execute([$id]);$db->beginTransaction();$compliance->bindCreatedRequest($id,$p->sha256);$db->commit();
 denyPdf(fn()=>$service->generate(2,$id,'resident_denied_0001'),403,'resident generation denied');denyPdf(fn()=>$service->view(3,$id),403,'undesignated admin denied');
 $a=$service->generate(1,$id,'generate_fixture_000'.$id);okPdf($a['state']==='draft'&&$a['revision']===1,'draft generated');$draft=$service->file(1,$id,$a['artifact_id']);okPdf(str_contains($draft['content'],'DRAFT - NOT FOR ISSUANCE'),'draft watermark');
 okPdf(is_array((new TCPDF_PARSER($draft['content'],['die_for_errors'=>false,'ignore_filter_decoding_errors'=>true]))->getParsedData()),'real draft PDF parser');
 denyPdf(fn()=>$service->output(1,$id,$a['artifact_id'],$a['pdf_sha256'],'print','premature_print_000'.$id),409,'draft output denied');
 $again=$service->generate(1,$id,'generate_fixture_000'.$id);okPdf($again['artifact_id']===$a['artifact_id']&&$again['replayed'],'generation exactly once');
 denyPdf(fn()=>$service->decide(1,$id,$a['artifact_id'],str_repeat('0',64),'approve','FICTIONAL','stale_pdf_review_000'.$id),409,'stale digest denied');
 $db->beginTransaction();$approved=$service->decide(1,$id,$a['artifact_id'],$a['pdf_sha256'],'approve','FICTIONAL REVIEW','approve_fixture_000'.$id);okPdf($db->inTransaction(),'caller transaction retained');$db->commit();okPdf($approved['state']==='approved','manual PDF approval');
 denyPdf(fn()=>$service->file(4,$id,$a['artifact_id']),403,'unwatermarked approved preview requires print authority');
 $view=$service->file(1,$id,$a['artifact_id']);$print=$service->output(1,$id,$a['artifact_id'],$a['pdf_sha256'],'print','actual_print_intent_'.$id);$download=$service->output(1,$id,$a['artifact_id'],$a['pdf_sha256'],'download','actual_download_000'.$id);
 okPdf($view['content']===$print['content']&&$print['content']===$download['content'],'approved preview print download exact bytes');okPdf(!str_contains($view['content'],'DRAFT - NOT FOR ISSUANCE'),'approved copy retains base only');
 okPdf(hash('sha256',$view['content'])===$a['pdf_sha256'],'retained approved digest');okPdf(is_array((new TCPDF_PARSER($view['content'],['die_for_errors'=>false,'ignore_filter_decoding_errors'=>true]))->getParsedData()),'approved actual PDF parses');
 $events=(int)$db->query('SELECT COUNT(*) FROM document_pdf_events')->fetchColumn();$service->output(1,$id,$a['artifact_id'],$a['pdf_sha256'],'print','actual_print_intent_'.$id);okPdf((int)$db->query('SELECT COUNT(*) FROM document_pdf_events')->fetchColumn()===$events,'output retry idempotent');
 denyPdf(fn()=>$service->generate(1,$id,'overwrite_approved_'.$id,$a['artifact_id']),409,'approved artifact cannot be overwritten');
 $db->exec("UPDATE residents SET first_name='CHANGED' WHERE id=1");$copy=$service->output(1,$id,$a['artifact_id'],$a['pdf_sha256'],'print','reprint_retained_00'.$id);okPdf($copy['content']===$view['content'],'profile edits never silently alter approved reprint');$db->exec("UPDATE residents SET first_name='ANA' WHERE id=1");
 $cases[]=['document_type'=>$type,'automatic_fields'=>array_keys($a['fields']),'pdf_parser'=>'PASS','preview_output_bytes_equal'=>true,'physical_printed'=>false,'sha256'=>$a['pdf_sha256']];
 if(getenv('ORO_PDF_EVIDENCE_DIR')){$out=getenv('ORO_PDF_EVIDENCE_DIR');if(!is_dir($out)||str_contains($out,'..'))throw new RuntimeException();file_put_contents($out.'/fictional-'.$id.'-approved.pdf',$view['content']);file_put_contents($out.'/fictional-'.$id.'-draft.pdf',$draft['content']);}
}
function newPdfRequest(int $id,string $name='ANA',?string $birth='1990-01-23'):void{global $db,$compliance,$p;
 $db->prepare('UPDATE residents SET first_name=?,birthdate=? WHERE id=1')->execute([$name,$birth]);
 $db->prepare("INSERT INTO document_requests VALUES(?,2,1,'Barangay Certification','FICTIONAL PDF PURPOSE','approved')")->execute([$id]);
 $db->prepare("INSERT INTO document_request_fees VALUES(?,NULL,NULL,'PHP','2026-12-10')")->execute([$id]);
 $db->beginTransaction();$compliance->bindCreatedRequest($id,$p->sha256);$db->commit();
}
newPdfRequest(4,'ANA',null);denyPdf(fn()=>$service->generate(1,4,'missing_birthdate_0004'),422,'missing stored birthdate blocked');
okPdf((int)$db->query('SELECT COUNT(*) FROM document_pdf_artifacts WHERE request_id=4')->fetchColumn()===0,'missing fields retain no blank PDF');
newPdfRequest(5,str_repeat('VERY LONG NAME ',40));denyPdf(fn()=>$service->generate(1,5,'overflow_name_00005'),422,'long name flagged rather than truncated');
newPdfRequest(6,'测试');denyPdf(fn()=>$service->generate(1,6,'unicode_name_000006'),422,'unsupported font repertoire flagged without substitution');
newPdfRequest(7);$a=$service->generate(1,7,'correctable_draft_07');
denyPdf(fn()=>$service->decide(1,7,$a['artifact_id'],$a['pdf_sha256'],'approve','FICTIONAL','unopened_approval_07'),409,'actual PDF must be opened before approval');
$service->file(1,7,$a['artifact_id']);$db->exec("UPDATE residents SET first_name='CORRECTED' WHERE id=1");
denyPdf(fn()=>$service->decide(1,7,$a['artifact_id'],$a['pdf_sha256'],'approve','FICTIONAL','changed_context_007'),409,'changed source blocks stale content approval');
denyPdf(fn()=>$service->generate(1,7,'no_correction_role_07',$a['artifact_id'],true,'FICTIONAL SOURCE CORRECTION'),403,'source refresh requires explicit correction capability');
$correctAuthority=new UnifiedServerAuthority([1=>['documents.review','documents.print','documents.correct_snapshot']]);
$corrector=new DocumentPdfWorkflow($db,new DocumentComplianceService($db,$p,$correctAuthority),$correctAuthority,$pdfPolicy,true);
$fixed=$corrector->generate(1,7,'authorized_correct_07',$a['artifact_id'],true,'FICTIONAL SOURCE CORRECTION');
okPdf($fixed['revision']===2&&$fixed['fields']['first_name']==='CORRECTED','audited authoritative correction creates next revision');
denyPdf(fn()=>$service->file(1,7,$a['artifact_id']),409,'superseded draft is not the current preview');
okPdf((int)$db->query('SELECT COUNT(*) FROM document_pdf_artifacts WHERE request_id=7')->fetchColumn()===2,'correction preserves prior artifacts');
$corrector->file(1,7,$fixed['artifact_id']);$corrector->decide(1,7,$fixed['artifact_id'],$fixed['pdf_sha256'],'approve','FICTIONAL CORRECTED REVIEW','approve_corrected_07');
okPdf($corrector->view(1,7)['artifact']['state']==='approved','corrected source review can be manually approved');
newPdfRequest(8);$db->exec("CREATE TRIGGER fail_pdf_audit BEFORE INSERT ON admin_action_audit_logs BEGIN SELECT RAISE(ABORT,'FICTIONAL AUDIT FAILURE'); END");
try{$service->generate(1,8,'audit_failure_00008');throw new RuntimeException('EXPECTED_AUDIT_FAILURE');}catch(PDOException){okPdf(true,'audit fault surfaces');}
okPdf((int)$db->query('SELECT COUNT(*) FROM document_pdf_artifacts WHERE request_id=8')->fetchColumn()===0,'audit fault rolls back retained bytes');
okPdf((int)$db->query('SELECT COUNT(*) FROM document_pdf_heads WHERE request_id=8')->fetchColumn()===0,'audit fault rolls back head and event');$db->exec('DROP TRIGGER fail_pdf_audit');
newPdfRequest(9,'ANA','2099-01-01');denyPdf(fn()=>$service->generate(1,9,'future_birthdate_009'),422,'future birthdate is clearly flagged');
newPdfRequest(10);$a=$service->generate(1,10,'reject_draft_000010');$service->decide(1,10,$a['artifact_id'],$a['pdf_sha256'],'reject','FICTIONAL REJECTION','reject_decision_0010');
okPdf($service->view(1,10)['artifact']===null,'rejected draft removed from current issuance');
denyPdf(fn()=>$service->output(1,10,$a['artifact_id'],$a['pdf_sha256'],'print','rejected_output_0010'),409,'rejected draft cannot print');
$replacement=$service->generate(1,10,'replacement_after_reject_10');okPdf($replacement['revision']===2,'replacement after rejection retains monotonic revision');
newPdfRequest(11);$staleYear=$pdfPolicy;foreach($staleYear['templates']as &$entry)$entry['calendar_year']=2025;unset($entry);
$wrongYear=new DocumentPdfWorkflow($db,$compliance,$authority,$staleYear,true);denyPdf(fn()=>$wrongYear->generate(1,11,'wrong_template_year_11'),409,'static template year never silently carried forward');
okPdf(DocumentPdfWorkflow::hasRetainedPdf($db,1),'approved revision blocks mutable legacy fallback');
okPdf(DocumentPdfWorkflow::hasRetainedPdf($db,10),'rejected revision history blocks mutable legacy fallback');
okPdf(!DocumentPdfWorkflow::hasRetainedPdf(new PDO('sqlite::memory:'),1),'unmigrated legacy database remains compatible');
foreach([['approved',false],['synthetic_only',false],['expires_at',0]]as [$k,$v]){$bad=$pdfPolicy;$bad[$k]=$v;denyPdf(fn()=>new DocumentPdfWorkflow($db,$compliance,$authority,$bad,true),503,'private PDF policy deny');}
$db->exec("UPDATE document_pdf_artifacts SET pdf_content='CORRUPT' WHERE request_id=1");$a=$service->view(1,1)['artifact'];denyPdf(fn()=>$service->file(1,1,$a['artifact_id']),503,'artifact corruption blocked');
okPdf(count(DocumentPdfSchema::statements('mysql'))===3,'three additive migration statements only');
echo json_encode(['status'=>'PASS','checks'=>$n,'cases'=>$cases,'database'=>'SQLite memory only','native_concurrency_tested'=>false,'physical_printed'=>false,'production_changed'=>false,'network_calls'=>0]),PHP_EOL;
