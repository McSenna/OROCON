"""Prepare a guarded operator and inert tests. Does not authorize or run EAS."""
from pathlib import Path
import hashlib,json,re,shutil
B=Path(__file__).resolve().parents[2];R=B/'releases/android-final-v16-20261211-r1';OLD=B/'releases/android-final-v15-20261211-r3'
read=lambda p:json.loads(p.read_bytes());sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert not(R/'start-build.cjs').exists(),'PRESERVE_OPERATOR'
for name in ['PREFLIGHT-R4-RESOURCE.json','TYPES-R2-RESOURCE.json','EXPORT-R2-RESOURCE.json','MOBILE-TESTS-TAIL-RESOURCE.json']:
    assert read(R/name)['status']=='PASS','AVAILABLE_CANDIDATE_CHECK_REQUIRED'
prefix=(R/'MOBILE-TESTS.log').read_text();tail=(R/'MOBILE-TESTS-TAIL.log').read_text()
prefix_cases=re.findall(r'^ok [0-9]+ - (.*)$',prefix,re.M)
assert len(prefix_cases)==465 and not re.search(r'^not ok ',prefix,re.M)
assert re.search(r'^# pass 88$',tail,re.M)and re.search(r'^# fail 0$',tail,re.M)
tail_cases=re.findall(r'^ok [0-9]+ - (.*)$',tail,re.M)
assert len(tail_cases)==88 and tail_cases[:3]==prefix_cases[-3:],'EXACT_ORDERED_PARTIAL_FILE_OVERLAP_REQUIRED'
# Separate cases in different files can share a title. Count ordered executions,
# deducting only the known3-case overlap from the resumed partial file.
assert len(prefix_cases)+len(tail_cases)-3==550
tail_plan=read(R/'MOBILE-TAIL-PLAN.json')
for name,pin in tail_plan['test_sha256'].items():assert sha(B/name)==pin,'TEST_SOURCE_CHANGED'
inventory=read(R/'SOURCE-INVENTORY.json')
for row in inventory['inventory']:assert sha(R/'source'/row['path'])==row['sha256'],'FROZEN_SOURCE_CHANGED'
accepted=read(OLD/'AVAILABLE-PREBUILD-ACCEPTANCE.json')
accepted.update(status='AVAILABLE_V16_PREBUILD_CHECKS_PASS_PHYSICAL_ACCEPTANCE_PENDING',
    tested_candidate_inventory_sha256=sha(R/'SOURCE-INVENTORY.json'),mobile_tests=550,
    mobile_original_cases=550,mobile_original_stale_receipt_test_failures=0,mobile_affected_followup_pass=0,
    hermes='PASS_BASIC_SCOPE_VERSION16',source_config_archive_checks=len(read(R/'PREBUILD-SOURCE-CHECKS.json')['checks']),
    restored_registration_http_checks=18,restored_registration_native_widgets_substituted=True,
    physical_restored_registration_tested=False,public_registration_activation_authorized=False,
    production_basic_runtime_accepted=False,production_deployment_authorized=False,
    evidence_limits='550 distinct passing mobile cases:465 completed before resource deadline plus88 tail passes minus3 repeated partial-file cases. The tail filter did not exclude those3 cases; overlap is explicitly deducted. Prior native/document/photo evidence reused only for exact unchanged affected sources. Restored registration18 real local form/PHP/Tesseract/MariaDB/admin checks use substituted native widgets/captured local OTP. Native restored registration and production activation remain pending.')
(R/'AVAILABLE-PREBUILD-ACCEPTANCE.json').write_text(json.dumps(accepted,indent=2)+'\n',encoding='utf-8')
shutil.copyfile(OLD/'remote-metadata.cjs',R/'remote-metadata.cjs')
s=(OLD/'start-build.cjs').read_text()
replacements=[
    ('inventory.files===240','inventory.files===244'),('scope.version_code===15','scope.version_code===16'),
    ('scope.paid_services_authorized===false','scope.paid_fallback===false'),
    ('scope.real_id_processing_authorized===false','scope.real_identity_processing_authorized===false'),
    ('scope.biometric_processing_authorized===false','scope.facial_processing_mandatory===false'),
    ('AVAILABLE_V15_PREBUILD_CHECKS_PASS_PHYSICAL_ACCEPTANCE_PENDING','AVAILABLE_V16_PREBUILD_CHECKS_PASS_PHYSICAL_ACCEPTANCE_PENDING'),
    ("acceptance.mobile_tests===532&&acceptance.mobile_affected_followup_pass===19","acceptance.mobile_tests===550&&acceptance.restored_registration_http_checks===18"),
    ('PASS_BASIC_SCOPE_VERSION15','PASS_BASIC_SCOPE_VERSION16'),('cfg.android.versionCode===15','cfg.android.versionCode===16'),
    ("context.flavor))==='15'","context.flavor))==='16'"),('buildVersion)<=14','buildVersion)<=15'),
    ('Number(x.appBuildVersion)>=15','Number(x.appBuildVersion)>=16'),('version_code:15','version_code:16'),
    ("appBuildVersion)==='15'","appBuildVersion)==='16'"),
    ('Owner authorization of ONE official signed release build after applicable prebuild checks;recorded2026-12-11;no new production authority',
     'Separate explicit owner authorization for this exact reviewed official code16 manifest;ONE Free build only;no production authority'),
]
for old,new in replacements:
    assert old in s,'KNOWN_OPERATOR_ANCHOR_REQUIRED:'+old;s=s.replace(old,new)
old="  check(read('OWNER-ONE-BUILD-AUTHORIZATION.json').one_build===true&&read('OWNER-ONE-BUILD-AUTHORIZATION.json').production_changes===false,'EXISTING_OWNER_ONE_BUILD_AUTHORIZATION_REQUIRED');"
assert s.count(old)==1
s=s.replace(old,"""  check(fs.existsSync(path.join(root,'OWNER-V16-ONE-BUILD-AUTHORIZATION.json')),'SEPARATE_OWNER_V16_ONE_BUILD_AUTHORIZATION_REQUIRED');
  check(!fs.lstatSync(path.join(root,'OWNER-V16-ONE-BUILD-AUTHORIZATION.json')).isSymbolicLink(),'OWNER_AUTHORIZATION_CUSTODY_REQUIRED');
  const owner=read('OWNER-V16-ONE-BUILD-AUTHORIZATION.json');
  check(owner.one_build===true&&owner.version_code===16&&owner.approved_review_sha256===approval[1]
    &&owner.free_only===true&&owner.automatic_retry===false&&owner.production_changes===false&&owner.publication===false,
    'SEPARATE_EXACT_OWNER_V16_AUTHORIZATION_REQUIRED');""")
(R/'start-build.cjs').write_text(s,encoding='utf-8')
# This authorization file is deliberately NOT created. Inert tests supply it in
# memory; real execution stops until the owner separately approves the manifest.
assert not(R/'OWNER-V16-ONE-BUILD-AUTHORIZATION.json').exists()
members=['source/'+v['path']for v in inventory['inventory']]+[
    'BUILD-SCOPE.json','SOURCE-INVENTORY.json','SOURCE-SHA256SUMS.txt','PUBLIC-SOURCE.tar',
    'PUBLIC-ARCHIVE-INTEGRITY.json','PREBUILD-SOURCE-CHECKS.json','ARCHIVE-INSPECTION.json',
    'AVAILABLE-PREBUILD-ACCEPTANCE.json','V15-TO-V16-DELTA.json','remote-metadata.cjs','start-build.cjs','REVIEW-NOTES.txt']
(R/'REVIEW-TEST-MEMBERS.json').write_text(json.dumps(members,indent=2)+'\n',encoding='utf-8')
t=(B/'tools/final-release-20261211/test-final-v15-operator-r3.cjs').read_text()
for old,new in [('android-final-v15-20261211-r3','android-final-v16-20261211-r1'),
                 (".length,240", ".length,244"),('versionCode:15','versionCode:16'),
                 ("appBuildVersion:'15'","appBuildVersion:'16'"),
                 ("appBuildVersion='15'","appBuildVersion='16'"),
                 ('v15-r3','v16-r1'),('complete_manifest_source_files:240','complete_manifest_source_files:244')]:
    assert old in t,'KNOWN_INERT_TEST_ANCHOR_REQUIRED:'+old;t=t.replace(old,new)
t=t.replace("const setManifest=(c,b)=>{c.virtual.set(path.join(R,'REVIEW-SHA256SUMS.txt'),b);c.approval[1]=hash(b);};",
"const setManifest=(c,b)=>{c.virtual.set(path.join(R,'REVIEW-SHA256SUMS.txt'),b);c.approval[1]=hash(b);const p=path.join(R,'OWNER-V16-ONE-BUILD-AUTHORIZATION.json');if(c.virtual.has(p)){const a=JSON.parse(c.virtual.get(p));a.approved_review_sha256=hash(b);c.virtual.set(p,Buffer.from(JSON.stringify(a)));}};")
anchor=" const context={virtual,metadata,approval:['--approved-review-sha256',hash(manifest)]};change(context);"
assert t.count(anchor)==1
t=t.replace(anchor,""" put('OWNER-V16-ONE-BUILD-AUTHORIZATION.json',{one_build:true,version_code:16,approved_review_sha256:hash(manifest),free_only:true,automatic_retry:false,production_changes:false,publication:false});
 const context={virtual,metadata,approval:['--approved-review-sha256',hash(manifest)]};change(context);""")
anchor=" await scenario('missing explicit authorization stops',c=>c.approval=[],0);"
assert t.count(anchor)==1
t=t.replace(anchor,anchor+"""
 await scenario('missing separate v16 authorization stops',c=>c.virtual.delete(path.join(R,'OWNER-V16-ONE-BUILD-AUTHORIZATION.json')),0,'SEPARATE_OWNER_V16_ONE_BUILD_AUTHORIZATION_REQUIRED');
 await scenario('consumed v15 approval cannot authorize v16',c=>{const p=path.join(R,'OWNER-V16-ONE-BUILD-AUTHORIZATION.json');const a=JSON.parse(c.virtual.get(p));a.version_code=15;c.virtual.set(p,Buffer.from(JSON.stringify(a)));},0,'SEPARATE_EXACT_OWNER_V16_AUTHORIZATION_REQUIRED');
 await scenario('approval for another manifest cannot authorize v16',c=>{const p=path.join(R,'OWNER-V16-ONE-BUILD-AUTHORIZATION.json');const a=JSON.parse(c.virtual.get(p));a.approved_review_sha256='0'.repeat(64);c.virtual.set(p,Buffer.from(JSON.stringify(a)));},0,'SEPARATE_EXACT_OWNER_V16_AUTHORIZATION_REQUIRED');
 await scenario('accepted installed v15 permits separately authorized v16',c=>{c.metadata.latest_official_version.buildVersion='15';c.metadata.recent_android_builds[0].appBuildVersion='15';},1);""")
test=B/'tools/final-release-20261211/test-final-v16-operator.cjs'
assert not test.exists();test.write_text(t,encoding='utf-8')
print(json.dumps({'status':'OFFICIAL_V16_OPERATOR_PREPARED_NO_AUTHORIZATION_FILE_NO_BUILD',
    'mobile_regressions_passed':550,'source_config_archive_checks':accepted['source_config_archive_checks'],
    'real_cloud_requests':0,'production_changed':False}))
