"""Record actual artifact verification and observed admission stop without altering approvals."""
from pathlib import Path
import hashlib,json,shutil
b=Path(__file__).resolve().parents[1];e=b/'docs/verification/official-local-integration-20261208-r1';r=b/'releases/android-20261209-r6'
def save(name,d):
    p=e/name
    if not p.exists():p.write_text(json.dumps(d,indent=2)+'\n',encoding='utf-8')
for name in ['APK-VERIFICATION.json','APK-NATIVE-PRESENCE.json','APK-DOWNLOAD.json']:
    p=e/('R6-'+name)
    if not p.exists():shutil.copyfile(r/name,p)
save('OPERATIONAL-UI-OWNER-ADMISSION-STOP.json',{'status':'OPERATIONAL_UI_RESTORATION_STOP_PRESERVE_NO_RETRY','phase':'ADMISSION','code':'SERVICE_GENERATION_CHANGED_STOP','routing_rollback':'NOT_NEEDED_NO_ROUTING_CHANGE','database_restore_executed':False,'exit_code':1,'production_r8_deployed':False})
save('OROBOT-OBSERVED-SERVICE-FAILURE.json',{'status':'EXISTING_QWEN_SERVICE_FAILED_ROOT_REASON_READ_REQUIRED','apache_invocation_unchanged':True,'mariadb_invocation_unchanged':True,'orobot_invocation_id':'7a007f1962ee4abaa8d37e59e990de64','orobot_active_state':'failed','orobot_result':'exit-code','orobot_exec_main_code':1,'orobot_exec_main_status':1,'orobot_state_change_utc':'2026-12-09 03:30:13 UTC','memory_peak_bytes':572907520,'memory_max_bytes':2147483648,'memory_swap_max_bytes':0,'cpu_quota':'1s','automatic_restart':'no','model_requests_sent':0,'services_started':False,'unprivileged_journal_entries_available':0,'safe_reason':'UNCONFIRMED_ROOT_READ_REQUIRED','unit_sha256':'1a7bb8214c13cfd6218c2e323f6c8a78027a79890d07bf1ac36a97c79ac0ea32','runner_sha256':'744952c1774aa324902006373d9c18b4a26a45191fe9fc246164f4df92ad6dcb'})
v=json.loads((r/'APK-VERIFICATION.json').read_bytes());p=b/'docs/PRODUCTION-DEPLOYMENT-STATUS.json';d=json.loads(p.read_bytes())
d['status']='SIGNED_APK_R6_VERIFIED_R8_ADMISSION_STOP_OROBOT_FAILED_DIAGNOSIS_PENDING'
d['production_verdict']='CURRENT_R7_ANALYTICS_ACCEPTANCE_PRESERVED; R8_UI_NOT_APPLIED_NO_ROUTING_CHANGE; ACTUAL_ORIGINAL_SIGNED_APK_VERIFIED; QWEN_SERVICE_CURRENTLY_FAILED_REASON_PENDING'
d['android_r6'].update(build_status='FINISHED',signature_verification='PASS',apk_sha256=v['sha256'],apk_bytes=v['bytes'],embedded_api_verified=True,native_camera_present=True,min_android_sdk=24,physical_device_tested=False)
d['operational_ui_r8'].update(deployed=False,admission_exit_code=1,admission_code='SERVICE_GENERATION_CHANGED_STOP',routing_changed=False)
d['engineering_blockers']=['Qwen service exited1 at03:30:13UTC. Apache/MariaDB unchanged. Root-only sanitized guard-reason read pending; no restart/inference or routing retry performed.','R8 operational UI is staged but stopped at admission before routing changes. Preserve it; require guarded continuation after diagnosis.','Verified v11 APK stable-download publication packet prepared; root publication and anonymous public checksum/DOM acceptance pending.','Physical Android acceptance and controlled production write acceptance remain pending; no authorized fictional resident/exclusion path exists.','Actual appointment schedule/document staff-fee rules and institutional real-biometric activation still require genuine approval.']
d['next_administrator_action']='Run the supplied hash-verified OROBOT-STOP-REASON.READONLY.COMMAND.txt once in root Bash; return fixed guard codes. Do not repeat the failed UI apply.'
p.write_text(json.dumps(d,indent=2)+'\n',encoding='utf-8')
p=b/'docs/FINAL-INTEGRATED-FEATURE-REPORT.txt';s=p.read_text(encoding='utf-8')
s=s.replace('71dc3096-8127-4a3e-bba1-c6ae71967c58 is IN_PROGRESS.','71dc3096-8127-4a3e-bba1-c6ae71967c58 FINISHED. Actual\n                          APK signature/package/v11/embedded API/ZIP passed. Native\n                          capture/gesture/privacy classes and CAMERA permission\n                          are present. Android7+/arm64. Physical tests pending.')
s+='''
CURRENT ADMISSION STOP AND ACTUAL APK -- LATEST EVIDENCE
R8 root apply stopped at ADMISSION with SERVICE_GENERATION_CHANGED_STOP before
ATTEMPT/routing changes. Do not rerun. Apache/MariaDB invocations are unchanged.
The existing Qwen service failed exit1 at03:30:13UTC; the root-only guard reason
is not yet available. Prior genuine inference remains valid historical evidence,
not a claim that the currently failed service is healthy. No restart was attempted.
Actual finished R6 APK is76,220,255bytes, original-signed and cryptographically
verified, SHA256 a9dce84d651dea51d81b531f7b4c2ef4ccb1fe49e46faf302e911a8418e98925.
Its embedded app.config and standalone bundle use the official production API.
Native capture module/activity/gesture/privacy classes are present, SDK24 minimum.
Stable-download publication packet contains only that verified APK, metadata and
checksum plus the guarded operator. No failed/incomplete build is published.
'''
p.write_text(s,encoding='utf-8',newline='\n')
print(json.dumps({'status':'ACTUAL_APK_AND_ADMISSION_STOP_RECONCILED','apk_verified':True,'website_r8_applied':False,'sealed_approvals_changed':False}))
