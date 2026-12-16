"""New receipts/fixtures only: follow-up covers changed manual state and protected staff viewing."""
from pathlib import Path
import importlib.util,json,os,subprocess
B=Path(__file__).resolve().parents[2];T=Path(__file__).parent;D=B/'docs/verification/local-development-20261210'
spec=importlib.util.spec_from_file_location('private_local',T/'local-test-access.py');helper=importlib.util.module_from_spec(spec);spec.loader.exec_module(helper);root,accounts,state=helper.context()
seed=(T/'fixture-basic-masterlist.php').read_text().replace('BASIC-MASTERLIST-FIXTURES.PRIVATE.json','BASIC-MASTERLIST-FIXTURES-r2.PRIVATE.json')
target=T/'fixture-basic-masterlist-r2.php';assert not target.exists();target.write_text(seed)
env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','AWS_','EXPO_PUBLIC_','EAS_','VITE_'))};env['OROCONNECT_UNIFIED_CONFIG']=str(root/'configuration.json')
p=subprocess.run(['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql','-d','extension=mbstring',str(target)],env=env,capture_output=True,timeout=20,creationflags=subprocess.CREATE_NO_WINDOW)
assert p.returncode==0,'BASIC_FICTIONAL_FIXTURE_SETUP_STOP';helper.private_acl(root/'BASIC-MASTERLIST-FIXTURES-r2.PRIVATE.json')
(D/'BASIC-MASTERLIST-FIXTURE-CONTEXT-r2.json').write_text(json.dumps(json.loads(p.stdout),indent=2)+'\n')
s=(T/'check-basic-registration.cjs').read_text().replace('BASIC-REGISTRATION-ACTUAL-HTTP-r1.json','BASIC-REGISTRATION-ACTUAL-HTTP-r2.json').replace('BASIC-MASTERLIST-FIXTURES.PRIVATE.json','BASIC-MASTERLIST-FIXTURES-r2.PRIVATE.json').replace('basic-registration-http-r1','basic-registration-http-r2')
needle="const request={intake_id:result.intake_id"
assert needle in s
extra="""r=await json(fresh,'registration/status');record(scenario+'_pending_manual_review_not_mandatory_face',r.status===200&&r.body?.data?.next_action==='manual_review');
  const context=await json(admin,'admin/registration-intake/basic-context?intake_id='+result.intake_id),review=context.body?.data;
  record(scenario+'_assigned_context_and_server_masterlist',context.status===200&&review.intake_id===result.intake_id&&review.revision===1&&review.manual_review_available===true&&review.candidate.id===fixtures[scenario].resident_id&&review.evidence.length===1);
  r=await json(resident,'admin/registration-intake/basic-context?intake_id='+result.intake_id);record(scenario+'_resident_denied_staff_context',r.status===403);
  const evidenceId=review.evidence[0].evidence_id;
  let image=await admin(base+'admin/registration-intake/basic-evidence?intake_id='+result.intake_id+'&evidence_id='+evidenceId);
  const imageBytes=Buffer.from(await image.arrayBuffer());record(scenario+'_actual_authenticated_evidence_decrypt',image.status===200&&image.headers.get('content-type')==='image/png'&&image.headers.get('cache-control').includes('no-store')&&imageBytes.subarray(0,8).equals(Buffer.from([137,80,78,71,13,10,26,10])));
  r=await json(resident,'admin/registration-intake/basic-evidence?intake_id='+result.intake_id+'&evidence_id='+evidenceId);record(scenario+'_resident_denied_staff_evidence',r.status===403);
  r=await json(admin,'admin/registration-intake/basic-evidence?intake_id='+result.intake_id+'&evidence_id='+('f'.repeat(32)));record(scenario+'_unbound_evidence_denied',r.status===404);
  const request={intake_id:result.intake_id"""
s=s.replace(needle,extra)
s=s.replace("created.push({scenario,intake:result.intake_id});","record(scenario+'_submission_enters_manual_queue',result.workflow_state==='admin_review'&&result.biometric_status==='not_required');created.push({scenario,intake:result.intake_id});")
s=s.replace("r=await post(admin,'admin/registration-intake/basic-decision',request);record(scenario+'_exact_replay_no_second_decision'", "r=await post(admin,'admin/registration-intake/basic-decision',request);record(scenario+'_exact_replay_no_second_decision'")
with (T/'check-basic-registration-r2.cjs').open('x',encoding='utf-8')as f:f.write(s)
runner=(T/'run-basic-registration.py').read_text().replace('RESOURCE-r1.json','RESOURCE-r2.json').replace('HTTP-r1.log','HTTP-r2.log').replace('check-basic-registration.cjs','check-basic-registration-r2.cjs')
with(T/'run-basic-registration-r2.py').open('x',encoding='utf-8')as f:f.write(runner)
# Reuse the same resource containment for affected browser component checks.
runner=(T/'run-basic-registration.py').read_text().replace('BASIC-REGISTRATION-HTTP-RESOURCE-r1.json','BASIC-REGISTRATION-UI-RESOURCE-r1.json').replace('BASIC-REGISTRATION-HTTP-r1.log','BASIC-REGISTRATION-UI-r1.log')
runner=runner.replace("str(Path(__file__).with_name('check-basic-registration.cjs'))", "'node_modules/vitest/vitest.mjs','run','src/pages/BasicRegistrationReview.test.jsx','src/pages/RegistrationIntakeReview.test.jsx','--maxWorkers=1','--no-file-parallelism','--reporter=json','--outputFile='+str(D/'BASIC-REGISTRATION-UI-r1.json')")
runner=runner.replace("cwd=B/'mobile'","cwd=B/'frontend'")
with(T/'run-basic-registration-ui.py').open('x',encoding='utf-8')as f:f.write(runner)
print(json.dumps({'status':'BASIC_FOLLOWUP_READY','new_fictional_masterlist_rows':2,'native_or_real_email_tested':False,'production_changed':False}))
