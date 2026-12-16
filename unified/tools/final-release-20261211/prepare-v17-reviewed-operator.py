"""Prepare an inertly testable one-build operator. No authorization or EAS call."""
from pathlib import Path
import hashlib,json,re,shutil
B=Path(__file__).resolve().parents[2];R=B/'releases/android-final-v17-20261211-r2';P=B/'releases/android-final-v16-20261211-r2'
read=lambda p:json.loads(p.read_bytes());sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert not(R/'start-build.cjs').exists(),'PRESERVE_OPERATOR'
for n in['PREFLIGHT-R4-RESOURCE.json','TYPES-R2-RESOURCE.json','REGISTRATION-TESTS-RESOURCE.json']:assert read(R/n)['status']=='PASS','AVAILABLE_CHECK_REQUIRED'
h=read(R/'HERMES-ARTIFACT-VERIFICATION.json');assert h['status']=='PRODUCED_HERMES_ARTIFACT_VERIFIED'and h['actual_hermes_disassembly_exit']==0 and h['export_runner_claimed_pass']is False
log=(R/'REGISTRATION-TESTS.log').read_text();count=int(re.search(r'^# pass ([0-9]+)$',log,re.M)[1]);assert re.search(r'^# fail 0$',log,re.M)and count>=100
inventory=read(R/'SOURCE-INVENTORY.json');assert sha(R/'SOURCE-INVENTORY.json')==h['frozen_inventory_sha256']
for row in inventory['inventory']:assert sha(R/'source'/row['path'])==row['sha256']
a=read(P/'AVAILABLE-PREBUILD-ACCEPTANCE.json');a.update(status='AVAILABLE_V17_PREBUILD_CHECKS_PASS_PHYSICAL_ACCEPTANCE_PENDING',
 tested_candidate_inventory_sha256=sha(R/'SOURCE-INVENTORY.json'),historical_v16_mobile_cases=550,
 registration_cases=count,mobile_tests=None,manual_photo_http_checks=32,photo_resume_http_checks=11,
 hermes='PRODUCED_HERMES_ARTIFACT_VERIFIED',hermes_export_runner_pass=False,hermes_actual_disassembly_pass=True,
 typescript='PASS',physical_restored_registration_tested=False,production_basic_runtime_accepted=False,
 public_registration_activation_authorized=False,production_deployment_authorized=False,
 evidence_limits='Affected registration cases executed with substituted native widgets; no new physical Android acceptance. New actual local PHP/Tesseract/MariaDB/photo/manual-decision/recovery checks use captured local OTP. Prior genuine Gmail, v14-v16, cookie, document and attachment evidence is preserved at its original scope. Export wrote a complete bundle before the wrapper deadline; independent Hermes bytecode decoding and all metadata assets verified, with the original stopped process receipt preserved.')
(R/'AVAILABLE-PREBUILD-ACCEPTANCE.json').write_text(json.dumps(a,indent=2)+'\n')
shutil.copyfile(P/'remote-metadata.cjs',R/'remote-metadata.cjs')
s=(P/'start-build.cjs').read_text()
for old,new in [('V16','V17'),('code16','code17'),('inventory.files===244','inventory.files===245'),('version_code===16','version_code===17'),('version_code:16','version_code:17'),('cfg.android.versionCode===16','cfg.android.versionCode===17'),("context.flavor))==='16'","context.flavor))==='17'"),('buildVersion)<=15','buildVersion)<=16'),('Number(x.appBuildVersion)>=16','Number(x.appBuildVersion)>=17'),("appBuildVersion)==='16'","appBuildVersion)==='17'"),
 ('scope.real_identity_processing_authorized===false&&scope.facial_processing_mandatory===false','scope.public_registration_enabled===false&&scope.sms_enabled===false'),
 ('acceptance.mobile_tests===550&&acceptance.restored_registration_http_checks===18',f'acceptance.registration_cases==={count}&&acceptance.manual_photo_http_checks===32&&acceptance.photo_resume_http_checks===11'),
 ("acceptance.hermes==='PASS_BASIC_SCOPE_VERSION16'","acceptance.hermes==='PRODUCED_HERMES_ARTIFACT_VERIFIED'&&acceptance.hermes_export_runner_pass===false&&acceptance.hermes_actual_disassembly_pass===true")]:
 assert old in s,'OPERATOR_ANCHOR_REQUIRED:'+old;s=s.replace(old,new)
(R/'start-build.cjs').write_text(s,encoding='utf-8')
assert not(R/'OWNER-V17-ONE-BUILD-AUTHORIZATION.json').exists()
members=['source/'+v['path']for v in inventory['inventory']]+[
 'BUILD-SCOPE.json','SOURCE-INVENTORY.json','SOURCE-SHA256SUMS.txt','PUBLIC-SOURCE.tar','PUBLIC-ARCHIVE-INTEGRITY.json',
 'PREBUILD-SOURCE-CHECKS.json','ARCHIVE-INSPECTION.json','AVAILABLE-PREBUILD-ACCEPTANCE.json','V16-TO-V17-DELTA.json',
 'remote-metadata.cjs','start-build.cjs','REVIEW-NOTES.txt','HERMES-ARTIFACT-VERIFICATION.json',
 'TYPES-R2-RESOURCE.json','PREFLIGHT-R4-RESOURCE.json','EXPORT-R2-RESOURCE.json','REGISTRATION-TESTS-RESOURCE.json']
(R/'REVIEW-TEST-MEMBERS.json').write_text(json.dumps(members,indent=2)+'\n')
t=(B/'tools/final-release-20261211/test-final-v16-operator.cjs').read_text()
for old,new in [('android-final-v16-20261211-r1','android-final-v17-20261211-r2'),('V16','V17'),('v16','v17'),('.length,244','.length,245'),('complete_manifest_source_files:244','complete_manifest_source_files:245'),('version_code:16','version_code:17'),('versionCode:16','versionCode:17'),("appBuildVersion:'16'","appBuildVersion:'17'"),("appBuildVersion='16'","appBuildVersion='17'")]:
 assert old in t,'TEST_ANCHOR_REQUIRED:'+old;t=t.replace(old,new)
out=B/'tools/final-release-20261211/test-final-v17-operator.cjs';assert not out.exists();out.write_text(t,encoding='utf-8')
print(json.dumps(dict(status='CODE17_REVIEW_OPERATOR_PREPARED_NO_AUTHORIZATION_NO_BUILD',registration_cases=count,actual_cloud_requests=0,production_changed=False)))
