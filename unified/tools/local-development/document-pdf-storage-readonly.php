<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(78);
require_once __DIR__.'/../../backend/integration/Profile.php';
$c=Module01AProfile::config();if($c['environment']!=='isolated-development'||$c['db_port']!==33975||$c['production_enabled']!==false||$c['provider_dispatch_enabled']!==false)exit(78);
$db=Module01AProfile::db();Module01AProfile::verify($db);
$v=json_decode(file_get_contents(dirname(getenv('OROCONNECT_UNIFIED_CONFIG')).'/document-pdf-acceptance-r1/REQUESTS.PRIVATE.json'),true,8,JSON_THROW_ON_ERROR);
if(($v['fictional_only']??null)!==true||count($v['request_ids']??[])!==3)exit(78);
$db->exec('SET SESSION TRANSACTION READ ONLY');$db->beginTransaction();$rows=[];
try{foreach($v['request_ids']as $id){
 if(!is_int($id))throw new RuntimeException();
 $s=$db->prepare('SELECT r.status,r.document_type,r.user_id,h.current_artifact_id,h.approved_artifact_id,a.pdf_content,a.pdf_sha256,a.draft_content,a.draft_sha256 FROM document_requests r JOIN document_pdf_heads h ON h.request_id=r.id JOIN document_pdf_artifacts a ON a.id=h.current_artifact_id WHERE r.id=?');$s->execute([$id]);$a=$s->fetch(PDO::FETCH_ASSOC);if(!$a)throw new RuntimeException();
 $s=$db->prepare('SELECT event_type,metadata_json FROM document_pdf_events WHERE request_id=?');$s->execute([$id]);$counts=[];$draftViewed=false;foreach($s->fetchAll(PDO::FETCH_ASSOC)as $event){$kind=$event['event_type'];$counts[$kind]=($counts[$kind]??0)+1;$meta=json_decode($event['metadata_json'],true,16,JSON_THROW_ON_ERROR);if($kind==='review_opened'&&($meta['approved']??null)===false&&($meta['view_sha256']??null)===$a['draft_sha256'])$draftViewed=true;}
 $s=$db->prepare("SELECT COUNT(*) FROM user_notifications WHERE user_id=? AND title='Document ready for pickup' AND message LIKE ?");$s->execute([$a['user_id'],'%request #'.$id.' %']);$notices=(int)$s->fetchColumn();
 $checks=['current_approved_revision'=>$a['current_artifact_id']===$a['approved_artifact_id'],'prepared_status'=>$a['status']==='ready_for_pickup','approved_storage_integrity'=>hash_equals($a['pdf_sha256'],hash('sha256',$a['pdf_content'])),'draft_storage_integrity'=>hash_equals($a['draft_sha256'],hash('sha256',$a['draft_content'])),'actual_draft_opened_before_approval'=>$draftViewed,'one_generation'=>($counts['generated']??0)===1,'one_manual_content_approval'=>($counts['approved']??0)===1,'print_request_audited'=>($counts['print_requested']??0)>=1,'download_audited'=>($counts['download_requested']??0)>=1,'one_owned_pickup_notification'=>$notices===1];
 if(in_array(false,$checks,true))throw new RuntimeException('STORED_PDF_ACCEPTANCE_FAILED');$rows[]=['request_id'=>$id,'document_type'=>$a['document_type'],'checks'=>$checks,'event_counts'=>$counts,'pdf_sha256'=>$a['pdf_sha256']];
}$db->rollBack();echo json_encode(['status'=>'ACTUAL_ISOLATED_PDF_STORAGE_AUDIT_AND_NOTIFICATION_PASS','cases'=>$rows,'snapshot_consistent'=>true,'database_writes'=>0,'resident_values_printed'=>false,'physical_printed'=>false,'production_changed'=>false]),PHP_EOL;}
catch(Throwable){if($db->inTransaction())$db->rollBack();echo '{"status":"PDF_STORAGE_STOP_PRESERVE","database_writes":0}',PHP_EOL;exit(1);}
