"""Seal private-policy loader evidence separately; dispatcher remains unchanged."""
from pathlib import Path
import hashlib,json,shutil
B=Path(__file__).resolve().parents[1];D=B/'docs';V=D/'verification/basic-production-adapter-20261210-r1';P=B/'releases/basic-production-policy-review-20261210-r2';sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert not P.exists();r=json.loads((V/'PRIVATE-POLICY-RESULT.json').read_bytes());assert r['additional_private_checks']==14 and r['runtime_dispatcher_wired']is False
for name,pin in r['source_sha256'].items():assert sha(B/name)==pin
P.mkdir()
for name in r['source_sha256']:
 out=P/'review-source'/name;out.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(B/name,out)
for name in ['POLICY-RESULT.json','PRIVATE-POLICY-RESULT.json']:
 shutil.copyfile(V/name,P/name)
notes='''BASIC REGISTRATION PRIVATE POLICY FOLLOW-UP - HELD, NO DISPATCHER WIRING

Implemented and tested: separate69-check OCR/email/manual policy contract plus
14 private-file custody cases. BasicRegistrationPrivatePolicy reads pinned private
configuration,approval and five independent policy artifacts. It validates source
manifest paths and actual source hashes;rejects tampering,hardlinks,expired grants
and traversal;does not expose private fields through implicit JSON serialization.
Its server factory requires explicit trusted process/configuration/approval pins;
request headers and session values cannot enable it. Tests use temporary inert
metadata only with no MySQL driver,mail/network transport or image processing.
There is no change to production flags,CoreReleasePolicy,UnifiedDevelopment,
the HTTP dispatcher or existing local registration behavior.

Still unfinished: approved production vhost/HTTP/database admission;actual intake,
protected evidence,OCR,mail quota and manual-review runtime composition;capability
and route wiring;isolated end-to-end acceptance of that composition;physical v15
registration and institutional decisions1-9. The old genuine admission combines
advanced provider/facial requirements;this new basic contract is independent.
Do not deploy an unwired inspector as if it were the complete runtime adapter.

No real email,DB connection,biometric processing,public registration,EAS build,
production deployment,APK publication or TextBee activation was performed.
ProductionR11,acceptedv14 and the frozenv15 source/preflight remain preserved.
'''
(P/'DO-NOT-DEPLOY.txt').write_text(notes,encoding='utf-8');(V/'PRIVATE-LOADER-STATUS.txt').write_text(notes,encoding='utf-8')
files=sorted(p for p in P.rglob('*')if p.is_file());(P/'REVIEW-SHA256SUMS.txt').write_text(''.join(sha(p)+'  '+p.relative_to(P).as_posix()+'\n'for p in files),encoding='ascii')
path=D/'FINAL-RELEASE-COMPOSITION.json';v=json.loads(path.read_bytes());v.update(basic_private_policy_followup_review=P.relative_to(B).as_posix(),basic_private_policy_followup_manifest_sha256=sha(P/'REVIEW-SHA256SUMS.txt'),basic_private_policy_custody_checks=14,basic_production_runtime_adapter_wired=False);path.write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8')
path=D/'PRODUCTION-ISSUE-TRACKER.json';v=json.loads(path.read_bytes())
for issue in v['issues']:
 if issue['id']=='BASIC-MANUAL-REGISTRATION':issue.update(private_policy_custody='14_INERT_NATIVE_FILESYSTEM_CHECKS_PASS_NO_HTTP_WIRING',private_policy_review=P.relative_to(B).as_posix())
path.write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8')
path=D/'V15-INTEGRATION-ACCEPTANCE-REPORT.txt';s=path.read_text(encoding='utf-8');s+='\nPRIVATE BASIC POLICY LOADER FOLLOW-UP\nFourteen additional private-file/source-custody checks PASS. No HTTP dispatcher\nor public processing was enabled. The trusted policy inspector is implemented;\nproduction vhost/database/evidence/mail/manual-review composition and wiring\nremain unfinished. See basic-production-policy-review-20261210-r2.\n';path.write_text(s,encoding='utf-8')
manifest=D/'PRODUCTION-DEPLOYMENT-REVIEW-SHA256SUMS.txt';names={line.split('  ',1)[1]for line in manifest.read_text().splitlines()};names.update(r['source_sha256']);names.add('tools/seal-basic-private-policy-review.py');names.update(p.relative_to(B).as_posix()for p in V.rglob('*')if p.is_file());names.update(p.relative_to(B).as_posix()for p in P.rglob('*')if p.is_file());manifest.write_text(''.join(sha(B/name)+'  '+name+'\n'for name in sorted(names)),encoding='utf-8')
for line in manifest.read_text().splitlines():pin,name=line.split('  ',1);assert sha(B/name)==pin
assert sha(B/'releases/android-v15-20261210-r1/REVIEW-SHA256SUMS.txt')=='336c0f326fcf35547ebd8f6d769e3e38d6f84e62f3d9b7efa7a9aa7d55e2c13c'
assert sha(B/'releases/document-pdf-review-20261210-r1/REVIEW-SHA256SUMS.txt')=='90255aab08c2c706c24eeb57bd0c6c7cd054471a0d3b95c479c1dbdd1d8834da'
print(json.dumps({'status':'PRIVATE_BASIC_POLICY_REVIEW_SEALED_PRODUCTION_AND_DISPATCHER_UNCHANGED','contract_checks':69,'private_checks':14,'manifest_sha256':sha(P/'REVIEW-SHA256SUMS.txt'),'consolidated_manifest_entries':len(names),'production_changed':False,'new_eas_builds':0}))
