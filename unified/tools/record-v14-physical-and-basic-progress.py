"""Reconcile owner acceptance and separately tested basic flow; no cloud or production action."""
from pathlib import Path
from datetime import datetime,timezone
import csv,hashlib,json
B=Path(__file__).resolve().parents[1];D=B/'docs';E=D/'verification/mobile-v14-20261210';L=D/'verification/local-development-20261210';R=B/'releases/android-v14-20261210-r1'
read=lambda p:json.loads(p.read_bytes());sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
def write(p,v):p.write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8')
now=datetime.now(timezone.utc).isoformat();apk=read(R/'OWNER-PHONE-TEST-DOWNLOAD.json');http=read(L/'BASIC-REGISTRATION-ACTUAL-HTTP-r4.json');ui=read(L/'BASIC-REGISTRATION-UI-r2.json')
assert apk['version_code']==14 and apk['corrected_cookie_classes_present']is True and apk['legacy_missing_util_reference_absent']is True
assert http['status']=='ACTUAL_BASIC_MANUAL_REGISTRATION_HTTP_PASS'and all(x['pass']for x in http['checks'])and http['biometric_provider_calls']==0
assert ui['success']is True and ui['numPassedTests']==ui['numTotalTests']==9
physical={'status':'OWNER_REPORTED_V14_PHYSICAL_CORE_AND_CAPTURE_PASS','recorded_at':now,'build_id':apk['build_id'],'apk_sha256':apk['sha256'],
 'source':'Owner explicitly reported successful installed version14 physical test in this conversation.',
 'checks':{key:'PASS'for key in ['installation','startup','login','session_persistence','bottom_navigation','orobot_positioning','appointment_calendar','complaint_camera','complaint_gallery']},
 'limits':{'physical_complaint_attachment_upload':'NOT TESTED','basic_registration':'POLICY RESTRICTED','real_registration_gmail_delivery':'NOT TESTED','official_publication':'NOT AUTHORIZED BY THIS ACCEPTANCE'},
 'production_r11_changed':False,'additional_build_authorized':False}
path=E/'OWNER-V14-PHYSICAL-ACCEPTANCE.json';assert not path.exists();write(path,physical)
state=read(D/'ANDROID-V14-RELEASE-STATUS.json');state.update(status='V14_SIGNED_APK_OWNER_PHYSICAL_CORE_PASS_BASIC_MANUAL_LOCAL_ACTIVE',updated_at=now,build_authorized=True,new_eas_builds=1,apk_built=True,build_id=apk['build_id'],apk_verified=True,physical_acceptance=physical,approval_consumed=True,automatic_retry=False)
state['native_baseline']['v14_signed_apk_verified']=True
state['basic_registration']={'primary_design':'Basic OCR-Assisted KYC with Manual Administrator Verification','actual_local_http':'PASS','actual_http_checks':len(http['checks']),'staff_component_checks':9,'genuine_tesseract':True,'encrypted_evidence_and_authorized_viewing':'PASS','captured_local_otp':'PASS','real_gmail_delivery':'NOT TESTED','facial_comparison_required':False,'automatic_identity_approval':False,'production_adapter':'NOT IMPLEMENTED_OR_AUTHORIZED','v14_backend_only_enablement':False,'mobile_javascript_change_required':True,'new_native_change_required':'NOT ESTABLISHED','additional_eas_build_started':False}
state['next_steps']=['Preserve owner-accepted v14 startup/networking/capture/layout baseline.','Complete independent basic mobile navigation and approved production admission;do not mutate sealed v14.','Authorize controlled genuine registration Gmail delivery with a private test mailbox when ready.','Obtain one consolidated document/privacy/reviewer policy record.','Prepare TextBee privately;no live send or activation.','Hold final publication and deployment until remaining acceptance/authority is satisfied.']
write(D/'ANDROID-V14-RELEASE-STATUS.json',state)
for rel in ['AUTHORITATIVE-BASELINE.json','docs/PRODUCTION-DEPLOYMENT-STATUS.json','docs/PRODUCTION-ISSUE-TRACKER.json','docs/FINAL-MODULE-ACCEPTANCE.json']:
 p=B/rel;v=read(p);v.update(status=state['status'],updated_at=now,current_android_version=14,current_android_apk_sha256=apk['sha256'],current_android_owner_physical_core='PASS',current_basic_manual_local='PASS',current_release_status='docs/ANDROID-V14-RELEASE-STATUS.json',official_website_download_changed=False,production_r11_changed=False,new_eas_builds_this_approval=1)
 if rel.endswith('PRODUCTION-DEPLOYMENT-STATUS.json'):v['production_verdict']='HOLD_CONSOLIDATED_RELEASE_PENDING_BASIC_REGISTRATION_AUTHORITY_DOCUMENT_POLICIES_AND_REMAINING_ACCEPTANCE; V14_PHYSICAL_CORE_PASS'
 if isinstance(v.get('issues'),list):
  v['issues'].append({'id':'BASIC-MANUAL-REGISTRATION','status':'LOCAL_HTTP_AND_STAFF_COMPONENT_PASS_PRODUCTION_AND_MOBILE_ADMISSION_PENDING','module':'Basic OCR-assisted KYC','details':state['basic_registration']})
  for issue in v['issues']:
   if issue.get('module')in ['Complaint camera','Camera return','Complaint gallery','Bottom navigation','OroBot position','Appointment presentation']:issue['physical_v14']='PASS';issue['status']='V14_OWNER_PHYSICAL_PASS'
 write(p,v)
fields=['feature','source','ui','native_runtime','backend','database','admin_integration','physical_test','production_readiness','scope']
rows=[
 ['Android startup/login/session','PASS','PASS','PASS','PASS','PARTIAL','NOT TESTED','PASS','PARTIAL','Verified original-signed v14 and owner physical startup/login/session acceptance'],
 ['Automatic appointments','PASS','PASS','PASS','PASS','PASS','PASS','PASS','PASS','Preserved APT-00000011 mobile/database/live-admin proof;v14 calendar owner pass'],
 ['Complaint receipt/history','PASS','PASS','PASS','PASS','PASS','PARTIAL','PASS','PARTIAL','Existing physical reference/history;no new production complaint'],
 ['Complaint camera/gallery','PASS','PASS','PASS','PASS','PASS','PARTIAL','PASS','PARTIAL','Owner v14 native camera/gallery pass;does not establish upload'],
 ['Complaint JPEG upload','PASS','PASS','NOT TESTED','PASS','PASS','PASS','NOT TESTED','PARTIAL','Actual isolated multipart/protected owner/admin retrieval;physical transport pending'],
 ['Bottom navigation/OroBot placement','PASS','PASS','PASS','PASS','NOT TESTED','NOT TESTED','PASS','PARTIAL','Owner physicalv14 pass'],
 ['OroBot answers','PASS','PASS','PASS','PASS','NOT TESTED','NOT TESTED','PASS','PARTIAL','Reuse genuine Qwen web and owner phone proof;no repeated inference'],
 ['Document requests','PASS','PASS','NOT TESTED','PASS','PASS','PASS','BLOCKED','CONFIGURATION REQUIRED','Three actual isolated flows pass;approved production policy/requirements/current fees missing'],
 ['Basic OCR/manual registration','PARTIAL','PARTIAL','NOT TESTED','PASS','PASS','PARTIAL','NOT TESTED','POLICY RESTRICTED','Actual fictional Tesseract/captured OTP/encrypted intake/staff approval-rejection/fresh login;mobile gate and production adapter still pending'],
 ['Registration Gmail delivery','PARTIAL','PARTIAL','NOT TESTED','PARTIAL','PASS','PARTIAL','NOT TESTED','NOT TESTED','Development captured OTP is not genuine Gmail registration delivery'],
 ['Optional enhanced facial comparison','PASS','PARTIAL','NOT TESTED','PARTIAL','PARTIAL','PARTIAL','NOT TESTED','POLICY RESTRICTED','YuNet/SFace retained;not required by basic design'],
 ['TextBee notifications','PARTIAL','PARTIAL','NOT TESTED','PARTIAL','PARTIAL','PARTIAL','NOT TESTED','BLOCKED','Existing guarded outboxes retained;private gateway/key/free quota/recipient/live send not verified'],
 ['Official APK publication','PASS','PARTIAL','PASS','NOT TESTED','NOT TESTED','NOT TESTED','PARTIAL','BLOCKED','V14 core physically accepted;owner holds publication until remaining requirements']]
with(D/'CURRENT-V14-ACCEPTANCE-MATRIX.csv').open('w',newline='',encoding='utf-8')as f:w=csv.writer(f);w.writerow(fields);w.writerows(rows)
checkpoint='OROCONNECT CURRENT ENGINEERING CHECKPOINT — '+now+'\n\n'
checkpoint+='V14 original-signed APK verified;owner physical startup/login/session,tab layout,OroBot placement,calendar,complaint camera/gallery PASS. Production R11 and website download unchanged.\n'
checkpoint+='One approved EAS build consumed. No second build,paid provider,automatic retry,TextBee send or production cutover.\n'
checkpoint+='APT-00000011 remains accepted mobile-to-database-to-live-admin evidence. No duplicate booking.\n\n'
checkpoint+='Basic registration: actual isolated TypeScript/Tesseract/captured OTP/encrypted intake/manual staff decision/Masterlist link/fresh login PASS. Rejection and permission/replay guards PASS. '+str(len(http['checks']))+' actual HTTP checks;9 mounted staff-component checks;31 capability checks;35 notification checks.\n'
checkpoint+='Found and fixed manual-state submission rollback: registration notification guard allowed only awaiting_biometrics;pending notices now also accept admin_review while automatic approval stays strict. Failed r2/r3 preserved.\n'
checkpoint+='V14 cannot enable basic registration through backend configuration alone: compiled navigation gate and disabled updates require a future mobile JavaScript release,separately authorized. No new native change established.\n\n'
checkpoint+='Remaining: complete basic mobile/server production admission;genuine Gmail registration delivery;authorized notices/profiles/key/retention/reviewers;three approved document configurations;physical attachment-upload/admin response acceptance;TextBee private gateway readiness and separately authorized send;final consolidated cutover/publication.\n'
checkpoint+='See BASIC-REGISTRATION-ACTIVATION-CHECKLIST.txt and REMAINING-PRODUCTION-CONFIGURATION-DECISIONS.txt for one consolidated external-input inventory.\n'
for name in ['V14-LOCAL-ENGINEERING-CHECKPOINT.txt','FINAL-INTEGRATED-FEATURE-REPORT.txt']:(D/name).write_text(checkpoint,encoding='utf-8')
print(json.dumps({'status':state['status'],'actual_basic_http_checks':len(http['checks']),'staff_component_tests':9,'new_eas_builds_this_approval':1,'production_changed':False,'official_download_changed':False}))
