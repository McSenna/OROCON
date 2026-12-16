"""Freeze a public source review, not a build submission or deployable release."""
from pathlib import Path,PurePosixPath
import hashlib,json,shutil,tarfile,sys
B=Path(__file__).resolve().parents[2];M=B/'mobile';R=B/'releases/android-final-v15-20261211-r3';D=B/'docs'
r2=sys.argv[1:]==['--complete-allowlist-r2'];assert sys.argv[1:]in([],['--complete-allowlist-r2']);revision='r2'if r2 else'r1'
O=B/('releases/registration-restoration-review-20261211-'+revision)
assert not O.exists(),'PRESERVE_REVIEW_PACKET'
receipt=D/'verification/original-registration-restoration-current-20261211.json';report=json.loads(receipt.read_bytes())
assert report['status']=='ORIGINAL_REGISTRATION_RESTORED_LOCAL_ACCEPTANCE_PASSED_NATIVE_ACCEPTANCE_PENDING'and report['cloud_builds_started']==0
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
for name,pin in report['source_sha256'].items():assert sha(M/name)==pin,'CHANGED_SOURCE_AFTER_ACCEPTANCE'
names=sorted({row['path']for row in json.loads((R/'SOURCE-INVENTORY.json').read_bytes())['inventory']}|set(report['recovered_source_files']))
assert len(names)==244
O.mkdir();source=O/'source';source.mkdir();inventory=[]
for name in names:
 rel=PurePosixPath(name);p=M/name
 assert not rel.is_absolute()and '..'not in rel.parts and p.is_file()and not p.is_symlink()and p.resolve().is_relative_to(M),'PUBLIC_MEMBER_CUSTODY'
 assert p.suffix not in {'.jks','.keystore','.apk'}and name not in ['credentials.json','.env'],'NO_PRIVATE_CREDENTIAL_MEMBER'
 target=source/name;target.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(p,target)
 inventory.append({'path':name,'bytes':p.stat().st_size,'sha256':sha(p)})
archive=O/'PUBLIC-SOURCE-REVIEW.tar'
with tarfile.open(archive,'w',format=tarfile.PAX_FORMAT)as tf:
 for row in inventory:
  p=source/row['path'];info=tf.gettarinfo(str(p),arcname=row['path']);info.uid=info.gid=0;info.uname=info.gname='';info.mtime=0;info.mode=0o755 if row['path']=='android/gradlew'else 0o644
  with p.open('rb')as stream:tf.addfile(info,stream)
with tarfile.open(archive,'r')as tf:
 members=tf.getmembers();assert len(members)==244 and sorted(m.name for m in members)==names
 for member in members:
  assert member.isfile()and not member.issym()and not member.islnk()
  content=tf.extractfile(member).read();assert hashlib.sha256(content).hexdigest()==sha(source/member.name),'ARCHIVE_EXACT_SOURCE_REQUIRED'
(O/'SOURCE-INVENTORY.json').write_text(json.dumps({'files':244,'inventory':inventory},indent=2)+'\n',encoding='utf-8')
evidence=O/'evidence';evidence.mkdir()
for p in [receipt,D/'verification/restored-registration-http-20261211-r1.json',D/'verification/restored-registration-http-resource-20261211-r1.json',D/'verification/production-native-schema-owner-read-20261211.json',D/'verification/v15-owner-physical-acceptance-20261211.json',D/('verification/restored-registration-source-allowlist-complete-20261211.json'if r2 else'verification/restored-registration-source-allowlist-final-20261211.json'),D/'verification/verified-v15-build-hook-retained-20261211.json',D/'verification/original-registration-preview-20261211-r2/RESULT.json']:
 label=p.name if p.name!='RESULT.json'else'PRESENTATION-RESULT.json';shutil.copyfile(p,evidence/label)
for width in [320,360,390,412]:shutil.copyfile(D/f'verification/original-registration-preview-20261211-r2/account-{width}.png',evidence/f'account-{width}.png')
shutil.copyfile(D/'ORIGINAL-REGISTRATION-RESTORATION-20261211.txt',O/'REVIEW-NOTES.txt')
scope={'status':'PUBLIC_SOURCE_REVIEW_ONLY_NOT_BUILD_OR_DEPLOYMENT_AUTHORIZATION','files':244,'source_archive_sha256':sha(archive),'installed_signed_v15_unchanged':True,'official_package':'com.oroconnect.mobile','official_api':'https://oroconnect.tech/api/index.php','original_signer_sha256':'f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b','new_cloud_build_authorized':False,'new_cloud_build_submitted':False,'version_code_not_finalized':True,'working_eas_approval_gate':'UNAPPROVED_REQUIRED_BEFORE_BUILD','future_candidate_requirements':['Separate explicit authorization for a code above installed 15 after reviewed candidate/prebuild gates','Freeze the original official package/version/basic scope and newly reviewed public source pin','Reuse successful v15 native SDK hook and original signing identity','Physical acceptance of restored native capture/Review','Institutional/runtime activation approval before real production identity processing'],'existing_backend_website_review':'releases/final-runtime-integration-20261211-r3','backend_website_manifest_sha256':'3c74c5dc220df88f62cf814a25a5918578019e58a3ac31ed326c61e98c6a4a5b','production_changed':False,'new_sms':0,'private_configuration_included':False}
(O/'REVIEW-SCOPE.json').write_text(json.dumps(scope,indent=2)+'\n',encoding='utf-8')
files=sorted(p for p in O.rglob('*')if p.is_file());manifest=O/'REVIEW-SHA256SUMS.txt';manifest.write_text(''.join(sha(p)+'  '+p.relative_to(O).as_posix()+'\n'for p in files),encoding='utf-8',newline='\n')
result={'status':scope['status'],'path':O.relative_to(B).as_posix(),'source_files':244,'review_members':len(files),'manifest_sha256':sha(manifest),'source_archive_sha256':sha(archive),'new_builds':0,'new_sms':0,'production_changed':False}
out=D/('verification/REGISTRATION-RESTORATION-REVIEW-20261211-'+revision+'.json');assert not out.exists();out.write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8');print(json.dumps(result))
