"""Update living progress from the one authorized build and bounded local tests."""
from pathlib import Path
from datetime import datetime,timezone
import hashlib,json
B=Path(__file__).resolve().parents[1];R=B/'releases/android-v13-20261210-r1';D=B/'docs';E=D/'verification/android-cookie-crash-20261210';V=D/'verification/admin-complete-visual-20261209'
read=lambda p:json.loads(p.read_bytes());sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
submitted=read(R/'BUILD-SUBMISSION.json');assert submitted['status']=='BUILD_SUBMITTED_NOT_YET_COMPLETED'and submitted['exit_code']==0 and len(submitted['builds'])==1
build=submitted['builds'][0];assert build['id']=='a5682066-a23c-4352-8c9b-1a9090ba15a0'and build['version']=='13'
authorization=read(R/'OWNER-ONE-BUILD-AUTHORIZATION.json');assert authorization['review_sha256']=='4ae4f7bee156734ec582ee22e8c4c0efa86f27098413a4d8bc5972b28d8292e0'
authorization['consumed_by_build']=build['id'];(R/'OWNER-ONE-BUILD-AUTHORIZATION.json').write_text(json.dumps(authorization,indent=2)+'\n')
cloud=read(max(R.glob('BUILD-STATUS-*.json'),key=lambda p:p.stat().st_mtime));assert cloud['build_id']==build['id']and cloud['version_code']=='13'
state=read(D/'ANDROID-V13-RELEASE-STATUS.json');state.update(status='ONE_AUTHORIZED_V13_CLOUD_BUILD_'+cloud['build_status'],build_id=build['id'],build_status=cloud['build_status'],build_authorized=True,authorization_consumed=True,new_eas_builds=1,build_url='https://expo.dev/accounts/ianjames123/projects/oroconnect-mobile/builds/'+build['id'],physical_device_tested=False,updated_at=datetime.now(timezone.utc).isoformat())
if cloud['build_status']=='FINISHED':state.update(status='V13_CLOUD_FINISHED_APK_VERIFICATION_PENDING',artifact_available=cloud['artifact_available'])
if cloud['build_status']=='ERRORED':
 failures=sorted(R.glob('BUILD-FAILURE-DIAGNOSTIC-*.json'))
 state.update(status='V13_CLOUD_FAILED_RESOURCE_MERGE_NO_APK_NO_RETRY',artifact_available=False,further_build_authorized=False,failed_task=':app:mergeReleaseJavaResource',failure_root_cause='Four dependency JARs duplicate META-INF/versions/9/OSGI-INF/MANIFEST.MF',next='Test an exact metadata-only packaging exclusion locally;prepare a separate concrete reviewed candidate before requesting one fresh build approval.')
 if failures:state['cloud_failure_evidence']=failures[-1].relative_to(B).as_posix()
 merge=E/'AGP-JAVA-RESOURCE-MERGE-REGRESSION.json'
 if merge.exists():state['local_resource_merge_correction']=read(merge)
followup=B/'releases/android-v13-20261210-r2'
if(followup/'REVIEW-SHA256SUMS.txt').exists():
 proof=read(followup/'FINAL-REVIEW-READBACK.json');assert proof['review_sha256']==sha(followup/'REVIEW-SHA256SUMS.txt')
 state.update(status='CORRECTED_V13_R2_REVIEW_READY_FRESH_APPROVAL_REQUIRED',candidate=followup.relative_to(B).as_posix(),previous_review_sha256='4ae4f7bee156734ec582ee22e8c4c0efa86f27098413a4d8bc5972b28d8292e0',review_sha256=proof['review_sha256'],start_script_sha256=sha(followup/'start-build.cjs'),previous_build_id=build['id'],previous_build_status=cloud['build_status'],build_authorized=False,further_build_authorized=False,previous_one_build_approval_consumed=True,changed_uploaded_files=['android/app/build.gradle','eas.json'],next='Obtain fresh explicit approval of the separately sealed resource-only correction. No new build has been submitted;original approval is consumed.')
 state['checks'].update(source_config_archive=637,actual_agp_resource_merge_negative_and_positive='PASS',operator_inert_guards=15,typescript='Exact unchanged TypeScript prior pass reused',hermes_release_export='Fresh follow-up binding export PASS')
if(R/'APK-VERIFICATION.json').exists()and(R/'APK-COOKIE-LINKAGE.json').exists()and(R/'APK-NATIVE-PRESENCE.json').exists():
 apk=read(R/'APK-VERIFICATION.json');cookie=read(R/'APK-COOKIE-LINKAGE.json');assert apk['preserved_signer_matches']is True and not cookie['legacy_missing_util_reference_dex']
 state.update(status='V13_SIGNED_APK_AND_COOKIE_LINKAGE_VERIFIED_OWNER_PHYSICAL_ACCEPTANCE_PENDING',apk_sha256=apk['sha256'],apk_bytes=apk['bytes'],full_signed_apk_static_verification='PASS',full_signed_cookie_linkage='PASS')
dialog=V/'r23/RESULT.json'
if dialog.exists():
 r=read(dialog);assert r['status']=='LOCAL_FICTIONAL_DIALOG_VISUAL_AND_KEYBOARD_ACCEPTANCE_PASS'and len(r['results'])==6
 for row in r['results']:
  assert row['writes']==row['identity_requests']==0 and not row['horizontal_page_overflow']and not row['render_errors']
  assert all(value is True for key,value in row['dialog_acceptance'].items()if key!='field_count')
 state['independent_admin_acceptance']={'status':'SIX_FICTIONAL_DIALOG_DESKTOP_MOBILE_VIEWS_AND_KEYBOARD_PASS','modules':['Resident creation form open/cancel only','Announcement read-only dialog','Complaint detail dialog open/close only'],'viewports':[1440,390],'external_requests_blocked':True,'database_writes':0,'production_changed':False,'scope':'Actual compiled components;fixture adapters,not live operational acceptance','manual_screenshot_inspection':'Resident390,complaint1440,announcement390 inspected','earlier_stop':'r22 selector matched the backdrop button;no application defect or write inferred;corrected selector r23 passes'}
(D/'ANDROID-V13-RELEASE-STATUS.json').write_text(json.dumps(state,indent=2)+'\n')
for name in ['AUTHORITATIVE-BASELINE.json','docs/PRODUCTION-DEPLOYMENT-STATUS.json','docs/PRODUCTION-ISSUE-TRACKER.json','docs/FINAL-MODULE-ACCEPTANCE.json']:
 p=B/name;d=read(p);d['android_v13_candidate']=state
 if'new_eas_builds'in d:d.update(new_eas_builds=2,new_eas_builds_scope='One authorized v12 plus one authorized v13 submission in this current baseline;historical v11 builds separate')
 if name.endswith('FINAL-MODULE-ACCEPTANCE.json'):
  d['status']=state['status']+'_FULL_SYSTEM_PHYSICAL_ACCEPTANCE_PENDING';d['updated_at']=state['updated_at']
  for row in d.get('rows',[]):
   if row.get('module')=='Admin dashboard'and dialog.exists():row['additional_local_dialog_acceptance']=state['independent_admin_acceptance']
   if'Android'in row.get('module','')or'APK'in row.get('module',''):row['version13_current_status']=state['status']
 if name.endswith('PRODUCTION-ISSUE-TRACKER.json'):
  if d.get('priorities'):d['priorities'][0]['next']=state.get('next','Monitor the single approved version13 build '+build['id']+';verify signed APK and corrected cookie bytecode;obtain owner physical login/session/function acceptance before publication.No automatic resubmission.')
  for issue in d.get('issues',[]):
   if issue['id']=='ANDROID-STARTUP':issue.update(status='V12_NATIVE_COOKIE_CRASH_CONFIRMED_V13_CORRECTION_BUILD_'+cloud['build_status'],root_cause='Amplify coreOkHttp5.4.0 plus RN/Expo URLConnection4.9.2 references absent internal.Util;physical v12 trace and exact APK/class reproduction confirm defect.',correction='Aligned5.4.0 BOM/URLConnection and preBuild guard;actual graph,JVM/Android-class cookie regression,PHP session and D8linkage pass.',evidence='docs/verification/android-cookie-crash-20261210/INCIDENT-AND-CORRECTION.json',next='Verify finished v13 signed APK then physical login/session acceptance.',remaining_dependencies='Corrected full signed Android runtime and physical workflow acceptance.',implementation_status='NATIVE_COOKIE_CORRECTION_FROZEN_AND_AUTHORIZED_BUILD_SUBMITTED')
   if issue['id']=='ANDROID-PUBLICATION':issue.update(status='V13_APPROVED_BUILD_SUBMITTED_PUBLICATION_NOT_AUTHORIZED',remaining_dependencies='Signed v13 package/signer/API/cookie linkage verification,physical login/session and required functional acceptance before replacing website download.')
   if cloud['build_status']=='ERRORED'and issue['id']=='ANDROID-STARTUP':issue.update(status=state['status'],next=state['next'],additional_confirmed_defect=state['failure_root_cause'],required_correction='Native cookie ABI alignment is confirmed and locally corrected. Exact resource merge collision is also reproduced and corrected locally;full signed APK and physical acceptance remain.',confirmed_issue='V12 physical cookie ABI crash;first V13 cloud build stopped on duplicate OSGi manifest resource.',implementation_status=state['status'],remaining_dependencies='Fresh separate build approval,signed APK verification and physical login/session acceptance.')
   if cloud['build_status']=='ERRORED'and issue['id']=='ANDROID-PUBLICATION':issue.update(status='V13_NO_ARTIFACT_CLOUD_RESOURCE_MERGE_FAILURE',remaining_dependencies='Separate approved corrected build,signed APK verification and owner physical acceptance.No automatic retry.')
   if issue['id']=='OLDER-APK-STARTUP-COMPARISON':issue.update(status='EXACT_V10_V11_V12_COOKIE_ABI_DIFFERENCE_CONFIRMED',remaining_dependencies='Physical v13 networking and available workflows.V10startup alone does not establish all submissions;37current form/database checks remain separate.')
   if issue['id']=='ANDROID-REMOTE-NOCOST-ELIGIBILITY':issue['remaining_dependencies']='Firebase remains postponed with no billing/project changes;physical v12 trace is now available,so this is not needed to identify the confirmed cookie defect.'
   if issue['id']=='ADMIN-UX-REPORT-HIERARCHY'and dialog.exists():issue['additional_dialog_acceptance']=state['independent_admin_acceptance']
 p.write_text(json.dumps(d,indent=2)+'\n')
report=D/'FINAL-INTEGRATED-FEATURE-REPORT.txt';text=report.read_text(encoding='utf-8')
if build['id']not in text:report.write_text(text+'\nONE AUTHORIZED VERSION13 BUILD SUBMITTED\nBuild '+build['id']+' under approved manifest4ae4f7bee156734ec582ee22e8c4c0efa86f27098413a4d8bc5972b28d8292e0. Follow docs/ANDROID-V13-RELEASE-STATUS.json. No production change/publication/automatic retry. Six local fictional dialog views now verify actual opening,styling,Tab/ShiftTab focus confinement,Escape and focus return;no transaction writes or identity requests.\n',encoding='utf-8')
manifest=D/'PRODUCTION-DEPLOYMENT-REVIEW-SHA256SUMS.txt';entries={line.split('  ',1)[1]for line in manifest.read_text().splitlines()}
entries.update(p.relative_to(B).as_posix()for p in R.iterdir()if p.is_file()and p.suffix in ['.json','.cjs','.txt'])
for root in [V/'r23']:
 if root.exists():entries.update(p.relative_to(B).as_posix()for p in root.iterdir()if p.is_file())
for name in ['r22-BOUNDED-RESULT.json','r23-BOUNDED-RESULT.json']:
 if(V/name).exists():entries.add((V/name).relative_to(B).as_posix())
entries.update(p.relative_to(B).as_posix()for p in (B/'tools').iterdir()if p.is_file()and any(k in p.name for k in ['v13','dialog']))
entries.add('tools/decode-bounded-brotli.cjs')
entries.update(p.relative_to(B).as_posix()for p in E.glob('AGP-JAVA-RESOURCE-MERGE*')if p.is_file())
entries.update(p.relative_to(B).as_posix()for p in E.glob('regression-runs/*/AGP-JAVA-RESOURCE-MERGE*')if p.is_file())
if followup.exists():entries.update(p.relative_to(B).as_posix()for p in followup.iterdir()if p.is_file()and p.suffix in ['.json','.cjs','.txt'])
manifest.write_text(''.join(sha(B/name)+'  '+name+'\n'for name in sorted(entries)))
print(json.dumps({'status':state['status'],'build_id':build['id'],'authorized_v13_submissions':1,'production_changed':False,'official_download_changed':False}))
