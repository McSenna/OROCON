"""Freeze the consolidated v14 public candidate. No upload, build or deployment."""
from pathlib import Path,PurePosixPath
import hashlib,io,json,subprocess,tarfile
B=Path(__file__).resolve().parents[1];M=B/'mobile';OLD=B/'releases/android-v13-20261210-r2';R=B/'releases/android-v14-20261210-r1';E=B/'docs/verification/mobile-v14-20261210'
read=lambda p:json.loads(p.read_bytes());sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest();encode=lambda v:(json.dumps(v,indent=2)+'\n').encode()
assert not R.exists(),'PRESERVE_V14_CANDIDATE'
proof_names=['docs/verification/local-baseline-20261209/mobile-v14-final-local-r6/RESULT.json','docs/verification/local-baseline-20261209/mobile-types-v14-final-local-r6/RESULT.json','docs/verification/local-development-20261210/MOBILE-DOCUMENT-SCREEN-HTTP-r6.json','docs/verification/local-development-20261210/registration-otp-real-browser-r7/RESULT.json','docs/verification/mobile-v14-20261210/COMPLAINT-PHOTO-ACTUAL-LOCAL-HTTP.json','docs/verification/mobile-v14-20261210/CALENDAR-STATUS-ACTUAL-LOCAL-HTTP.json','docs/verification/mobile-v14-20261210/PRODUCTION-APT11-ADMIN-OWNER-ACCEPTANCE.json']
for name in proof_names:
 p=read(B/name);assert p['status']in ['PASS','ACTUAL_MOBILE_SCREENS_AXIOS_PHP_DATABASE_ACCEPTANCE_PASS','ACTUAL_LOCAL_REGISTRATION_ADMIN_OTP_BROWSER_PASS','ACTUAL_FICTIONAL_COMPLAINT_PHOTO_HTTP_PASS','ACTUAL_LOCAL_CALENDAR_STATUS_PASS','OWNER_CONFIRMED_APT11_MOBILE_DATABASE_ADMIN_INTEGRATION_PASS'],(name,p['status'])
regression=read(B/proof_names[0]);assert regression['pass']==525 and regression['fail']==0
for n,pin in regression['source_pins'].items():assert sha(B/n)==pin,'FINAL_TESTED_MOBILE_SOURCE_REQUIRED'
old=read(OLD/'SOURCE-INVENTORY.json');leaves={v['path']for v in old['inventory']}
leaves.update(p.relative_to(M).as_posix()for p in (M/'src').rglob('*')if p.is_file()and p.suffix in ['.ts','.tsx'])
inputs={}
for name in sorted(leaves):
 p=(OLD/'source'/name)if name in ['.easignore','eas-ensure-android-sdk.cjs']else M/name
 assert p.is_file()and not p.is_symlink()and p.resolve().is_relative_to(B)
 assert p.suffix not in ['.env','.jks','.keystore','.apk','.key']
 inputs[name]=p.read_bytes()
oldpins={v['path']:v['sha256']for v in old['inventory']}
for name in leaves:
 if name.startswith(('android/','modules/'))and name!='android/app/build.gradle':assert hashlib.sha256(inputs[name]).hexdigest()==oldpins[name],'NATIVE_BASELINE_CHANGED'
gradle=inputs['android/app/build.gradle'].decode()
for a,z in {"applicationId oroOfficialRelease ? 'com.oroconnect.mobile' : 'com.oroconnect.mobile.kycdev'":"applicationId 'com.oroconnect.mobile'","versionCode oroOfficialRelease ? Integer.parseInt(System.getenv('OROCONNECT_RELEASE_VERSION_CODE') ?: '0') : 1":"versionCode 13"}.items():assert gradle.count(a)==1;gradle=gradle.replace(a,z)
assert gradle==(OLD/'source/android/app/build.gradle').read_text(encoding='utf-8'),'PRESERVE_PHYSICALLY_ACCEPTED_NATIVE_GRAPH'
for name in ['package.json','package-lock.json']:
 a=json.loads(inputs[name]);z=read(OLD/'source'/name)
 for field in (['dependencies','devDependencies','overrides']if name=='package.json'else['packages']):assert a[field]==z[field]
R.mkdir();scope=read(OLD/'BUILD-SCOPE.json')
scope.update(status='V14_CONSOLIDATED_CANDIDATE_NOT_AUTHORIZED',version_code=14,prior_physically_accepted_build='bc1ff2ce-1aff-4194-9fe3-70449a6fc263',prior_accepted_apk_sha256='c57bd870453bc4a05cf5a857c64e05b03c6b7dc90bf39f0a4832ddf97846b07a',owner_physical_corrected_login_tested=True,cold_process_cookie_persistence_tested=True,v14_physical_tested=False,new_eas_build_authorized=False,publication_authorized=False,production_r11_changed=False,automatic_retry=False)
scope['consolidated_changes']=['Current-owner ordinary complaint camera admission and existing-draft camera return','System gallery picker,preview/removal and existing JPEG upload policy','Four operational tabs retaining service stacks;in-flow Home OroBot entry','Compact server-driven calendar with truthful status metadata and formatted approval confirmation','Early document policy/fee availability and refresh','Branded restricted registration with guest/authenticated return actions']
scope['local_evidence']={name:{'sha256':sha(B/name)}for name in proof_names}
scope['current_source_inputs']=[{'path':n,'sha256':hashlib.sha256(raw).hexdigest()}for n,raw in inputs.items()]
scope['test_boundaries']='525 source/component cases and actual isolated HTTP/database workflows pass. Native widgets were substituted. V14 camera/gallery/file-URI upload,Android layout and physical acceptance remain pending;v13 physical login/session/APT11 evidence is preserved.'
(R/'BUILD-SCOPE.json').write_bytes(encode(scope));binding=sha(R/'BUILD-SCOPE.json')
S=R/'source'
for name,raw in inputs.items():p=S/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(raw)
(S/'android/app/build.gradle').write_text(gradle.replace('versionCode 13','versionCode 14'),encoding='utf-8',newline='\n')
eas=read(S/'eas.json');eas['build']['consolidated-release']['env'].update(OROCONNECT_RELEASE_VERSION_CODE='14',EXPO_PUBLIC_RELEASE_APPROVAL_SHA256=binding);(S/'eas.json').write_bytes(encode(eas))
package=read(S/'package.json');package['scripts']['eas-build-post-install']='node eas-ensure-android-sdk.cjs';(S/'package.json').write_bytes(encode(package))
parents=sorted({str(parent)for n in leaves for parent in PurePosixPath(n).parents if str(parent)!='.'},key=lambda n:(n.count('/'),n))
(S/'.easignore').write_text('# Exact public v14 source allowlist. No dependencies,private data or build outputs.\n*\n'+''.join('!'+n+'\n!'+n+'/\n'for n in parents)+''.join('!'+n+'\n'for n in sorted(leaves)),encoding='ascii')
rows=[{'path':n,'bytes':(S/n).stat().st_size,'sha256':sha(S/n)}for n in sorted(leaves)]
(R/'SOURCE-INVENTORY.json').write_bytes(encode({'files':len(rows),'inventory':rows,'public_build_binding_sha256':binding,'source_uploaded':False,'build_started':False}))
(R/'SOURCE-SHA256SUMS.txt').write_text(''.join(v['sha256']+'  '+v['path']+'\n'for v in rows),encoding='ascii')
delta={'changed':[v['path']for v in rows if v['path']in oldpins and v['sha256']!=oldpins[v['path']]],'added':[v['path']for v in rows if v['path']not in oldpins],'removed':[],'native_dependencies_unchanged':True,'original_v13_preserved':True,'production_changed':False}
(R/'V13-TO-V14-DELTA.json').write_bytes(encode(delta))
with tarfile.open(R/'PUBLIC-SOURCE.tar','x',format=tarfile.USTAR_FORMAT)as t:
 for row in rows:
  i=tarfile.TarInfo(row['path']);i.size=row['bytes'];i.mode=0o755 if row['path']=='android/gradlew'else 0o644;i.uid=i.gid=i.mtime=0;t.addfile(i,io.BytesIO((S/row['path']).read_bytes()))
with tarfile.open(R/'PUBLIC-SOURCE.tar')as t:
 assert len(t.getmembers())==len(rows)
 for m,row in zip(t.getmembers(),rows):assert m.isfile()and m.name==row['path']and hashlib.sha256(t.extractfile(m).read()).hexdigest()==row['sha256']
(R/'PUBLIC-ARCHIVE-INTEGRITY.json').write_bytes(encode({'status':'PASS','files':len(rows),'sha256':sha(R/'PUBLIC-SOURCE.tar'),'credentials_included':False,'source_uploaded':False,'build_started':False}))
p=subprocess.run(['cmd.exe','/d','/c','mklink','/J',str(S/'node_modules'),str(M/'node_modules')],capture_output=True);assert p.returncode==0
check=(B/'tools/check-android-v13-r2-candidate.cjs').read_text(encoding='utf-8').replace('android-v13-20261210-r2','android-v14-20261210-r1').replace('versionCode===13','versionCode===14').replace("context.flavor))==='13'","context.flavor))==='14'").replace('V13','V14')
(B/'tools/check-android-v14-candidate.cjs').write_text(check,encoding='utf-8')
runner=(B/'tools/run-android-v13-r2-check.py').read_text(encoding='utf-8').replace('android-v13-20261210-r2','android-v14-20261210-r1').replace('check-android-v13-r2-candidate.cjs','check-android-v14-candidate.cjs').replace('v13-release-export','v14-release-export').replace('VERSION13','VERSION14')
(B/'tools/run-android-v14-check.py').write_text(runner,encoding='utf-8')
print(json.dumps({'status':'CONSOLIDATED_V14_SOURCE_FROZEN_PREFLIGHT_PENDING_NOT_AUTHORIZED','files':len(rows),'added':delta['added'],'changed_files':len(delta['changed']),'cloud_builds':0,'production_changed':False}))
