"""Verify new review material only; no completed app regression rerun."""
from pathlib import Path,PurePosixPath
import hashlib,json,os,re,subprocess
B=Path(__file__).resolve().parents[2];R=B/'releases/registration-activation-v16-20261211-r1'
O=B/'docs/verification/registration-activation-packet-check-20261211-r1.json'
assert not O.exists(),'PRESERVE_PREVIOUS_PACKET_CHECK'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
manifest=R/'REVIEW-SHA256SUMS.txt';assert sha(manifest)=='b468315409d556f0ca0e970716cd9a91d3b10247896aa3e3f4018582cc2e2880'
raw=manifest.read_bytes();assert b'\r'not in raw
seen=set()
for line in raw.decode().splitlines():
 digest,name=line.split('  ',1);rel=PurePosixPath(name);p=R/name
 assert re.fullmatch('[a-f0-9]{64}',digest)and not rel.is_absolute()and'..'not in rel.parts and name not in seen
 assert p.is_file()and not p.is_symlink()and p.resolve().is_relative_to(R)and sha(p)==digest
 seen.add(name)
assert seen=={p.relative_to(R).as_posix()for p in R.rglob('*')if p.is_file()and p!=manifest}
assert len(seen)==13
references=json.loads((R/'RELEASE-COMPONENTS.json').read_bytes())
for key in ['android','backend_admin']:
 ref=references[key];assert sha(B/ref['directory']/'REVIEW-SHA256SUMS.txt')==ref['manifest_sha256']
assert references['android']['version_code']==16 and references['android']['apk_sha256']=='11156537e50545bcdd9ad4cd2722bd9581fb854e09aa9394170c82c21825e4b1'
assert references['backend_admin']['payload_sha256']=='c3f8b06d2dd92f017eb06ca1f2b811f48069c973cd48619abea8e6a5e8c214ec'
env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','AWS_','EXPO_','EAS_','VITE_'))}
args=['C:/xampp/php/php.exe','-n','-d','memory_limit=64M','-d','zend.exception_ignore_args=1','-d','allow_url_fopen=0','-d','disable_functions=mail,curl_exec,curl_multi_exec,stream_socket_client,fsockopen,pfsockopen,exec,shell_exec,system,passthru,popen,proc_open',str(Path(__file__).with_name('verify-registration-activation-drafts.php'))]
run=subprocess.run(args,capture_output=True,text=True,env=env,timeout=20,creationflags=subprocess.CREATE_NO_WINDOW)
assert run.returncode==0,'DRAFT_VALIDATOR_CHECK_FAILED_NO_CONFIG_ACTIVATION'
receipt=json.loads(run.stdout);assert receipt['status']=='INACTIVE_REGISTRATION_DRAFTS_DENIED_AS_REQUIRED'
out={'status':'REGISTRATION_ACTIVATION_REVIEW_PACKET_CHECK_PASS','packet':R.relative_to(B).as_posix(),'manifest_sha256':sha(manifest),'members_verified':len(seen),
 'actual_php_draft_denial':receipt,'existing_sealed_android_and_backend_manifests_unchanged':True,'completed_app_checks_repeated':False,'production_changed':False,'new_builds':0,'real_policy_approval':False}
O.write_text(json.dumps(out,indent=2)+'\n',encoding='utf-8')
print(json.dumps({'status':out['status'],'members_verified':len(seen),'php_denial_checks':receipt['checks'],'production_changed':False,'new_builds':0}))
