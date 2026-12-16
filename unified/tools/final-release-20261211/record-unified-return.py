"""Update living release state after the owner's architecture correction."""
from pathlib import Path
import hashlib,json
B=Path(__file__).resolve().parents[2];D=B/'docs'
report='docs/UNIFIED-RELEASE-RETURN-20261211.txt';decisions='docs/OFFICIAL-RELEASE-ACTIVATION-DECISIONS.txt'
withdrawal=json.loads((D/'verification/defense-expansion-withdrawn-20261211-r1/RESTORE-VERIFICATION.json').read_bytes())
assert withdrawal['status']=='UNIFIED_RESTORE_SOURCE_AND_PRIOR_ACCEPTANCE_PINS_PASS'
compile=json.loads((D/'verification/final-official-basic-20261211-r2/COMPILE.json').read_bytes())
assert compile['status']=='FINAL_OFFICIAL_BASIC_ASSETS_COMPILE_PASS_NOT_DEPLOYED'and compile['api']=='https://oroconnect.tech/api/index.php'
for row in json.loads((D/'verification/final-official-basic-20261211-r2/SOURCE-INVENTORY.json').read_bytes()):
 assert hashlib.sha256((B/'frontend'/row['path']).read_bytes()).hexdigest()==row['sha256'],'CURRENT_COMPILED_FRONTEND_CHANGED'
state={'status':'ORIGINAL_UNIFIED_RELEASE_RESTORED_FINAL_OFFICIAL_ASSETS_COMPILED_HELD',
 'official_api':'https://oroconnect.tech/api/index.php','official_domain':'https://oroconnect.tech','production_database':'oro_live_v2',
 'package':'com.oroconnect.mobile','original_signer_preserved':True,'existing_admin_accounts_preserved':True,
 'defense_expansion':'WITHDRAWN_FROM_ACTIVE_SOURCE_INACTIVE_HASHED_EVIDENCE_PRESERVED','defense_resources_deployed':False,
 'new_architectural_changes_require_discussion':True,'local_fictional_environment':'TEST_INFRASTRUCTURE_ONLY',
 'public_registration':'DISABLED_UNTIL_INSTITUTIONAL_APPROVAL','facial_verification':'OPTIONAL_NOT_BASIC_PREREQUISITE',
 'document_policies':'CONFIGURABLE_REAL_ISSUANCE_HELD_PENDING_AUTHORIZED_VALUES','textbee':'GENERIC_PHYSICAL_PASS_NATIVE_PHP_CURL_USAGE_PASS_PRIVATE_SERVICE_ACTIVATION_HELD',
 'native_basic_production_composition':'NOT_ACCEPTED_OR_ACTIVATED','official_compiled_assets':'PASS_FINAL_BROWSER_ACCEPTANCE_PENDING',
 'one_official_signed_build_authorized':True,'build_attempts_consumed':0,'cloud_builds_submitted':0,
 'final_mobile_version_code':15,'frozen_historical_v15':'PRESERVED','new_deployments':0,'production_changed':False,
 'report':report,'consolidated_institutional_decisions':decisions}
p=D/'verification/unified-release-return-20261211-r1.json';assert not p.exists();p.write_text(json.dumps(state,indent=2)+'\n')
for name in ['FINAL-RELEASE-COMPOSITION.json','FINAL-MODULE-ACCEPTANCE.json','PRODUCTION-ISSUE-TRACKER.json']:
 p=D/name;v=json.loads(p.read_bytes());v['status']=state['status'];v['unified_release_return']=state;v['current_integration_report']=report
 if name=='FINAL-RELEASE-COMPOSITION.json':
  v['current_report']=report;v['current_followup_review']='releases/final-runtime-integration-20261211-r2'
  v.pop('current_followup_manifest_sha256',None)
  v['final_official_frontend_compile']='docs/verification/final-official-basic-20261211-r2/COMPILE.json'
  v['one_signed_build_authorized']=True;v['additional_build_started']=False
  v['remaining']=[
   'Official signed build preparation: fresh allowance/signer/version/active-build guards and one-attempt submission;owner authorization already granted and unused. Physical v15 acceptance follows.',
   'Actual native basic/private TextBee service-runtime acceptance,with production registration/document issuance disabled while institutional approval is unavailable. Existing isolated tests remain test infrastructure.',
   'Final official compiled-asset browser/API/permission acceptance and full coordinated backend/dependency/migration/security review.',
   'Approved registration and document activation decisions consolidated in '+decisions+'. No fictional policy is official approval.',
   'Current verified backup/restore,additive PDF migration and Apache atomic cutover/rollback;one final consolidated production release authorization after applicable acceptance.']
 p.write_text(json.dumps(v,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
for name in ['BASIC-REGISTRATION-ACTIVATION-CHECKLIST.txt','CURRENT-INTEGRATION-ACCEPTANCE-20261211.txt','TEXTBEE-CURRENT-REDMI-READINESS.txt','FINAL-INTEGRATION-RELEASE-READINESS-20261211.txt']:
 p=D/name;s=p.read_text(encoding='utf-8-sig')
 s='CURRENT UNIFIED RELEASE UPDATE - 2026-12-11\nSeparate defense routing/build expansion has been withdrawn. Existing official API,\ndatabase,accounts,package and signer remain the final target. No defense resources\nwere deployed. Useful runtime/SMS/UI/PDF/history improvements are preserved.\nOne official signed build is authorized and unused;activation of real registration\nand issuance remains subject to institutional approval,not fictional test policies.\nCurrent plan: UNIFIED-RELEASE-RETURN-20261211.txt.\nOne decision list: OFFICIAL-RELEASE-ACTIVATION-DECISIONS.txt.\nThe dated details below are preserved acceptance history.\n\n'+s
 p.write_text(s,encoding='utf-8')
print(json.dumps({'status':state['status'],'official_compile_source_pins_verified':True,'production_changed':False}))
