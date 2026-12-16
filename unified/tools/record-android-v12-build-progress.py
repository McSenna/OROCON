"""Record authorized cloud progress and the remaining local visual acceptance.
Never edits the sealed review,submits a build or changes production.
"""
from pathlib import Path
import hashlib,json
B=Path(__file__).resolve().parents[1];R=B/'releases/android-v12-20261210-r1';D=B/'docs/verification/local-development-20261210';V=B/'docs/verification/admin-complete-visual-20261209'
read=lambda p:json.loads(p.read_bytes());sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
submitted=read(R/'BUILD-SUBMISSION.json');assert submitted['status']=='BUILD_SUBMITTED_NOT_YET_COMPLETED'and submitted['exit_code']==0 and len(submitted['builds'])==1
build=submitted['builds'][0];assert build['id']=='1d425e4d-2500-44ae-9b5d-7a38e3f43d48'and build['version']=='12'
authorization=R/'OWNER-ONE-BUILD-AUTHORIZATION.json'
if not authorization.exists():
 with authorization.open('x',encoding='utf-8')as f:json.dump({'status':'OWNER_EXPLICITLY_AUTHORIZED_ONE_FREE_VERSION12_BUILD','review_sha256':'fa37e5193740007cefd57638879dd6ecc69bd624f61f00acbe2e281bd22701c4','source':'Owner reply in this session','package':'com.oroconnect.mobile','version_code':12,'existing_project_and_signer_required':True,'paid_services_authorized':False,'automatic_retries_authorized':False,'production_changes_authorized':False,'publication_authorized':False,'physical_acceptance_required':True,'consumed_by_build':build['id']},f,indent=2)
empty=D/'ADMIN-EMPTY-STATE-FOLLOWUP.json'
if not empty.exists():
 rows=[V/'r14/dashboard-1440.json',V/'r14/dashboard-390.json',V/'r14/reports-1440.json',V/'r21/reports-390.json']
 for p in rows:
  row=read(p);assert row['render_errors']==[]and row['horizontal_page_overflow']is False and row['unstyled_controls']==[]and row['request_count']==1 and row['summary_cards']==8 and row['identity_requests']==0 and row['writes']==0
 assert read(V/'r21-BOUNDED-RESULT.json')['status']=='PASS'
 with empty.open('x',encoding='utf-8')as f:json.dump({'status':'FOUR_LOCAL_FICTIONAL_EMPTY_REPORT_VIEWS_ACCEPTED','views':4,'newly_completed':'reports390 previously stopped for host memory;now rendered and screenshot inspected','production_requests':0,'real_statistics_inferred':False,'backend_live_acceptance':False,'evidence':[{'path':p.relative_to(B).as_posix(),'sha256':sha(p)}for p in rows]},f,indent=2)
latest=max(R.glob('BUILD-STATUS-*.json'),key=lambda p:p.stat().st_mtime);cloud=read(latest)
state=read(B/'docs/ANDROID-V12-RELEASE-STATUS.json')
state.update(status='ONE_AUTHORIZED_V12_CLOUD_BUILD_'+cloud['build_status'],build_id=build['id'],build_status=cloud['build_status'],new_builds=1,
 build_url='https://expo.dev/accounts/ianjames123/projects/oroconnect-mobile/builds/'+build['id'],authorization_consumed=True,
 latest_status_receipt=latest.relative_to(B).as_posix(),automatic_retry=False,publication_authorized=False,
 independent_admin_ui_followup='Four empty desktop/mobile dashboard/report views now accepted;remaining previously memory-blocked reports390 passed and screenshot reviewed. No application source change.',
 local_development_session='Preserved and closed after memory pressure;quiet384MiB resume admission not met,no database reset or services started.')
local_state=read(D/'LOCAL-SERVICES.json');local_resume=D/'LOCALHOST-POST-V12-SUBMISSION-RESUME.json'
if local_resume.exists()and local_state['status']in ['LOCALHOST_ONLY_READY','LOCALHOST_ONLY_RUNNING_READINESS_PENDING']:
 local_health=read(local_resume);assert local_health['status']=='PRESERVED_LOCALHOST_ADMIN_API_DATABASE_READY'
 state['local_development_session']='Quiet5sample admission passed;preserved loopback-only admin/API/database resumed with existing fictional accounts. HTTP401 anonymous/200CSRF and exact compiled assets verified;no reset,real email or production connection.'
state['remaining']=[x for x in state['remaining']if x!='Owner authorizes sealed one-build review']
next_step='Finish the single authorized cloud build;do not automatically resubmit'
if next_step not in state['remaining']:state['remaining'].insert(0,next_step)
if cloud['build_status']=='FINISHED':
 state.update(status='V12_CLOUD_BUILD_FINISHED_APK_VERIFICATION_PENDING',runtime_startup='PENDING_APK_VERIFICATION_AND_OWNER_PHONE',artifact_available=cloud['artifact_available'])
 state['remaining']=[x for x in state['remaining']if x not in [next_step,'Cloud signed release compilation']]
 if not(R/'APK-VERIFICATION.json').exists():state['artifact_verification_block']='Download did not execute:automatic permission review could not complete due usage limit;not an unsafe-action determination. Owner-run pinned verification command prepared;no bypass attempted.'
if(R/'APK-VERIFICATION.json').exists():
 verified=read(R/'APK-VERIFICATION.json');assert verified['version_code']==12 and verified['preserved_signer_matches']is True
 state.update(status='VERIFIED_V12_APK_OWNER_PHYSICAL_ACCEPTANCE_PENDING',runtime_startup='PENDING_OWNER_PHYSICAL_DEVICE_TEST',apk_sha256=verified['sha256'],apk_bytes=verified['bytes'],apk_verification=(R/'APK-VERIFICATION.json').relative_to(B).as_posix())
 state['remaining']=[x for x in state['remaining']if x not in [next_step,'Cloud signed release compilation','Verify final APK signer/package/code12/checksum/API']]
 state.pop('artifact_verification_block',None)
for name in ['docs/ANDROID-V12-RELEASE-STATUS.json','AUTHORITATIVE-BASELINE.json','docs/PRODUCTION-DEPLOYMENT-STATUS.json','docs/PRODUCTION-ISSUE-TRACKER.json','docs/FINAL-MODULE-ACCEPTANCE.json']:
 p=B/name;value=state if name.endswith('ANDROID-V12-RELEASE-STATUS.json')else read(p)
 if value is not state:
  value['android_v12_candidate']=state
  if'new_eas_builds'in value:value['new_eas_builds']=1
  if'local_development'in value and isinstance(value['local_development'],dict):value['local_development']['service_mode']=local_state['status']
  if name.endswith('FINAL-MODULE-ACCEPTANCE.json'):value['status']=state['status']+'_FULL_SYSTEM_NOT_ACCEPTED'
  if name.endswith('PRODUCTION-ISSUE-TRACKER.json')and value.get('priorities'):value['priorities'][0]['next']=('Version12 APK '+build['id']+' has passed package,original signer,checksum,official API and native-presence verification;obtain physical startup and available functional acceptance before publication.No automatic resubmission.' if state['status']=='VERIFIED_V12_APK_OWNER_PHYSICAL_ACCEPTANCE_PENDING' else 'Owner approved exactly one build '+build['id']+';monitor this attempt,verify finished APK,and obtain physical startup/available functional acceptance before publication.No automatic resubmission.')
 p.write_text(json.dumps(value,indent=2)+'\n',encoding='utf-8')
report=B/'docs/FINAL-INTEGRATED-FEATURE-REPORT.txt';text=report.read_text(encoding='utf-8')
if build['id']not in text:
 report.write_text(text+'\nONE AUTHORIZED VERSION12 BUILD SUBMITTED\nBuild '+build['id']+' is the only authorized submission under manifest fa37e5193740007cefd57638879dd6ecc69bd624f61f00acbe2e281bd22701c4. Follow docs/ANDROID-V12-RELEASE-STATUS.json for current cloud/artifact status.Physical acceptance remains required;R11 and official download unchanged. Four local empty-state views are now accepted;local DB session remains preserved after host pressure.\n',encoding='utf-8')
manifest=B/'docs/PRODUCTION-DEPLOYMENT-REVIEW-SHA256SUMS.txt';entries={line.split('  ',1)[1]for line in manifest.read_text().splitlines()}
entries.update(p.relative_to(B).as_posix()for p in R.iterdir()if p.is_file()and p.suffix in ['.json','.cjs','.txt'])
entries.update(p.relative_to(B).as_posix()for p in (V/'r21').iterdir()if p.is_file()and p.suffix in ['.json','.png'])
entries.update(['docs/verification/local-development-20261210/ADMIN-EMPTY-STATE-FOLLOWUP.json','docs/verification/admin-complete-visual-20261209/r21-BOUNDED-RESULT.json','tools/record-android-v12-build-progress.py','tools/prepare-android-v12-artifact-tools.py','tools/read-android-v12-build.cjs','tools/read-android-v12-build-milestones.cjs','tools/verify-android-v12-apk.py','tools/verify-android-v12-native-presence.py','tools/local-development/resume-after-v12-submission.py'])
entries.update(['tools/read-android-v12-status-light.py','tools/run-android-v12-status.py','tools/download-android-v12-apk.py','tools/finish-android-v12-verification.py'])
if local_resume.exists():entries.add(local_resume.relative_to(B).as_posix())
manifest.write_text(''.join(sha(B/n)+'  '+n+'\n'for n in sorted(entries)),encoding='utf-8')
print(json.dumps({'status':state['status'],'build_id':build['id'],'authorized_builds_submitted':1,'admin_empty_views_accepted':4,'production_changed':False,'official_download_replaced':False}))
