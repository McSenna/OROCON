"""Record completed offline preparation; never infer native execution or approval."""
from pathlib import Path
import ast,hashlib,json
B=Path(__file__).resolve().parents[2];V=B/'docs/verification';T=B/'tools/native-registration-acceptance'
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
bindings={
 'releases/android-final-v16-20261211-r2/REVIEW-SHA256SUMS.txt':'93a15842ea6bbf247e330f2a42008546aab48d520ae50c5c31e61a306c708b6a',
 'releases/official-coordinated-deployment-20261211-r4/REVIEW-SHA256SUMS.txt':'459bff8209f81c9465250cb685d125a675f3b6d4a68c290b61fb5b4d3de6a1d4',
 'releases/registration-activation-v16-20261211-r3/REVIEW-SHA256SUMS.txt':'fd535808a1e6fda517c94ab279404e9f189a104eb2146b79115540bff141c552',
}
for p,h in bindings.items():assert sha(B/p)==h,'SEALED_RELEASE_MANIFEST_CHANGED'
for p in T.glob('*.py'):ast.parse(p.read_text(encoding='utf-8'),filename=str(p))
workspace=json.loads((V/'native-registration-workspace-20261211-r1.json').read_bytes())
checks=json.loads((V/'native-registration-harness-offline-20261211-r1.json').read_bytes())
assert workspace['unchanged_source_members']==239 and checks['status']=='NATIVE_TEST_HARNESS_OFFLINE_CHECKS_PASS'
assert all(not v['native_tests_executed']and v['production_changed']is False for v in [workspace,checks])
out={'status':'ISOLATED_NATIVE_PREPARATION_OFFLINE_PASS_EXECUTION_BLOCKED',
 'date_manila':'2026-12-11','official_release_bindings':bindings,
 'policy_recommendations':{'path':'docs/REGISTRATION-POLICY-RECOMMENDATIONS-20261211.txt','groups':6,'approved':False,'runtime_configuration_changed':False},
 'native_test_workspace':'.build-private/native-registration-acceptance-v16-r1/project',
 'frozen_source_members':244,'unchanged_source_members':239,
 'test_only_overrides':workspace['test_only_overrides'],'offline_guard_checks':checks['checks_passed'],
 'typescript':{'status':'PASS','command':'node --max-old-space-size=384 node_modules/typescript/bin/tsc --noEmit --pretty false',
   'cwd':'.build-private/native-registration-acceptance-v16-r1/project','observed_exit_code':0,
   'evidence_origin':'Direct exec_command/write_stdin result in this preparation; no diagnostics; not rerun.'},
 'python_syntax':'PASS_AST_ONLY_NO_OWNER_OR_SERVICE_ACTION',
 'genuine_mail':'PRIOR_ACCEPTANCE_PRESERVED_NO_NEW_SEND_OR_NATIVE_CLAIM',
 'native_execution':{'status':'NOT_TESTED','emulator':'NOT_STARTED_MEMORY_ADMISSION_UNAVAILABLE_OWNER_CANNOT_FREE_MEMORY',
   'usb_phone':'UNAVAILABLE_OWNER_CONFIRMED','exact_signed_v16':'RESTRICTED_SCREEN_CONFIRMED_FULL_REGISTRATION_PENDING',
   'fixture_admission':'EXACT_NATIVE_JPEG_REVIEW_AND_LOCAL_HASH_ADMISSION_PENDING',
   'expo_go_receipt_does_not_replace_exact_v16_or_native_apache':True},
 'remaining_engineering_acceptance':[
   'Native output export/fixture hash admission and shared native UI/upload execution when hardware is available.',
   'Distinct full-native Gmail run needs a fresh bounded email policy; consumed earlier attempts must remain preserved.',
   'Actual approved ID profile/parser/image-quality validation differs from synthetic fixture coverage.',
   'Basic-scope retention mapping/operator/hold/recovery acceptance: existing worker is genuine-development only.',
   'Closed exact-v16 and Apache runtime acceptance must be scoped without inventing the preacceptance receipt.'
 ],
 'institutional_decisions':'SIX_GROUP_PROPOSAL_READY_CONTROLLER_DECISION_PENDING',
 'textbee':'POSTPONED_NO_KEY_DEVICE_OR_PROVIDER_CHANGE',
 'new_apks':0,'cloud_builds':0,'database_migrations':0,'database_resets':0,'production_changed':False,
 'registration_enabled_in_production':False,'genuine_emails_sent':0,'sms_sent':0,
 'public_document_hashes':{p.relative_to(B).as_posix():sha(p)for p in [B/'docs/REGISTRATION-POLICY-RECOMMENDATIONS-20261211.txt',B/'docs/NATIVE-REGISTRATION-ACCEPTANCE-SETUP-20261211.txt',B/'docs/REGISTRATION-ACTIVATION-VERIFICATION-CHECKLIST-20261211.txt',*sorted(T.iterdir())]if p.is_file()}}
target=V/'native-registration-preparation-current-20261211.json';target.write_text(json.dumps(out,indent=2)+'\n',encoding='utf-8')
current=V/'coordinated-release-readiness-current-20261211.json';v=json.loads(current.read_bytes());v['native_registration_preparation']={'receipt':target.relative_to(B).as_posix(),'status':out['status'],'institutional_approvals_obtained':False,'native_flow_passed':False,'signed_v16_changed':False,'production_changed':False};current.write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8')
print(json.dumps({'status':out['status'],'new_offline_guard_checks':checks['checks_passed'],'typescript':'PASS','sealed_manifests_unchanged':3,'native_tests_executed':False,'production_changed':False,'new_apks':0}))
