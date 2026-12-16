"""Freeze public v15 registration source for offline preflight. No upload/build."""
from pathlib import Path,PurePosixPath
import hashlib,io,json,subprocess,tarfile
B=Path(__file__).resolve().parents[1];M=B/'mobile';OLD=B/'releases/android-v14-20261210-r1';R=B/'releases/android-v15-20261210-r1';V=B/'docs/verification/v15-integration-20261210-r1';D=B/'docs/verification/local-baseline-20261209'
read=lambda p:json.loads(p.read_bytes());sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest();encode=lambda v:(json.dumps(v,indent=2)+'\n').encode()
assert not R.exists(),'PRESERVE_V15_CANDIDATE'
base=read(D/'v15-mobile-integration-r1/RESULT.json');assert base['tests']==533 and base['pass']==532 and base['fail']==1 and base['failing_test_names']==['KYC handoff appears only after a complete pending submission receipt and carries no credentials']
follow=read(D/'v15-mobile-followup-r2/RESULT.json');assert follow['status']=='PASS'and follow['pass']==19
assert read(D/'v15-frontend-integration-r1/RESULT.json')['status']=='PASS'and read(D/'v15-frontend-integration-r1/RESULT.json')['passed']==319
assert read(D/'v15-mobile-types-integration-r1/RESULT.json')['status']=='PASS'
assert read(V/'GMAIL-REGISTRATION-RESULT.json')['status']=='GMAIL_REGISTRATION_END_TO_END_PASS'
assert read(V/'HERMES-EXPORT.json')['status']=='V15_OFFLINE_HERMES_EXPORT_PASS'
for n,pin in follow['source_pins'].items():assert sha(B/n)==pin,'TESTED_MOBILE_SOURCE_CHANGED'
for line in(OLD/'SOURCE-SHA256SUMS.txt').read_text().splitlines():
 pin,n=line.split('  ',1);assert sha(OLD/'source'/n)==pin,'ACCEPTED_V14_CHANGED'
assert sha(OLD/'REVIEW-SHA256SUMS.txt')=='36cc8ea7961b74e335ebafbaa3039e9f6331e6964966ebff633d2ee8b6affa97'
old=read(OLD/'SOURCE-INVENTORY.json');oldpins={v['path']:v['sha256']for v in old['inventory']};leaves=set(oldpins)
leaves.update(p.relative_to(M).as_posix()for p in(M/'src').rglob('*')if p.is_file()and p.suffix in ['.ts','.tsx'])
inputs={}
for n in sorted(leaves):
 p=OLD/'source'/n if n in ['.easignore','eas-ensure-android-sdk.cjs']else M/n
 assert p.is_file()and not p.is_symlink()and p.resolve().is_relative_to(B)and p.suffix not in ['.env','.jks','.keystore','.apk','.key']
 inputs[n]=p.read_bytes()
for n in leaves:
 if n.startswith(('android/','modules/'))and n!='android/app/build.gradle':assert hashlib.sha256(inputs[n]).hexdigest()==oldpins[n],'NATIVE_BASELINE_CHANGED'
gradle=inputs['android/app/build.gradle'].decode()
for a,z in {"applicationId oroOfficialRelease ? 'com.oroconnect.mobile' : 'com.oroconnect.mobile.kycdev'":"applicationId 'com.oroconnect.mobile'","versionCode oroOfficialRelease ? Integer.parseInt(System.getenv('OROCONNECT_RELEASE_VERSION_CODE') ?: '0') : 1":"versionCode 14"}.items():assert gradle.count(a)==1;gradle=gradle.replace(a,z)
assert gradle==(OLD/'source/android/app/build.gradle').read_text(),'PHYSICALLY_ACCEPTED_NATIVE_GRAPH_CHANGED'
for n in ['package.json','package-lock.json']:
 a=json.loads(inputs[n]);z=read(OLD/'source'/n)
 for field in(['dependencies','devDependencies','overrides']if n=='package.json'else['packages']):assert a[field]==z[field],'DEPENDENCY_GRAPH_CHANGED'
proofs=['docs/verification/v15-integration-20261210-r1/GMAIL-REGISTRATION-RESULT.json','docs/verification/v15-integration-20261210-r1/HERMES-EXPORT.json','docs/verification/local-baseline-20261209/v15-mobile-integration-r1/RESULT.json','docs/verification/local-baseline-20261209/v15-mobile-followup-r2/RESULT.json','docs/verification/local-baseline-20261209/v15-frontend-integration-r1/RESULT.json','docs/verification/local-baseline-20261209/v15-mobile-types-integration-r1/RESULT.json']
scope=read(OLD/'BUILD-SCOPE.json');scope.update(status='V15_PUBLIC_SOURCE_FROZEN_PREFLIGHT_PENDING_NOT_AUTHORIZED',version_code=15,release_scope='basic-ocr-manual-review',new_eas_build_authorized=False,publication_authorized=False,production_r11_changed=False,automatic_retry=False,subscription='Free_REQUIRED_FRESH_CHECK_BEFORE_AUTHORIZED_SUBMISSION',v15_physical_tested=False,prior_physically_accepted_build='bc20f6dc-4b9e-4ed9-b971-a19b4e1fd512',prior_accepted_apk_sha256='35d5d4841ee65192fcf94f302b0fdda664c539faaba1ebcc6fef93b13f600c67')
scope['consolidated_changes']=['Server-capability-controlled basic OCR/manual registration entry','Separate manual status handoff with no mandatory facial comparison','Strict complete submission receipt and no second submit after commit','Existing v14 physically accepted native,networking,camera,navigation and appointment UI preserved']
scope['local_evidence']={n:{'sha256':sha(B/n)}for n in proofs};scope['current_source_inputs']=[{'path':n,'sha256':hashlib.sha256(raw).hexdigest()}for n,raw in inputs.items()]
scope['test_boundaries']='Genuine Gmail OTP/OCR/manual activation/fresh login passed using fictional local identity. Native registration is untested. New official basic server admission/configuration and institutional authority are not yet available;current production stays restricted. This candidate is not a build approval or production activation.'
scope['build_hold_reasons']=['Reviewed production basic adapter and matching server capabilities','Final source/config/native/archive preflight','Fresh Free allowance/signer/active-build checks','Separate one-build owner authorization','Resulting signed APK and physical v15 acceptance']
R.mkdir();(R/'BUILD-SCOPE.json').write_bytes(encode(scope));binding=sha(R/'BUILD-SCOPE.json');S=R/'source'
for n,raw in inputs.items():p=S/n;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(raw)
(S/'android/app/build.gradle').write_text(gradle.replace('versionCode 14','versionCode 15'),encoding='utf-8',newline='\n')
eas=read(S/'eas.json');eas['build']['consolidated-release']['env'].update(OROCONNECT_RELEASE_VERSION_CODE='15',EXPO_PUBLIC_RELEASE_APPROVAL_SHA256=binding,EXPO_PUBLIC_RELEASE_SCOPE='basic-ocr-manual-review');(S/'eas.json').write_bytes(encode(eas))
package=read(S/'package.json');package['scripts']['eas-build-post-install']='node eas-ensure-android-sdk.cjs';(S/'package.json').write_bytes(encode(package))
parents=sorted({str(p)for n in leaves for p in PurePosixPath(n).parents if str(p)!='.'},key=lambda n:(n.count('/'),n))
(S/'.easignore').write_text('# Exact public v15 source. No private account,policy,email,code or database.\n*\n'+''.join('!'+n+'\n!'+n+'/\n'for n in parents)+''.join('!'+n+'\n'for n in sorted(leaves)),encoding='ascii')
rows=[{'path':n,'bytes':(S/n).stat().st_size,'sha256':sha(S/n)}for n in sorted(leaves)]
(R/'SOURCE-INVENTORY.json').write_bytes(encode({'files':len(rows),'inventory':rows,'public_build_binding_sha256':binding,'source_uploaded':False,'build_started':False}))
(R/'SOURCE-SHA256SUMS.txt').write_text(''.join(v['sha256']+'  '+v['path']+'\n'for v in rows),encoding='ascii')
delta={'changed':[v['path']for v in rows if v['path']in oldpins and v['sha256']!=oldpins[v['path']]],'added':[v['path']for v in rows if v['path']not in oldpins],'removed':[],'native_dependencies_unchanged':True,'accepted_v14_preserved':True,'production_changed':False}
(R/'V14-TO-V15-DELTA.json').write_bytes(encode(delta))
with tarfile.open(R/'PUBLIC-SOURCE.tar','x',format=tarfile.USTAR_FORMAT)as t:
 for row in rows:
  info=tarfile.TarInfo(row['path']);info.size=row['bytes'];info.mode=0o755 if row['path']=='android/gradlew'else 0o644;info.uid=info.gid=info.mtime=0;t.addfile(info,io.BytesIO((S/row['path']).read_bytes()))
with tarfile.open(R/'PUBLIC-SOURCE.tar')as t:
 assert len(t.getmembers())==len(rows)
 for m,row in zip(t.getmembers(),rows):assert m.isfile()and m.name==row['path']and hashlib.sha256(t.extractfile(m).read()).hexdigest()==row['sha256']
(R/'PUBLIC-ARCHIVE-INTEGRITY.json').write_bytes(encode({'status':'PASS','files':len(rows),'sha256':sha(R/'PUBLIC-SOURCE.tar'),'credentials_included':False,'source_uploaded':False,'build_started':False}))
r=subprocess.run(['cmd.exe','/d','/c','mklink','/J',str(S/'node_modules'),str(M/'node_modules')],capture_output=True);assert r.returncode==0
check=(B/'tools/check-android-v14-candidate.cjs').read_text().replace('android-v14-20261210-r1','android-v15-20261210-r1').replace('versionCode===14','versionCode===15').replace("context.flavor))==='14'","context.flavor))==='15'").replace("resolved.extra.releaseScope==='core-services-kyc-disabled'","resolved.extra.releaseScope==='basic-ocr-manual-review'").replace('V14','V15')
(B/'tools/check-android-v15-candidate.cjs').write_text(check,encoding='utf-8')
runner=(B/'tools/run-android-v14-check.py').read_text().replace('android-v14-20261210-r1','android-v15-20261210-r1').replace('check-android-v14-candidate.cjs','check-android-v15-candidate.cjs').replace('v14-release-export','v15-release-export').replace('VERSION14','VERSION15').replace('ORO_V14_CHECK_LABEL','ORO_V15_CHECK_LABEL')
(B/'tools/run-android-v15-check.py').write_text(runner,encoding='utf-8')
print(json.dumps({'status':'V15_PUBLIC_SOURCE_FROZEN_HELD_NOT_AUTHORIZED','files':len(rows),'changed_files':len(delta['changed']),'new_files':len(delta['added']),'cloud_builds':0,'production_changed':False}))
