'use strict';
const fs=require('node:fs'),path=require('node:path'),os=require('node:os'),crypto=require('node:crypto');
const {session,login}=require('./http-check.cjs'),root=require('./local-root.cjs'),accounts=JSON.parse(fs.readFileSync(path.join(root,'accounts.json'))),file=path.join(root,'lifecycle-state.json');
const state=fs.existsSync(file)?JSON.parse(fs.readFileSync(file)):{},checks=[];let phase='login';
function check(name,pass){checks.push({name,pass:!!pass});if(!pass)throw Error(name);}
function save(){fs.writeFileSync(file,JSON.stringify(state,null,2));}
function good(r,label){check(label+' ['+r.status+'] '+(!r.success?r.message:''),r.status===200||r.status===201);return r.data;}
const op=()=>crypto.randomBytes(16).toString('hex'),base='http://127.0.0.1:33939/api/index.php/';
async function main(){
 const admin=await login('admin'),resident=await login('resident'),other=await login('other_resident'),cashier=await login('cashier'),finance=await login('finance');
 const printResident=await login('print_resident');const catalog=good(await resident.api('documents/types'),'resident catalog').document_types;
 if(!state.walkin){const r=good(await admin.api('residents'),'find seeded walk-in resident');const rows=Array.isArray(r)?r:r.residents;state.walkin=rows?.find(v=>v.resident_code==='LOCAL-DEMO-WALKIN')?.id;save();if(!state.walkin)throw Error('Run setup.php to seed marked walk-in fixture.');}
 for(const [i,type]of catalog.entries()){
  phase=type.name;const owner=type.name==='Certificate of Indigency'?printResident:resident;
  const key='document-'+type.id+(owner===printResident?'-print':'');
  if(!state[key]){const payload={user_id:owner===printResident?accounts.print_resident.id:accounts.resident.id,document_type_id:type.id,purpose_code:type.purpose_options[0].value,request_key:op(),expected_fee_version:type.fee.id,expected_policy_sha256:type.policy.sha256,...(type.name==='Barangay Business Clearance'?{application_type:'new',business_name:'TEST SHOP',business_location:'TEST STREET',owner_manager:'FICTIONAL RESIDENT',postal_address:'TEST STREET'}:{})};
   const r=good(await owner.api('documents/request',payload),'submit '+type.name);state[key]={id:r.request.id,payload};save();
  }
  const item=state[key],id=Number(item.id);
  check('foreign owner history hidden '+id,(await other.api('documents/history?request_id='+id)).status===404);
  check('resident history '+id,(await owner.api('documents/history?request_id='+id)).status===200);
  check('admin history '+id,(await admin.api('admin/documents/history?request_id='+id)).status===200);
  const replay=await owner.api('documents/request',item.payload);check('document idempotency '+id,replay.status===200&&replay.data.replayed===true&&Number(replay.data.request.id)===id);
  let current=good(await admin.api('admin/documents/history?request_id='+id),'read current').current_status;
  if(current==='pending'){
   const proof={request_id:id,stage:'processing',attendee_type:'resident',proof_codes:['fictional_original_seen'],requirements:{fictional_original:'seen'},expected_check_id:null,outcome:'verified',reason_code:'owner_matched',policy_ref:'LOCAL-DEMO-FEES',operation_id:'local-demo-processing-'+id};
   good(await admin.api('admin/services/requester',proof),'processing requester check');
   good(await admin.api(`admin/documents/${id}/approve`,{expected_status:'pending',admin_notes:'Local demonstration review completed'}),'administrator approval');current='approved';
  }
  let pdf=good(await admin.api('admin/documents/pdf-review?request_id='+id),'retained PDF review');
  if(!pdf.artifact){good(await admin.api('admin/documents/pdf-generate',{request_id:id,expected_artifact_id:null,operation_id:'local-demo-retry-pdf-'+id}),'generate retained PDF');pdf=good(await admin.api('admin/documents/pdf-review?request_id='+id),'retained generated PDF');}
  check('generated PDF '+id,!!pdf.artifact);
  const a=pdf.artifact;
  if(a.state==='draft'){
   const preview=await admin.transport(base+`admin/documents/pdf-file?request_id=${id}&artifact_id=${a.artifact_id}`),bytes=Buffer.from(await preview.arrayBuffer());check('actual draft PDF '+id,preview.status===200&&bytes.subarray(0,5).toString()==='%PDF-');
   good(await admin.api('admin/documents/pdf-decision',{request_id:id,artifact_id:a.artifact_id,pdf_sha256:a.pdf_sha256,decision:'approve',reason:'Fictional demonstration content checked',operation_id:'local-demo-pdf-approve-'+id}),'approve retained PDF');
  }
  if(current==='approved'){good(await admin.api(`admin/documents/${id}/update-status`,{status:'ready_for_pickup',expected_status:'approved',admin_notes:'Demonstration ready'}),'ready for pickup');current='ready_for_pickup';}
  if(current==='ready_for_pickup'){
   good(await admin.api('admin/services/requester',{request_id:id,stage:'pickup',attendee_type:'resident',proof_codes:['fictional_original_seen'],requirements:{fictional_original:'seen'},expected_check_id:null,outcome:'verified',reason_code:'owner_matched',policy_ref:'LOCAL-DEMO-FEES',operation_id:'local-demo-pickup-'+id}),'pickup requester check');
   if(type.fee.amount_centavos>0){
    check('resident cannot record payment '+id,(await owner.api('admin/services/cash-payments',{request_id:id,amount_received_centavos:type.fee.amount_centavos,cash_received_confirmed:true,operation_id:op()})).status===403);
    const receipt=good(await cashier.api('admin/services/cash-payments',{request_id:id,amount_received_centavos:type.fee.amount_centavos,cash_received_confirmed:true,operation_id:'local-demo-payment-'+id}),'cashier records demonstration collection').receipt;item.receipt=receipt.id;save();
    const duplicate=await cashier.api('admin/services/cash-payments',{request_id:id,amount_received_centavos:type.fee.amount_centavos,cash_received_confirmed:true,operation_id:op()});check('duplicate payment prevented '+id,duplicate.status===409);
    const same=await cashier.api('admin/services/cash-payments',{request_id:id,amount_received_centavos:type.fee.amount_centavos,cash_received_confirmed:true,operation_id:'local-demo-payment-'+id});check('payment replay returns same receipt '+id,same.status===200&&same.data.receipt.id===receipt.id);
   }else check('free document rejects cash collection',(await cashier.api('admin/services/cash-payments',{request_id:id,amount_received_centavos:0,cash_received_confirmed:true,operation_id:op()})).status===409);
   good(await admin.api(`admin/documents/${id}/update-status`,{status:'released',expected_status:'ready_for_pickup',admin_notes:'Fictional demonstration release recorded'}),'document release');
  }
  const final=good(await owner.api('documents/history?request_id='+id),'final history');check('released status/history agree '+id,final.current_status==='released'&&final.history_matches_current_status===true);
  const token=good(await admin.api('csrf-token'),'PDF CSRF').csrf_token,download=await admin.transport(base+'admin/documents/pdf-output',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':token},body:JSON.stringify({request_id:id,artifact_id:a.artifact_id,pdf_sha256:a.pdf_sha256,kind:'print',operation_id:'local-demo-print-'+id})}),bytes=Buffer.from(await download.arrayBuffer());
  check('printable marked demonstration PDF '+id,download.status===200&&bytes.subarray(0,5).toString()==='%PDF-'&&bytes.includes(Buffer.from('DEMONSTRATION - NOT FOR ISSUANCE')));fs.writeFileSync(path.join(__dirname,'results',`document-${id}.pdf`),bytes);
  if(item.receipt){const r=await owner.transport(base+'services/receipt-pdf?receipt_id='+item.receipt),receiptBytes=Buffer.from(await r.arrayBuffer());check('digital receipt PDF '+id,r.status===200&&receiptBytes.subarray(0,5).toString()==='%PDF-');check('foreign receipt hidden '+id,(await other.api('services/receipt-pdf?receipt_id='+item.receipt)).status===404);fs.writeFileSync(path.join(__dirname,'results',`receipt-${id}.pdf`),receiptBytes);}
 }
 phase='walk-in history';
 if(!state.walkinRequest){const t=catalog.find(x=>x.name==='Certificate of Indigency'),r=good(await admin.api('admin/document-request/create',{resident_id:Number(state.walkin),document_type_id:t.id,purpose_code:t.purpose_options[0].value,expected_fee_version:t.fee.id,expected_policy_sha256:t.policy.sha256,request_key:op()}),'walk-in submission');state.walkinRequest=r.request.id;save();check('walk-in NULL owner retained',r.request.user_id===null);}
 check('walk-in admin history',(await admin.api('admin/documents/history?request_id='+state.walkinRequest)).status===200);
 check('walk-in unavailable to resident',(await resident.api('documents/history?request_id='+state.walkinRequest)).status===404);
 phase='pricing and reports';
 const cert=catalog.find(x=>x.name==='Barangay Certification');good(await finance.api('admin/services/fees',{document_type:cert.name,amount_centavos:7000,policy_ref:'LOCAL-DEMO-FEES',operation_id:op()}),'authorized finance configures price');
 const from='2026-12-01',through='2026-12-31';for(const route of [`services/transactions?from=${from}&through=${through}`,`admin/services/payment-summary?from=${from}&through=${through}`,`admin/services/analytics?from=${from}&through=${through}`])good(await admin.api(route),'report '+route.split('?')[0]);
 phase='orobot';for(const [question,language,part]of [['How much is Barangay Certification?','english','PHP 70.00'],['Magkano po ang certification?','filipino','PHP 70.00'],['How much po ang certification?','mixed_english_filipino','PHP 70.00']]){const r=good(await resident.api('services/assistant',{question}),'OroBot '+language);check('OroBot language/price '+language,r.language===language&&r.answer.includes(part)&&r.provider_used===false);}
}
main().then(()=>finish()).catch(e=>finish(e));
function finish(error){const report={status:error?'FAIL':'PASS',phase,checks,error:error?.message||null,actual_http:true,actual_database:true,physical_cash_or_print_tested:false,synthetic_transactions_only:true,production_changed:false};fs.mkdirSync(path.join(__dirname,'results'),{recursive:true});fs.writeFileSync(path.join(__dirname,'results/lifecycle.json'),JSON.stringify(report,null,2));console.log(JSON.stringify({status:report.status,phase,checks:checks.length,failed:checks.filter(c=>!c.pass),error:report.error}));if(error)process.exitCode=1;}

