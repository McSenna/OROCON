"""Update local release evidence for the existing sole build; no remote changes."""
from pathlib import Path
import json
B=Path(__file__).resolve().parents[2];D=B/'docs';V=D/'verification';R=B/'releases/android-final-v16-20261211-r2'
read=lambda p:json.loads(p.read_bytes())
s=read(R/'BUILD-SUBMISSION.json');assert s['status']=='BUILD_SUBMITTED_NOT_YET_COMPLETED'and len(s['builds'])==1
build=s['builds'][0]['id'];assert build=='49fb0b64-597b-469f-b6ca-e5d67d39f6c2'and s['builds'][0]['version']=='16'
statuses=sorted(R.glob('BUILD-STATUS-LIGHT-*.json'));status=read(statuses[-1])if statuses else{}
assert not status or status['build_id']==build
verified=read(R/'OWNER-PHONE-TEST-DOWNLOAD.json')if(R/'OWNER-PHONE-TEST-DOWNLOAD.json').exists()else None
if verified:assert verified['version_code']==16 and verified['build_id']==build
current={'build_id':build,'version_code':16,'status':status.get('build_status','SUBMITTED'),
    'observed_at':status.get('observed_at'),'one_authorized_submission':True,'authorization_consumed':True,
    'original_signer_fresh_prebuild_check':'PASS','free_plan_fresh_prebuild_check':'PASS_9_OF_15_BEFORE_SUBMISSION',
    'unexpected_keystore_creation_reported':s['unexpected_keystore_creation_reported'],
    'source_inventory_sha256':s['source_inventory_sha256'],'signed_artifact_verified':bool(verified),
    'physical_code16_acceptance':'PENDING','automatic_retry':False,'production_changed':False}
if verified:current.update(apk_sha256=verified['sha256'],apk_bytes=verified['bytes'],test_download_url=verified['test_download_url'],original_signer_sha256=verified['signer_sha256'])
path=V/'coordinated-release-readiness-current-20261211.json';value=read(path)
value['current_official_v16_build']=current;value['signed_code16_apk_available']=bool(verified)
value['current_authorization'].update(code16_build_authorized=True,new_code16_builds=1,code16_build_authorization_consumed=True)
value['status']='SIGNED_V16_VERIFIED_PHYSICAL_ACCEPTANCE_PENDING_PRODUCTION_HELD'if verified else'ONE_AUTHORIZED_V16_BUILD_'+current['status']+'_PRODUCTION_HELD'
for remaining in value['remaining']:
    if remaining['id']=='BUILD-16':remaining.update(type='EXISTING_BUILD_AND_ARTIFACT_ACCEPTANCE',detail='The exact-manifest ONE Free build was approved and submitted once. Monitor only this build; verify the resulting signed APK. No additional build is authorized.')
path.write_text(json.dumps(value,indent=2)+'\n',encoding='utf-8')
report=D/'COORDINATED-RELEASE-READINESS-20261211-r2.txt';text=report.read_text()
heading='STATUS: SIGNED V16 VERIFIED; PHYSICAL ACCEPTANCE PENDING; PRODUCTION HELD'if verified else'STATUS: ONE AUTHORIZED V16 BUILD '+current['status']+'; PRODUCTION RELEASE HELD'
text='\n'.join(heading if line.startswith('STATUS: ')else line for line in text.splitlines())+'\n'
text=text.replace('244 public source files. Original package/project/API/signing identity and v15\nnative cookie/resource/camera/dependency baseline remain. Source archive contains\nno credential/private policy/real identity fixture. Code16 APK does not yet exist.',
 '244 public source files. Original package/project/API/signing identity and v15\nnative cookie/resource/camera/dependency baseline remain. Source archive contains\nno credential/private policy/real identity fixture. The authorized code16 build\nstate and artifact verification are recorded in the current update below.')
text=text.replace('missing separate owner authorization with zero child/cloud calls. No authorization\nfile or build attempt was created. The successful v15 consumed its ONE approval.',
 'then-missing separate owner authorization with zero child/cloud calls. That was\nthe pre-approval guard test. Owner subsequently approved the exact code16 manifest;\none separate authorization and one submission are now recorded. The successful\nv15 consumed its earlier ONE approval; code16 consumes its separate ONE approval.')
text=text.replace('1. Separate approval for ONE Free-plan code16 build of the exact manifest above.\n   The operator rechecks original signer, project, Free quota, version and no\n   active/duplicate build immediately before one recorded submission. No retry.',
 '1. Code16 ONE-Free-build approval was received and consumed by one submission.\n   Fresh original signer/project/Free quota/version/active-build guards passed.\n   Monitor that existing build and verify its artifact; do not submit another.')
text=text.replace('No production deployment, public capability activation, APK publication, new EAS\nbuild, real email or SMS occurred in this follow-up.',
 'No production deployment, public capability activation, APK publication, real\nemail or SMS occurred. ONE separately approved code16 EAS build was submitted.')
marker='\nCURRENT AUTHORIZED V16 BUILD UPDATE\n'
text=text.split(marker)[0]+marker+json.dumps(current,indent=2)+'\n'
report.write_text(text,encoding='utf-8')
runbook=D/'OFFICIAL-COORDINATED-CUTOVER-RUNBOOK-20261211.txt';plan=runbook.read_text()
plan=plan.replace('releases/official-coordinated-deployment-20261211-r2.',
                  'releases/official-coordinated-deployment-20261211-r3.')
plan=plan.replace('candidate is code16, original package/project/signer/API, not yet built. Version\n  code, package, signer, checksum and update behavior must be verified on its APK.',
                  'candidate is code16, original package/project/signer/API. Its sole authorized\n  build and APK verification are recorded in the current readiness report.\n  Physical update and affected registration acceptance remain separate checks.')
plan=plan.replace('completed policy approvals, final code16 APK,\nphysical restored registration acceptance, migration, deployment or publication.',
                  'completed policy approvals,\nphysical restored registration acceptance, migration, deployment or publication.\nThe current readiness report records the actual build and signed APK status.')
runbook.write_text(plan,encoding='utf-8')
for name in ['FINAL-RELEASE-COMPOSITION.json','FINAL-MODULE-ACCEPTANCE.json','PRODUCTION-ISSUE-TRACKER.json']:
    p=D/name;data=read(p);data['current_official_v16_build']=current
    data['current_authorization_ledger']=value['current_authorization']
    data['current_coordinated_readiness'].update(status=value['status'],build_authorized=True,production_deployable=False)
    if name=='PRODUCTION-ISSUE-TRACKER.json':
        data['overall']=value['status']
        for issue in data['issues']:
            if issue.get('id')=='FINAL-REGISTRATION-CLEANUP':
                issue['status']='LOCAL_FIXED_SIGNED_V16_VERIFIED_PHYSICAL_PENDING'if verified else'LOCAL_FIXED_V16_BUILD_'+current['status']
    p.write_text(json.dumps(data,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
p=V/'official-coordinated-release-current-20261211.json';data=read(p)
data.update(current_official_v16_build=current,new_build_authorized=False,code16_authorization_consumed=True)
p.write_text(json.dumps(data,indent=2)+'\n',encoding='utf-8')
print(json.dumps({'status':value['status'],'build_id':build,'build_status':current['status'],
    'artifact_verified':bool(verified),'new_builds_from_recording':0,'production_changed':False}))
