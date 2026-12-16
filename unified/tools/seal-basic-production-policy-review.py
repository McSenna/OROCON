"""Review the independent policy contract only; no runtime or release activation."""
from pathlib import Path
import hashlib,json,shutil
B=Path(__file__).resolve().parents[1];D=B/'docs';V=D/'verification/basic-production-adapter-20261210-r1';P=B/'releases/basic-production-policy-review-20261210-r1';sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert not P.exists();r=json.loads((V/'POLICY-RESULT.json').read_bytes());assert r['checks']==69 and r['runtime_adapter_wired']is False and r['smtp_calls']==0
for name,pin in r['source_sha256'].items():assert sha(B/name)==pin
P.mkdir()
for name in r['source_sha256']:
 out=P/'review-source'/name;out.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(B/name,out)
shutil.copyfile(V/'POLICY-RESULT.json',P/'INERT-POLICY-RESULT.json')
notes='''INDEPENDENT BASIC REGISTRATION POLICY CONTRACT - NOT A RUNTIME ACTIVATION

Root cause of the current technical hold: CoreReleasePolicy disables identity
routes as a group; RegistrationRuntimeConfiguration/RegistrationReleaseAdmission
genuine admission still require enhanced facial/provider/calibration artifacts.
BasicRegistrationLocalRuntime explicitly refuses genuine/production records.
No fictional adapter may be reused as production authorization.

Added: BasicRegistrationProductionPolicy, an independent pure contract for the
chosen OCR-assisted/manual design. It binds existing application/signer/API/DB,
explicit institutional decisions,versioned notices,approved document label/side
maps,retention/key-custody references,Masterlist authority and assigned reviewers.
It refuses biometric/automatic activation and defines a closed basic identity
route set matching the existing intake/OCR/email-OTP/manual-review endpoints.
It has no AWS/facial/provider-calibration prerequisite. Existing enhanced code is
retained.69 inert metadata/negative/route checks pass without network,DB,images,
SMTP or institutional approval. Unit metadata is explicitly fictional.

NOT COMPLETED BY THIS PACKET: trusted private-file/configuration/vhost/DB custody
loader;independent genuine intake/evidence/SMTP/manual-review runtime composition;
capability/route wiring;actual isolated HTTP/database acceptance of that adapter;
physical v15 basic registration and approved real institutional configuration.
The new policy class is deliberately not referenced by any runtime dispatcher.
Its schema pass is not proof of legal approval or production readiness.

Preserved: production R11,original signing identity,accepted v14,frozen240-file
v15 candidate and653 checks,genuine one-email Gmail/OCR/manual activation
acceptance,working appointments and sealed document-PDF delta. No public
registration,APK build,website deployment,TextBee activation or email send.
'''
(P/'DO-NOT-DEPLOY.txt').write_text(notes,encoding='utf-8')
(V/'IMPLEMENTATION-STATUS.txt').write_text(notes,encoding='utf-8')
files=sorted(p for p in P.rglob('*')if p.is_file());(P/'REVIEW-SHA256SUMS.txt').write_text(''.join(sha(p)+'  '+p.relative_to(P).as_posix()+'\n'for p in files),encoding='ascii')
path=D/'FINAL-RELEASE-COMPOSITION.json';v=json.loads(path.read_bytes());v.update(basic_production_policy_review=P.relative_to(B).as_posix(),basic_production_policy_manifest_sha256=sha(P/'REVIEW-SHA256SUMS.txt'),basic_production_policy_contract_checks=69,basic_production_runtime_adapter_wired=False);path.write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8')
path=D/'PRODUCTION-ISSUE-TRACKER.json';v=json.loads(path.read_bytes())
for issue in v['issues']:
 if issue['id']=='BASIC-MANUAL-REGISTRATION':issue.update(independent_production_policy='69_INERT_CONTRACT_CHECKS_PASS_NOT_RUNTIME_ADMISSION',policy_review=P.relative_to(B).as_posix(),production_adapter_remaining='Trusted private policy/HTTP/evidence/mail/reviewer composition and actual isolated adapter acceptance;real institutional decisions and physical v15 registration remain required.')
path.write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8')
path=D/'V15-INTEGRATION-ACCEPTANCE-REPORT.txt';s=path.read_text(encoding='utf-8');s+='\nBASIC PRODUCTION ADMISSION FOLLOW-UP\nIndependent basic policy contract:69 inert checks PASS without facial/AWS\nprerequisites. It is not yet a wired runtime adapter;no public registration was\nenabled. See releases/basic-production-policy-review-20261210-r1/DO-NOT-DEPLOY.txt\nfor the exact remaining loader/composition/HTTP/device and institutional holds.\n';path.write_text(s,encoding='utf-8')
manifest=D/'PRODUCTION-DEPLOYMENT-REVIEW-SHA256SUMS.txt';names={line.split('  ',1)[1]for line in manifest.read_text().splitlines()};names.update(r['source_sha256']);names.add('tools/seal-basic-production-policy-review.py');names.update(p.relative_to(B).as_posix()for p in V.rglob('*')if p.is_file());names.update(p.relative_to(B).as_posix()for p in P.rglob('*')if p.is_file());manifest.write_text(''.join(sha(B/name)+'  '+name+'\n'for name in sorted(names)),encoding='utf-8')
print(json.dumps({'status':'BASIC_POLICY_CONTRACT_REVIEW_SEALED_RUNTIME_NOT_WIRED','checks':69,'manifest_sha256':sha(P/'REVIEW-SHA256SUMS.txt'),'consolidated_manifest_entries':len(names),'new_eas_builds':0,'production_changed':False}))
