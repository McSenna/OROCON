'use strict';
const fs=require('node:fs'),path=require('node:path'),os=require('node:os'),crypto=require('node:crypto');
const {session,login}=require('./http-check.cjs');
const root=require('./local-root.cjs'),checks=[];
function check(name,pass){checks.push({name,pass:!!pass});if(!pass)throw Error(name);}
async function main(){
 const admin=await login('admin'),cashier=await login('cashier'),resident=await login('resident');
 const state=JSON.parse(fs.readFileSync(path.join(root,'lifecycle-state.json')));
 const catalog=(await resident.api('documents/types')).data.document_types;
 for(const item of Object.values(state).filter(v=>v&&typeof v==='object'&&v.receipt)){
  const id=Number(item.id),amount=catalog.find(v=>Number(v.id)===Number(item.payload.document_type_id))?.fee.amount_centavos;
  check('paid fixture has a configured price '+id,Number.isInteger(amount)&&amount>0);
  const paid=await cashier.api('admin/services/cash-payments',{request_id:id,amount_received_centavos:amount,cash_received_confirmed:true,operation_id:'local-demo-payment-'+id});
  check('replayed collection retains original receipt '+id,paid.status===200&&String(paid.data.receipt.id)===String(item.receipt));
  const duplicate=await cashier.api('admin/services/cash-payments',{request_id:id,amount_received_centavos:amount,cash_received_confirmed:true,operation_id:crypto.randomBytes(16).toString('hex')});
  check('second collection refused '+id,duplicate.status===409);
 }
 const walkin=Number(state.walkinRequest),before=await admin.api('admin/documents/history?request_id='+walkin);
 check('accountless walk-in history readable by staff',before.status===200);
 check('resident cannot reject a document',(await resident.api(`admin/documents/${walkin}/reject`,{expected_status:before.data.current_status,admin_notes:'Fictional attempted unauthorized rejection'})).status===403);
 const rejected=await admin.api(`admin/documents/${walkin}/reject`,{expected_status:before.data.current_status,admin_notes:'Fictional local rejection example: incomplete demonstration requirements.'});
 check('administrator rejection recorded',rejected.status===200);
 const after=await admin.api('admin/documents/history?request_id='+walkin);
 check('rejected walk-in status agrees with history',after.status===200&&after.data.current_status==='rejected'&&after.data.history_matches_current_status===true);
 check('rejected walk-in remains hidden from resident',(await resident.api('documents/history?request_id='+walkin)).status===404);
 const fixture=JSON.parse(fs.readFileSync(path.join(root,'registration-unique.json'))),fresh=session();
 check('hybrid approved resident fresh login',(await fresh.api('login',{email:fixture.email,password:fixture.password})).status===200);
 const me=await fresh.api('me'),cap=me.data?.user?.service_capabilities??me.data?.service_capabilities;
 check('hybrid approved resident advertises service access',me.status===200&&cap?.document_requests===true&&cap?.appointments===true&&cap?.identity_assurance==='full');
}
main().then(()=>finish()).catch(finish);
function finish(error){const report={status:error?'FAIL':'PASS',checks,error:error?.message||null,actual_http:true,actual_database:true,production_changed:false};fs.writeFileSync(path.join(__dirname,'results/final.json'),JSON.stringify(report,null,2));console.log(JSON.stringify({status:report.status,checks:checks.length,error:report.error}));if(error)process.exitCode=1;}
