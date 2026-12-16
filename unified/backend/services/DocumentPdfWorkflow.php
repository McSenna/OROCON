<?php
declare(strict_types=1);
require_once __DIR__.'/DocumentComplianceService.php';
require_once __DIR__.'/DocumentResidentProfile.php';
require_once __DIR__.'/DocumentServiceTransaction.php';
require_once __DIR__.'/TemplatePreviewService.php';
require_once __DIR__.'/UnifiedServerAuthority.php';
require_once __DIR__.'/VerificationService.php';
/** Retained PDFs with independent manual content review. Eligibility approval is unchanged.
 * No default policy, template wording/signatory, migration, public file or resident edit.
 */
final class DocumentPdfWorkflow
{
 /** Retained revisions must not silently fall back to mutable legacy output,
  * including after a configuration rollback. This performs no schema changes. */
 public static function hasRetainedPdf(PDO $db,int $id):bool{
  $driver=$db->getAttribute(PDO::ATTR_DRIVER_NAME);
  $sql=match($driver){'mysql'=>"SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='document_pdf_heads'",'sqlite'=>"SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='document_pdf_heads'",default=>throw new DocumentWorkflowException('PDF custody lookup is unavailable.',503)};
  if((int)$db->query($sql)->fetchColumn()===0)return false;
  $s=$db->prepare('SELECT last_revision FROM document_pdf_heads WHERE request_id=?');$s->execute([$id]);return (int)$s->fetchColumn()>0;
 }
 public function __construct(private readonly PDO $db,private readonly DocumentComplianceService $compliance,private readonly DocumentFinanceAuthority $authority,private readonly array $policy,private readonly bool $synthetic){self::validatePolicy($policy,$synthetic);}
 public static function validatePolicy(array $p,bool $synthetic):void{
  if(($p['contract']??null)!=='document-pdf-review.v1'||($p['approved']??null)!==true||($p['synthetic_only']??null)!==$synthetic||!is_int($p['expires_at']??null)||$p['expires_at']<=time()
   ||!is_string($p['approval_reference']??null)||trim($p['approval_reference'])===''||!preg_match('/^[a-f0-9]{64}$/D',$p['approval_sha256']??'')||!is_array($p['templates']??null))throw new DocumentWorkflowException('Approved PDF review and retention configuration is required.',503);
  $keys=array_keys($p['templates']);$expected=array_keys(DocumentServicePolicy::TEMPLATES);sort($keys);sort($expected);if($keys!==$expected)throw new DocumentWorkflowException('PDF policy must cover the supported templates.',503);
  foreach($p['templates']as $t){if(!is_array($t)||!preg_match('/^[a-f0-9]{64}$/D',$t['sha256']??'')||($t['paper']??null)!=='A4'||!is_int($t['calendar_year']??null)||!is_string($t['content_approval_reference']??null)||trim($t['content_approval_reference'])===''||($t['static_control_number_semantics']??null)!=='approved-form-code')throw new DocumentWorkflowException('Template wording,year,paper,signatory and control-number approval are required.',503);}
 }
 public static function forRuntime(PDO $db):?self{
  if(!defined('OROCONNECT_UNIFIED_ACTIVE')||OROCONNECT_UNIFIED_ACTIVE!==true)return null;
  $c=UnifiedDevelopment::configuration();if(!isset($c['document_pdf_review']))return null;
  $authority=UnifiedServerAuthority::fromConfiguration($c);return new self($db,new DocumentComplianceService($db,DocumentServicePolicy::fromConfiguration($c),$authority),$authority,$c['document_pdf_review'],$c['environment']==='isolated-development');
 }
 public static function autoPrepare(PDO $db,int $id):?array{
  $service=self::forRuntime($db);if($service===null)return null;$actor=$service->policy['generation_actor_id']??null;
  if(!is_int($actor)||$actor<1)throw new DocumentWorkflowException('An authorized PDF generation operator is required.',503);
  try{$a=$service->generate($actor,$id,'automatic_pdf_request_'.$id);return ['state'=>'draft','artifact_id'=>$a['artifact_id']];}
  catch(DocumentWorkflowException $e){if(!in_array($e->httpStatus,[409,422],true))throw $e;VerificationService::auditLogStrict($db,'document_pdf_generation_blocked',$actor,null,['request_id'=>$id,'fields'=>$e->data,'manual_review_required'=>true]);return ['state'=>'blocked','missing_fields'=>$e->data['missing_fields']??[]];}
 }
 private static function json(mixed $v):string{return json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);}
 private static function transaction(PDO $db,Closure $work):array{
  $own=!$db->inTransaction();$save='oc_pdf_'.bin2hex(random_bytes(8));
  if($own){if(!$db->beginTransaction())throw new RuntimeException('PDF transaction unavailable.');}elseif($db->exec('SAVEPOINT '.$save)===false)throw new RuntimeException('PDF savepoint unavailable.');
  try{$v=$work();if($own){if(!$db->commit())throw new RuntimeException('PDF commit unconfirmed.');}elseif($db->exec('RELEASE SAVEPOINT '.$save)===false)throw new RuntimeException('PDF savepoint unconfirmed.');return $v;}
  catch(Throwable $e){if(!$db->inTransaction())throw new RuntimeException('PDF outcome requires reconciliation.',0,$e);if($own){if(!$db->rollBack())throw new RuntimeException('PDF rollback unconfirmed.',0,$e);}elseif($db->exec('ROLLBACK TO SAVEPOINT '.$save)===false||$db->exec('RELEASE SAVEPOINT '.$save)===false)throw new RuntimeException('PDF rollback unconfirmed.',0,$e);throw $e;}
 }
 private function q(string $sql,array $p=[]):PDOStatement{$s=$this->db->prepare($sql);$s->execute($p);return $s;}
 private function lock():string{return $this->db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';}
 private function actor(int $id,string $cap):void{
  self::validatePolicy($this->policy,$this->synthetic);$u=$this->q('SELECT role,verification_status FROM users WHERE id=?',[$id])->fetch(PDO::FETCH_ASSOC);
  if(!$u||$u['role']!=='admin'||$u['verification_status']!=='verified'||!$this->authority->permits($id,$cap))throw new DocumentWorkflowException('PDF action is not authorized.',403);
 }
 private function request(int $id):array{
  $r=$this->q('SELECT * FROM document_requests WHERE id=?'.$this->lock(),[$id])->fetch(PDO::FETCH_ASSOC);if(!$r)throw new DocumentWorkflowException('Document request not found.',404);
  if(!isset(DocumentServicePolicy::TEMPLATES[$r['document_type']]))throw new DocumentWorkflowException('A historical template and cutover approval are required.',409);
  return $r;
 }
 private function head(int $id):array{
  $sql=$this->db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?'INSERT INTO document_pdf_heads(request_id) VALUES(?) ON DUPLICATE KEY UPDATE request_id=request_id':'INSERT INTO document_pdf_heads(request_id) VALUES(?) ON CONFLICT(request_id) DO NOTHING';$this->q($sql,[$id]);
  return $this->q('SELECT * FROM document_pdf_heads WHERE request_id=?'.$this->lock(),[$id])->fetch(PDO::FETCH_ASSOC);
 }
 private function artifact(int $request,string $id):array{
  if(!preg_match('/^[a-f0-9]{32}$/D',$id))throw new DocumentWorkflowException('Invalid PDF artifact.',422);
  $a=$this->q('SELECT * FROM document_pdf_artifacts WHERE id=? AND request_id=?',[$id,$request])->fetch(PDO::FETCH_ASSOC);if(!$a)throw new DocumentWorkflowException('PDF not found.',404);return $a;
 }
 private function snapshot(array $r,bool $refresh=false):array{
  if(in_array($r['status'],['rejected'],true))throw new DocumentWorkflowException('Rejected requests cannot generate or issue a PDF.',409);
  $s=$this->compliance->snapshot($r);$context=$this->compliance->context($r);
  $profile=$context['data']['resident_fields'];$owner=$r['user_id']===null?null:$this->q('SELECT role,verification_status FROM users WHERE id=?',[$r['user_id']])->fetch(PDO::FETCH_ASSOC);
  if(($profile['masterlist_status']??null)!=='active'||($profile['verification_status']??null)!=='verified'||($r['user_id']!==null&&(!$owner||$owner['role']!=='resident'||$owner['verification_status']!=='verified')))throw new DocumentWorkflowException('An active verified resident and consistent ownership are required.',409);
  // The immutable submitted profile supplies print fields. Current context must
  // still agree with its retained request-time information before a new decision.
  $fields=$this->compliance->generationFields((int)$r['id']);$saved=$s['request_information']['resident_fields'];
  if($s['request_information']['purpose']!==$r['purpose']||$s['request_information']['business']!==$context['data']['business'])throw new DocumentWorkflowException('Request information changed after submission. An audited correction/cutover is required.',409);
  foreach($saved as $k=>$value)if(!$refresh&&($profile[$k]??null)!==$value)throw new DocumentWorkflowException('Resident information changed. Use the authorized audited correction/cutover process before approving this request.',409,['changed_field'=>$k]);
  if($refresh)$fields=array_replace($fields,DocumentResidentProfile::select($profile,$r['document_type'],$this->compliance->policy->service($r['document_type'])['required_resident_fields']));
  if($r['document_type']!=='Barangay Business Clearance'&&$context['data']['business']!==null)throw new DocumentWorkflowException('Business details are linked to a different document type.',409);
  $missing=$context['missing_fields'];$required=$r['document_type']==='Barangay Business Clearance'?['business_name','business_location','owner_manager','postal_address','application_type']:['first_name','last_name','birthdate','house_no','purok','purpose'];
  foreach($required as $k)if(!is_scalar($fields[$k]??null)||trim((string)$fields[$k])==='')$missing[]=$k;
  if($missing!==[])throw new DocumentWorkflowException('Required stored information is missing. Correct the authoritative record through the audited staff workflow.',422,['missing_fields'=>$missing]);
  return ['fields'=>$fields,'context'=>$context['sha256'],'snapshot'=>$s];
 }
 public function generate(int $actor,int $id,string $operation,?string $expectedArtifact=null,bool $refresh=false,string $reason=''):array{
  $this->actor($actor,'documents.review');self::operation($operation);
  if($refresh&&(!$this->authority->permits($actor,'documents.correct_snapshot')||mb_strlen(trim($reason))<10||mb_strlen($reason)>1000))throw new DocumentWorkflowException('An assigned correction reviewer and a documented reason are required.',403);
  return self::transaction($this->db,function()use($actor,$id,$operation,$expectedArtifact,$refresh,$reason):array{
   $r=$this->request($id);$h=$this->head($id);$snap=$this->snapshot($r,$refresh);$payload=hash('sha256',self::json([$actor,$id,$operation,$expectedArtifact,$snap['context'],$refresh,$reason]));
   $old=$this->q('SELECT * FROM document_pdf_artifacts WHERE operation_key=?',[hash('sha256',$operation)])->fetch(PDO::FETCH_ASSOC);
   if($old){if((int)$old['request_id']!==$id||$old['payload_sha256']!==$payload)throw new DocumentWorkflowException('PDF operation conflicts with a retained artifact.',409);return $this->summary($old,$h)+['replayed'=>true];}
   if($h['current_artifact_id']!==$expectedArtifact)throw new DocumentWorkflowException('PDF review changed. Reload before generating a replacement.',409);
   if($h['approved_artifact_id']!==null)throw new DocumentWorkflowException('An approved PDF cannot be overwritten. An authorized revocation/reissue procedure is required.',409);
   $date=DocumentPrintPolicy::issueDate();$type=$r['document_type'];$t=$this->policy['templates'][$type];$service=$this->compliance->policy->service($type);
   $bytes=file_get_contents(__DIR__.'/../templates/'.$service['template']);
   if(!is_string($bytes)||!hash_equals($t['sha256'],hash('sha256',$bytes))||!hash_equals($service['template_sha256'],$t['sha256'])||(int)$date->format('Y')!==$t['calendar_year'])throw new DocumentWorkflowException('Approved template/year binding changed. No date or wording is inferred.',409);
   $f=$snap['fields'];$f['full_name']=implode(' ',array_filter(array_map(fn($k)=>trim((string)($f[$k]??'')),['first_name','middle_name','last_name','suffix']),fn($v)=>$v!==''));
   if($type!=='Barangay Business Clearance'){
    try{$f['age']=DocumentPrintPolicy::ageOn($f['birthdate'],$date);}
    catch(InvalidArgumentException){throw new DocumentWorkflowException('Stored birthdate is invalid for the retained issue date. Correct the authoritative resident record.',422,['missing_fields'=>['valid_birthdate']]);}
   }
   try{$pdf=match($type){'Barangay Certification'=>TemplatePreviewService::renderCertificationPdf($f,$date),'Certificate of Indigency'=>TemplatePreviewService::renderIndigencyPdf($f,$date),'Barangay Business Clearance'=>TemplatePreviewService::renderBusinessClearancePdf($f,$date)};}
   catch(DocumentPrintLayoutException $e){throw new DocumentWorkflowException('Stored text does not fit the approved layout. No value was truncated or replaced.',422,['layout_field'=>$e->field]);}
   $content=$pdf['content'];$draft=TemplatePreviewService::draftReviewCopy($content);
   if($this->synthetic)$content=TemplatePreviewService::draftReviewCopy($content,true);
   if(strlen($content)>2097152||strlen($draft)>2097152)throw new DocumentWorkflowException('PDF exceeds its supported bound.',413);
   $artifact=bin2hex(random_bytes(16));$revision=(int)$h['last_revision']+1;$meta=['contract'=>'document-pdf-snapshot.v1','reference'=>sprintf('DOC-%08d',$id),'document_type'=>$type,'issue_date'=>$pdf['issue_date'],'fields'=>$f,'paper'=>'A4','template_sha256'=>$t['sha256'],'content_approval_reference'=>$t['content_approval_reference'],'context_sha256'=>$snap['context'],'used_authoritative_refresh'=>$refresh,'correction_reason'=>$refresh?trim($reason):null,'physical_printed'=>false];
   $this->q('INSERT INTO document_pdf_artifacts(id,request_id,revision,operation_key,payload_sha256,context_sha256,pdf_sha256,draft_sha256,pdf_content,draft_content,metadata_json,generated_by,generated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)',[$artifact,$id,$revision,hash('sha256',$operation),$payload,$snap['context'],hash('sha256',$content),hash('sha256',$draft),$content,$draft,self::json($meta),$actor,gmdate('Y-m-d H:i:s')]);
   $this->q('UPDATE document_pdf_heads SET current_artifact_id=?,last_revision=? WHERE request_id=?',[$artifact,$revision,$id]);$this->event($actor,$id,$artifact,'generated',$operation.'-event',$payload,['revision'=>$revision,'pdf_sha256'=>hash('sha256',$content),'authoritative_profile_refreshed'=>$refresh,'correction_reason'=>$refresh?trim($reason):null]);
   return $this->summary($this->artifact($id,$artifact),$this->head($id))+['replayed'=>false];
  });
 }
 private static function operation(string $v):void{if(!preg_match('/^[A-Za-z0-9_-]{16,96}$/D',$v))throw new DocumentWorkflowException('A stable PDF operation ID is required.',422);}
 private function summary(array $a,array $h):array{$m=json_decode($a['metadata_json'],true,24,JSON_THROW_ON_ERROR);return ['artifact_id'=>$a['id'],'revision'=>(int)$a['revision'],'request_id'=>(int)$a['request_id'],'reference'=>$m['reference'],'issue_date'=>$m['issue_date'],'document_type'=>$m['document_type'],'paper'=>$m['paper'],'fields'=>$m['fields'],'pdf_sha256'=>$a['pdf_sha256'],'state'=>$h['approved_artifact_id']===$a['id']?'approved':($h['current_artifact_id']===$a['id']?'draft':'superseded'),'physical_printed'=>false];}
 private function event(int $actor,int $id,string $artifact,string $kind,string $operation,string $payload,array $metadata):void{
  $this->q('INSERT INTO document_pdf_events(id,request_id,artifact_id,actor_id,event_type,operation_key,payload_sha256,metadata_json,created_at) VALUES(?,?,?,?,?,?,?,?,?)',[bin2hex(random_bytes(16)),$id,$artifact,$actor,$kind,hash('sha256',$operation),$payload,self::json($metadata),gmdate('Y-m-d H:i:s')]);
  VerificationService::auditLogStrict($this->db,'document_pdf_'.$kind,$actor,null,['request_id'=>$id,'artifact_id'=>$artifact]+$metadata);
 }
 public function view(int $actor,int $id):array{
  $this->actor($actor,'documents.review');return self::transaction($this->db,function()use($id):array{
   $this->request($id);$h=$this->head($id);return ['request_id'=>$id,'artifact'=>$h['current_artifact_id']===null?null:$this->summary($this->artifact($id,$h['current_artifact_id']),$h),'history'=>$this->q('SELECT event_type,created_at FROM document_pdf_events WHERE request_id=? ORDER BY created_at,id',[$id])->fetchAll(PDO::FETCH_ASSOC),'physical_printed'=>false];
  });
 }
 public function decide(int $actor,int $id,string $artifact,string $sha,string $decision,string $reason,string $operation):array{
  $this->actor($actor,'documents.review');self::operation($operation);if(!in_array($decision,['approve','reject'],true)||trim($reason)===''||mb_strlen($reason)>1000)throw new DocumentWorkflowException('A reasoned PDF review decision is required.',422);
  return self::transaction($this->db,function()use($actor,$id,$artifact,$sha,$decision,$reason,$operation):array{
   $r=$this->request($id);$h=$this->head($id);$a=$this->artifact($id,$artifact);$payload=hash('sha256',self::json([$actor,$id,$artifact,$sha,$decision,$reason]));$old=$this->q('SELECT payload_sha256 FROM document_pdf_events WHERE operation_key=?',[hash('sha256',$operation)])->fetchColumn();
   if($old!==false){if($old!==$payload)throw new DocumentWorkflowException('PDF review operation conflicts.',409);return $this->summary($a,$h)+['replayed'=>true];}
   if($h['current_artifact_id']!==$artifact||!hash_equals($a['pdf_sha256'],$sha)||$h['approved_artifact_id']!==null)throw new DocumentWorkflowException('The reviewed PDF changed or was already approved.',409);
   if($decision==='approve'){
    if((int)$this->q("SELECT COUNT(*) FROM document_pdf_events WHERE artifact_id=? AND actor_id=? AND event_type='review_opened'",[$artifact,$actor])->fetchColumn()<1)throw new DocumentWorkflowException('Open the actual retained PDF before approving its content.',409);
    if(!in_array($r['status'],['approved','ready_for_pickup'],true))throw new DocumentWorkflowException('The service request must first be authorized for preparation.',409);
    $m=json_decode($a['metadata_json'],true,24,JSON_THROW_ON_ERROR);$snap=$this->snapshot($r,($m['used_authoritative_refresh']??false)===true);if(!hash_equals($a['context_sha256'],$snap['context']))throw new DocumentWorkflowException('Document context changed since generation.',409);
    $this->compliance->authorizePrint($actor,$id,DocumentServicePolicy::TEMPLATES[$r['document_type']]);$this->verifyContent($a,false);
    $this->q('UPDATE document_pdf_heads SET approved_artifact_id=? WHERE request_id=?',[$artifact,$id]);
   }else{$this->q('UPDATE document_pdf_heads SET current_artifact_id=NULL WHERE request_id=?',[$id]);}
   $this->event($actor,$id,$artifact,$decision==='approve'?'approved':'rejected',$operation,$payload,['reason'=>trim($reason),'pdf_sha256'=>$a['pdf_sha256']]);return $this->summary($a,$this->head($id))+['replayed'=>false];
  });
 }
 private function verifyContent(array $a,bool $draft):string{$bytes=$a[$draft?'draft_content':'pdf_content'];$pin=$a[$draft?'draft_sha256':'pdf_sha256'];if(!is_string($bytes)||!str_starts_with($bytes,'%PDF-')||!hash_equals($pin,hash('sha256',$bytes)))throw new DocumentWorkflowException('Retained PDF integrity failed.',503);return $bytes;}
 public function file(int $actor,int $id,string $artifact):array{
  $this->actor($actor,'documents.review');return self::transaction($this->db,function()use($actor,$id,$artifact):array{
   $r=$this->request($id);$h=$this->head($id);$a=$this->artifact($id,$artifact);if($h['current_artifact_id']!==$artifact)throw new DocumentWorkflowException('This PDF revision is no longer current.',409);
   $approved=$h['approved_artifact_id']===$artifact;
   // An approved preview exposes the same issuable bytes as output. Apply the
   // same printing authority and current eligibility checks to this GET too.
   if($approved){$this->actor($actor,'documents.print');$this->compliance->authorizePrint($actor,$id,DocumentServicePolicy::TEMPLATES[$r['document_type']]);}
   $bytes=$this->verifyContent($a,!$approved);$sha=$a[$approved?'pdf_sha256':'draft_sha256'];$this->event($actor,$id,$artifact,'review_opened',bin2hex(random_bytes(16)),hash('sha256',self::json([$actor,$id,$artifact,$sha])),['view_sha256'=>$sha,'approved'=>$approved]);return ['content'=>$bytes,'state'=>$approved?'approved':'draft','sha256'=>$sha];
  });
 }
 public function output(int $actor,int $id,string $artifact,string $sha,string $kind,string $operation):array{
  $this->actor($actor,'documents.print');self::operation($operation);if(!in_array($kind,['print','download'],true))throw new DocumentWorkflowException('Unknown output action.',422);
  return self::transaction($this->db,function()use($actor,$id,$artifact,$sha,$kind,$operation):array{
   $r=$this->request($id);$h=$this->head($id);$a=$this->artifact($id,$artifact);if($h['current_artifact_id']!==$artifact||$h['approved_artifact_id']!==$artifact||!hash_equals($a['pdf_sha256'],$sha))throw new DocumentWorkflowException('Only the current manually approved PDF may be printed or downloaded.',409);
   $this->compliance->authorizePrint($actor,$id,DocumentServicePolicy::TEMPLATES[$r['document_type']]);$bytes=$this->verifyContent($a,false);$payload=hash('sha256',self::json([$actor,$id,$artifact,$sha,$kind]));$old=$this->q('SELECT payload_sha256 FROM document_pdf_events WHERE operation_key=?',[hash('sha256',$operation)])->fetchColumn();
   if($old!==false&&$old!==$payload)throw new DocumentWorkflowException('PDF output operation conflicts.',409);
   if($old===false)$this->event($actor,$id,$artifact,$kind.'_requested',$operation,$payload,['pdf_sha256'=>$sha,'physical_print_confirmed'=>false]);
   return ['content'=>$bytes,'sha256'=>$sha,'state'=>'approved','physical_print_confirmed'=>false];
  });
 }
 public function assertReleaseReady(int $id):void{$h=$this->head($id);if($h['approved_artifact_id']===null||$h['current_artifact_id']!==$h['approved_artifact_id'])throw new DocumentWorkflowException('Manual review of the retained PDF is required before preparation or release.',409);$this->verifyContent($this->artifact($id,$h['approved_artifact_id']),false);}
}

