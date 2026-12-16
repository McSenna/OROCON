"""Reconcile the new owner-authorized candidate gate without altering history."""
from pathlib import Path
import hashlib,json
B=Path(__file__).resolve().parents[1];R=B/'releases/android-v12-20261210-r1'
read=lambda p:json.loads(p.read_bytes())
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert (R/'REVIEW-SHA256SUMS.txt').is_file(),'SEALED_REVIEW_REQUIRED'
review=read(R/'AVAILABLE-PREBUILD-ACCEPTANCE.json');assert review['status']=='AVAILABLE_V12_PREBUILD_CHECKS_PASS_PHYSICAL_ACCEPTANCE_PENDING'
state={'status':'V12_FROZEN_AVAILABLE_PREBUILD_PASS_ONE_BUILD_AUTHORIZATION_PENDING',
 'date':'2026-12-10','candidate':'releases/android-v12-20261210-r1','review_sha256':sha(R/'REVIEW-SHA256SUMS.txt'),
 'start_script_sha256':sha(R/'start-build.cjs'),'version_code':12,'package':'com.oroconnect.mobile',
 'original_expo_project_and_signer_preserved':True,'api':'https://oroconnect.tech/api/index.php',
 'source_files':232,'distinct_mobile_regressions_passed':514,'actual_form_php_mariadb_checks_reused':37,
 'native_crash_cause':'UNCONFIRMED','runtime_startup':'PENDING_AUTHORIZED_BUILD_AND_OWNER_PHONE',
 'gate_revision':'Owner permits likely native compatibility correction and tested candidate preparation without an exact v11 fatal trace;explicit ONE free-plan build authorization is still mandatory.',
 'production':'R11_PRESERVED','official_download_replaced':False,'new_builds':0,
 'remaining':['Owner authorizes sealed one-build review','Cloud signed release compilation','Verify final APK signer/package/code12/checksum/API','Owner physical startup and available end-to-end tests','Institutional registration/biometric and document policies remain required for real processing','Consolidated newer admin/backend deployment and acceptance remain separate'],
 'independent_admin_backend_work':'314 distinct frontend assertions,38 populated page views,8 tone rechecks,3 empty and4 print views retained;actual local mobile screen/PHP/admin API synchronization37 checks matched by source pins.No unnecessary production changes or accepted database audit repeats.'}
(B/'docs/ANDROID-V12-RELEASE-STATUS.json').write_text(json.dumps(state,indent=2)+'\n',encoding='utf-8')
for name in ['AUTHORITATIVE-BASELINE.json','docs/PRODUCTION-DEPLOYMENT-STATUS.json','docs/PRODUCTION-ISSUE-TRACKER.json','docs/FINAL-MODULE-ACCEPTANCE.json']:
 p=B/name;value=read(p);value['android_v12_candidate']=state
 if name=='AUTHORITATIVE-BASELINE.json':value['release_gates'][0]=state['gate_revision']
 if name=='docs/FINAL-MODULE-ACCEPTANCE.json':value['status']='V12_PREBUILD_PASS_FULL_SYSTEM_RUNTIME_ACCEPTANCE_PENDING'
 p.write_text(json.dumps(value,indent=2)+'\n',encoding='utf-8')
report=B/'docs/FINAL-INTEGRATED-FEATURE-REPORT.txt'
text=report.read_text(encoding='utf-8');text+='\nVERSION12 REVISED RELEASE GATE (2026-12-10)\n'+state['gate_revision']+'\nFrozen232-file candidate:514 mobile assertions,37 actual form/API/database checks reused,TypeScript/Hermes/config/autolink/native-dependency/archive checks pass. See docs/ANDROID-V12-RELEASE-STATUS.json. Exact crash cause and physical runtime remain unconfirmed. No EAS build or production publication yet.\n'
report.write_text(text,encoding='utf-8')
# Refresh the living manifest only. Historical packets remain sealed unchanged.
manifest=B/'docs/PRODUCTION-DEPLOYMENT-REVIEW-SHA256SUMS.txt'
entries={line.split('  ',1)[1]for line in manifest.read_text(encoding='utf-8').splitlines()}
entries.add('docs/ANDROID-V12-RELEASE-STATUS.json')
entries.update('tools/'+n for n in ['prepare-android-v12-candidate.py','check-android-v12-candidate.cjs','run-android-v12-check.py','prepare-android-v12-operator.py','test-android-v12-operator.cjs','seal-android-v12-review.py','verify-android-v12-review.py','record-android-v12-status.py'])
entries.update(p.relative_to(B).as_posix()for p in R.iterdir()if p.is_file()and p.suffix in ['.json','.cjs','.txt'])
manifest.write_text(''.join(sha(B/n)+'  '+n+'\n'for n in sorted(entries)),encoding='utf-8')
print(json.dumps({'status':state['status'],'review_sha256':state['review_sha256'],'living_manifest_files':len(entries),'build_submitted':False,'production_changed':False}))
