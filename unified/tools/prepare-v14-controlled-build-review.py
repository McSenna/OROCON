"""Prepare the one-attempt operator and inert tests; never call it or submit."""
from pathlib import Path
import json
B=Path(__file__).resolve().parents[1];OLD=B/'releases/android-v13-20261210-r2';R=B/'releases/android-v14-20261210-r1'
assert not(R/'start-build.cjs').exists()
operator=(OLD/'start-build.cjs').read_text(encoding='utf-8')
def replace(old,new):
 global operator
 assert old in operator,old;operator=operator.replace(old,new)
replace('inventory.files===232','inventory.files===237')
replace('scope.version_code===13','scope.version_code===14')
replace('AVAILABLE_V13_PREBUILD_CHECKS_PASS_PHYSICAL_ACCEPTANCE_PENDING','AVAILABLE_V14_PREBUILD_CHECKS_PASS_PHYSICAL_ACCEPTANCE_PENDING')
replace('acceptance.actual_mobile_screen_checks_reused===37','acceptance.actual_mobile_document_checks===20&&acceptance.actual_photo_upload_http===true&&acceptance.mobile_tests===525')
replace('cfg.android.versionCode===13','cfg.android.versionCode===14')
replace("context.flavor))==='13'","context.flavor))==='14'")
replace('Number(metadata.latest_official_version?.buildVersion)<=12','Number(metadata.latest_official_version?.buildVersion)<=13')
replace("Number(x.appBuildVersion)>=13&&!(x.id==='a5682066-a23c-4352-8c9b-1a9090ba15a0'&&x.status==='ERRORED'&&String(x.appBuildVersion)==='13')","Number(x.appBuildVersion)>=14")
replace('version_code:13','version_code:14')
replace("String(builds[0].appBuildVersion)==='13'","String(builds[0].appBuildVersion)==='14'")
replace('this version13 review SHA256','this version14 review SHA256')
(R/'start-build.cjs').write_text(operator,encoding='utf-8')
(R/'remote-metadata.cjs').write_bytes((OLD/'remote-metadata.cjs').read_bytes())
test=(B/'tools/test-android-v13-r2-operator.cjs').read_text(encoding='utf-8').replace('android-v13-20261210-r2','android-v14-20261210-r1').replace('AVAILABLE_V13','AVAILABLE_V14').replace('actual_mobile_screen_checks_reused:37','actual_mobile_document_checks:20,actual_photo_upload_http:true,mobile_tests:525').replace('versionCode:13','versionCode:14').replace("appBuildVersion:'13'","appBuildVersion:'14'").replace("appBuildVersion='13'","appBuildVersion='14'")
lines=test.splitlines();lines=[line for line in lines if not any(label in line for label in ['only pinned errored v13','pinned v13 finished','another errored v13'])];test='\n'.join(lines)+'\n'
needle=" await scenario('one valid simulated request retains freeze credentials and attempt receipt',()=>{},1);"
assert needle in test
test=test.replace(needle," await scenario('completed accepted v13 permits separately authorized v14',c=>{c.metadata.latest_official_version.buildVersion='13';c.metadata.recent_android_builds[0].appBuildVersion='13';},1);\n await scenario('errored v14 still consumes the one attempt',c=>{c.metadata.recent_android_builds.unshift({id:'FICTIONAL-FAILED-14',status:'ERRORED',appIdentifier:'com.oroconnect.mobile',appBuildVersion:'14'});},0);\n await scenario('completed v14 blocks duplicate submission',c=>{c.metadata.recent_android_builds.unshift({id:'FICTIONAL-FINISHED-14',status:'FINISHED',appIdentifier:'com.oroconnect.mobile',appBuildVersion:'14'});},0);\n"+needle)
test=test.replace('OPERATOR-GUARD-TEST-r2.json','OPERATOR-GUARD-TEST.json').replace('V13_OPERATOR','V14_OPERATOR')
(B/'tools/test-android-v14-operator.cjs').write_text(test,encoding='utf-8')
print(json.dumps({'status':'V14_CONTROLLED_OPERATOR_PREPARED_NOT_EXECUTED','new_builds':0,'original_signer_and_free_allowance_gates_preserved':True,'any_existing_v14_attempt_blocks_retry':True,'production_changed':False}))
