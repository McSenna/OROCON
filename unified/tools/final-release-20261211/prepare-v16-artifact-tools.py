"""Bind existing proven inspection tools to the sole submitted official v16."""
from pathlib import Path
import ast,hashlib,json,re
B=Path(__file__).resolve().parents[2];T=B/'tools/final-release-20261211';R=B/'releases/android-final-v16-20261211-r2'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
submission=json.loads((R/'BUILD-SUBMISSION.json').read_bytes())
assert submission['status']=='BUILD_SUBMITTED_NOT_YET_COMPLETED'and submission['exit_code']==0
assert len(submission['builds'])==1 and submission['builds'][0]['version']=='16'
build=submission['builds'][0]['id'];assert re.fullmatch('[a-f0-9-]{36}',build)
assert build=='49fb0b64-597b-469f-b6ca-e5d67d39f6c2'
authorization=json.loads((R/'OWNER-V16-ONE-BUILD-AUTHORIZATION.json').read_bytes())
assert authorization['approved_review_sha256']=='93a15842ea6bbf247e330f2a42008546aab48d520ae50c5c31e61a306c708b6a'
pin=sha(R/'BUILD-SCOPE.json')
def adapt(raw):
    for old,new in [('android-final-v15-20261211-r3','android-final-v16-20261211-r2'),
       ('48612f9a-a0ac-4754-ac38-d1a9b3ac401f',build),
       ('8b168e7a5b39dc76d3ba3513d571f30b206257dd5540ec0e6bf58ddee94973ad',pin),
       ('v15-arm64.apk','v16-arm64.apk'),('V15_','V16_'),('V15LightStatus','V16LightStatus'),
       ("'version_code']=='15'","'version_code']=='16'"),("'version_code']==15","'version_code']==16"),
       ("'version_code':15","'version_code':16"),("'version_code':'15'","'version_code':'16'"),
       ("'appBuildVersion']=='15'","'appBuildVersion']=='16'"),("package[2]=='15'","package[2]=='16'"),
       ('upgrade_from_accepted_v14_static_compatible','upgrade_from_accepted_v15_static_compatible'),
       ('upgrade_from_v14_static_compatible','upgrade_from_v15_static_compatible'),
       ('FINISHED_VERSION14_BUILD_REQUIRED','FINISHED_AUTHORIZED_VERSION16_BUILD_REQUIRED')]:raw=raw.replace(old,new)
    ast.parse(raw);return raw
names=['read-official-v15-status.py','download-official-v15-apk.py','verify-official-v15-apk.py',
       'verify-official-v15-native-presence.py','verify-official-v15-cookie-linkage.py']
pins={}
for name in names:
    out=T/name.replace('v15','v16');assert not out.exists();out.write_text(adapt((T/name).read_text()),encoding='utf-8',newline='\n')
    if name!='read-official-v15-status.py':pins[out.name]=sha(out)
wrapper=T/'finish-official-v16-verification.py';assert not wrapper.exists()
raw=adapt((T/'finish-official-v15-verification.py').read_text())
parsed=ast.parse(raw);assign=next(n for n in parsed.body if isinstance(n,ast.Assign)and any(isinstance(t,ast.Name)and t.id=='PINS'for t in n.targets))
lines=raw.splitlines(keepends=True);lines[assign.lineno-1:assign.end_lineno]=['PINS='+repr(pins)+'\n'];raw=''.join(lines)
raw=raw.replace("name='verify-official-v15", "name='verify-official-v16")
assert all(n in raw for n in pins)
ast.parse(raw);wrapper.write_text(raw,encoding='utf-8',newline='\n')
receipt={'status':'V16_EXACT_BUILD_ARTIFACT_TOOLS_PREPARED_NO_DOWNLOAD_OR_BUILD',
    'build_id':build,'scope_sha256':pin,'verification_wrapper_sha256':sha(wrapper),'tools':pins,
    'new_builds':0,'network_calls':0,'production_changed':False}
out=B/'docs/verification/official-v16-artifact-tools-20261211.json';assert not out.exists();out.write_text(json.dumps(receipt,indent=2)+'\n',encoding='utf-8')
print(json.dumps(receipt))
