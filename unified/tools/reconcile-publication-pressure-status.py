"""Reconcile saved public acceptance and the owner-reported guarded stop.

No network, database, model request, or sealed release manifest mutation.
"""
from pathlib import Path
import hashlib,json

B=Path(__file__).resolve().parents[1]
E=B/'docs/verification/official-local-integration-20261208-r1'
def read(p):return json.loads(p.read_bytes())

def main():
    assert not (E/'PRESSURE-UI-CONTINUATION-OWNER-PASS.json').exists(),'HISTORICAL_RECONCILER_SUPERSEDED_BY_DEPLOYED_CONTINUATION'
    apk=read(E/'APK-ANONYMOUS-PUBLIC-READBACK.json')
    button=read(E/'APK-PUBLIC-BUTTON-ACCEPTANCE/RESULT.json')
    cache=read(E/'SCOPED-CACHE-SHAPE-LIVE-PASS.json')
    assert apk['status']=='VERIFIED_APK_ANONYMOUS_OFFICIAL_HTTPS_FULL_READBACK_PASS'
    assert button['status']=='ACTUAL_OFFICIAL_DOWNLOAD_BUTTON_ANONYMOUS_BROWSER_PASS'
    assert all(v['html_cache_blocks']==v['exact_download_blocks']==1 and v['total_matching_cache_headers']==2 for v in cache['vhosts'])
    continuation=B/'releases/production-pressure-ui-20261209-r1/SCOPED-CACHE-CONTINUATION.COMMAND.txt'
    pin=hashlib.sha256(continuation.read_bytes()).hexdigest()
    assert pin=='51b182035c542348f7880248ab37572fc7b822a2e3fa656ab70d4fa044f4639a'
    path=B/'docs/PRODUCTION-DEPLOYMENT-STATUS.json';d=read(path)
    d['status']='APK_PUBLISHED_ANONYMOUSLY_VERIFIED_R8_PRESSURE_CACHE_CONTINUATION_PENDING'
    d['production_verdict']='R7_LIVE_ACCEPTANCE_PRESERVED; ORIGINAL_SIGNED_V11_PUBLIC_DOWNLOAD_VERIFIED; R8_SOURCE_PREPARED_NOT_ROUTED; QWEN_CLOSED_AFTER_GUARDED_CACHE_STOP'
    d['engineering_blockers']=[
      'Prepared R8 source and private runtime binding await scoped cache continuation. The first pressure/UI attempt stopped before routing; it restored the old runner and closed its owned Qwen unit.',
      'Physical Android installation and integration acceptance remain pending. No authorized fictional resident account/exclusion path exists for live synthetic transaction writes.',
      'Actual appointment schedule confirmation, document staff/fee rules and institutional real-biometric activation require genuine authorized configuration or approval.'
    ]
    d['next_administrator_action']='Execute the supplied hash-verified SCOPED-CACHE-CONTINUATION.COMMAND.txt once in root Bash. Return JSON and OFFICIAL_PRESSURE_UI_CONTINUATION_EXIT_CODE; preserve state on failure, no retry.'
    d['android_candidate']['historical_candidate_superseded_by']='android_r6'
    d['android_r6'].update(apk_published=True,anonymous_full_checksum_verified=True,website_button_verified=True,
      stable_url=apk['stable_url'],signer_sha256='f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b',
      physical_device_tested=False,download_button_evidence='docs/verification/official-local-integration-20261208-r1/APK-PUBLIC-BUTTON-ACCEPTANCE/RESULT.json')
    d['operational_ui_r8'].update(source_prepared=True,source_root='/opt/oroconnect-official-release-20261209-r8',
      deployed=False,routing_changed=False,latest_stop_phase='ATOMIC_ROUTING_AND_CONFIGURATION_BINDING',
      latest_stop_code='EXISTING_CACHE_POLICY_REQUIRED',cache_shape_read_only_confirmation='PASS_HTML_AND_DOWNLOAD_BLOCKS_EACH_PRESENT_ONCE')
    d['orobot_current_runtime']={
      'status':'INACTIVE_AFTER_OWNED_CORRECTION_ROLLBACK_CONTINUATION_PENDING',
      'original_guard_stop_reason':'SUSTAINED_HOST_PRESSURE',
      'historical_pressure_source':'NOT_RECORDED_NO_WORKLOAD_ATTRIBUTION',
      'original_peak_bytes':572907520,'memory_max_bytes':2147483648,
      'current_invocation_id':'5012c8b8f4684178b7076fda92ac4b13',
      'current_runner_restored_sha256':'744952c1774aa324902006373d9c18b4a26a45191fe9fc246164f4df92ad6dcb',
      'corrected_runner_sha256':'40de63ca60c7548f62d67c04c814ed2a7b0a6dd2bc42e4584414c8399dd756c7',
      'correction':'PAUSE_OWNED_SERVER_AND_WITHDRAW_ADMISSION_DURING_PRESSURE_RESUME_SAME_PROCESS_AFTER_QUIET',
      'resource_limits_unchanged':True,'automatic_restart':False,'inference_retry':False,
      'genuine_application_acceptance':'HISTORICAL_PASS_6597MS_NOT_CURRENT_HEALTH',
      'prepared_continuation_sha256':pin,'prepared_continuation_executed':False}
    path.write_text(json.dumps(d,indent=2)+'\n',encoding='utf-8',newline='\n')
    path=B/'docs/FINAL-INTEGRATED-FEATURE-REPORT.txt';text=path.read_text(encoding='utf-8')
    text=text.replace('                          Existing Download APK design remains; verified stable\n                          /downloads/OroConnect.apk and release metadata are still\n                          pending a finished signed artifact. Device test pending.',
      '                          Existing Download APK button now serves the verified\n                          signed artifact at /downloads/OroConnect.apk. Full\n                          anonymous HTTPS checksum and actual mobile-width button\n                          acceptance passed; version/build/size are visible.\n                          Physical installation and mobile workflows remain pending.')
    start=text.index('ESSENTIAL REMAINING ACCEPTANCE\n');end=text.index('\nDetailed evidence:',start)
    text=text[:start]+'''ESSENTIAL REMAINING ACCEPTANCE
1. Complete the scoped cache continuation for the prepared R8 UI and pressure-safe
   Qwen runner. Verify signed-in locked identity interfaces and removed DEMO nav.
2. Install the already published original-signed v11 APK on a supported physical
   Android device. Verify launch and official backend connectivity, then genuine
   authorized account workflows without sending credentials or identity evidence.
3. Appointment/complaint writes and their audit/notification outcomes require an
   explicitly authorized fictional fixture and reviewed production exclusion path.
   None exists currently. Do not use real residents or bypass DEMO login controls.
4. Obtain actual schedule/document policies and institutional KYC activation
   approval. Missing policies remain restrictions, not fabricated working results.
'''+text[end:]
    start=text.index('CURRENT ADMISSION STOP AND ACTUAL APK -- LATEST EVIDENCE\n')
    text=text[:start]+'''CURRENT PRESSURE/CACHE STOP AND VERIFIED PUBLIC APK
The root journal confirmed SUSTAINED_HOST_PRESSURE, not an out-of-memory kill.
The original Qwen peak was572,907,520bytes against the unchanged2GiB limit. The
historical source of host pressure was not recorded and is not attributed to a
particular workload. Earlier genuine application inference remains historical
acceptance; it is not evidence that the currently closed Qwen service is healthy.

The reviewed pressure correction pauses only the owned Qwen server, withdraws
native admission and resumes the same process after quiet samples. Memory/swap,
CPU, reserve, network and process-ownership guards remain unchanged. Seven pressure
checks, six existing runtime checks and a real Linux owned-process pause/resume
fixture passed without model benchmarks. No automatic restart or inference retry.

The first root correction prepared immutable R8 source and private versioned
configuration, started the corrected runner and passed native PHP admission. It
then stopped before routing: its UI helper incorrectly counted the APK cache
header together with the HTML cache header. The owned service was closed and the
old runner restored. Public R7 routing and verified APK alias remain unchanged.
Read-only live checks confirm one exact HTML block and one exact download block
in each vhost. A scoped continuation is prepared and awaiting root execution; it
does not rerun the consumed entry point or rebuild prepared source/configuration.

Actual finished R6 APK is76,220,255bytes, original-signed, package
com.oroconnect.mobile, versionCode11. SHA256:
a9dce84d651dea51d81b531f7b4c2ef4ccb1fe49e46faf302e911a8418e98925
Both embedded app.config and standalone bundle use the official production API.
Native camera/module/activity/gesture/privacy classes are present, SDK24 minimum,
arm64. Physical camera and application workflows remain untested.

PUBLICATION AND ANONYMOUS ACCEPTANCE: PASSED
https://oroconnect.tech/downloads/OroConnect.apk
The existing /download button points to this stable official URL and displays
version1.0.0, build11 and72.7MB. A fresh anonymous phone-width browser passed button
and layout checks. Full external HTTPS download matched the signed local bytes,
without redirects, Expo login or credentials. No new APK build is required.
'''
    path.write_text(text,encoding='utf-8',newline='\n')
    print(json.dumps({'status':'PUBLICATION_AND_PRESSURE_STATUS_RECONCILED','apk_published_verified':True,'r8_live':False,'qwen_currently_active':False,'root_continuation_pending':True}))

if __name__=='__main__':main()
